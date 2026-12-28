<?php
declare(strict_types=1);

namespace Sp\Modules\Importer\Reader;

/**
 * Eski Excel (.xls, Excel 97-2003) okuyucu. Dosya bir OLE2 kabıdır; içindeki "Workbook" akışı BIFF kayıtlarından oluşur.
 * İlk görünür çalışma sayfasının hücre değerleri okunur (biçim, resim, makro okunmaz). Ek kütüphane gerekmez.
 */
final class XlsSource implements Source
{
    use TableRows;

    private const END = 0xFFFFFFFE;

    /** @var array<int, array<int, string>> satır => sütun => değer */
    private array $cells = [];
    /** @var list<string> */
    private array $strings = [];
    private bool $biff8 = true;

    public function __construct(string $file)
    {
        if ((int) @filesize($file) > 60 * 1024 * 1024) {
            throw new \RuntimeException('Excel dosyası çok büyük. .xlsx ya da CSV olarak kaydedin.');
        }
        $this->parse($this->workbook((string) file_get_contents($file)));
        ksort($this->cells);
    }

    private function rows(): \Generator
    {
        foreach ($this->cells as $row) {
            if (!array_filter($row, fn($c) => trim($c) !== '')) {
                continue;
            }
            $out = [];
            for ($i = 0, $max = max(array_keys($row)); $i <= $max; $i++) {
                $out[] = trim($row[$i] ?? '');
            }
            yield $out;
        }
    }

    private static function u16(string $d, int $o): int
    {
        return isset($d[$o + 1]) ? ord($d[$o]) | ord($d[$o + 1]) << 8 : 0;
    }

    private static function u32(string $d, int $o): int
    {
        return isset($d[$o + 3]) ? ord($d[$o]) | ord($d[$o + 1]) << 8 | ord($d[$o + 2]) << 16 | ord($d[$o + 3]) << 24 : self::END;
    }

    // ---------------------------------------------------------------- OLE2 kabı

    private function workbook(string $d): string
    {
        $size = 1 << self::u16($d, 30);
        $mini = 1 << self::u16($d, 32);
        if (!in_array($size, [512, 4096], true) || $mini !== 64) {
            throw new \RuntimeException('Excel (.xls) dosyası bozuk.');
        }
        $sector = fn(int $n) => substr($d, ($n + 1) * $size, $size);
        $limit = intdiv(strlen($d), $size) + 1;
        // hangi sektörler ayırma tablosu (FAT)
        $fatSectors = [];
        for ($i = 0; $i < 109; $i++) {
            $fatSectors[] = self::u32($d, 76 + $i * 4);
        }
        $next = self::u32($d, 68);
        for ($guard = 0; $next < 0xFFFFFFFA && $guard < $limit; $guard++) {
            $s = $sector($next);
            for ($i = 0; $i < $size / 4 - 1; $i++) {
                $fatSectors[] = self::u32($s, $i * 4);
            }
            $next = self::u32($s, $size - 4);
        }
        $fat = [];
        foreach ($fatSectors as $n) {
            if ($n < 0xFFFFFFFA && $n < $limit) {
                array_push($fat, ...array_values((array) unpack('V*', $sector($n))));
            }
        }
        $chain = function (int $start) use ($sector, $fat, $limit): string {
            $out = '';
            for ($n = $start, $guard = 0; $n < 0xFFFFFFFA && $guard < $limit; $n = $fat[$n] ?? self::END, $guard++) {
                $out .= $sector($n);
            }
            return $out;
        };
        $dir = $chain(self::u32($d, 48));
        $root = null;
        $book = null;
        for ($o = 0; $o + 128 <= strlen($dir); $o += 128) {
            $len = min(64, self::u16($dir, $o + 64));
            $name = $len > 2 ? (string) mb_convert_encoding(substr($dir, $o, $len - 2), 'UTF-8', 'UTF-16LE') : '';
            $entry = ['start' => self::u32($dir, $o + 116), 'size' => self::u32($dir, $o + 120)];
            if (ord($dir[$o + 66]) === 5) {
                $root = $entry;
            } elseif (strcasecmp($name, 'Workbook') === 0 || ($book === null && strcasecmp($name, 'Book') === 0)) {
                $book = $entry;
            }
        }
        if ($book === null) {
            throw new \RuntimeException('Bu dosya Excel dosyası değil.');
        }
        if ($book['size'] >= self::u32($d, 56) || $root === null) {
            return substr($chain($book['start']), 0, $book['size']);
        }
        // küçük akış: 64 baytlık parçalar
        $miniStream = $chain($root['start']);
        $miniFat = array_values((array) unpack('V*', $chain(self::u32($d, 60)) ?: "\0\0\0\0"));
        $out = '';
        for ($n = $book['start'], $guard = 0; $n < 0xFFFFFFFA && $guard < 1 << 17; $n = $miniFat[$n] ?? self::END, $guard++) {
            $out .= substr($miniStream, $n * 64, 64);
        }
        return substr($out, 0, $book['size']);
    }

    // ---------------------------------------------------------------- BIFF kayıtları

    private function parse(string $b): void
    {
        $len = strlen($b);
        $sheets = [];
        $this->biff8 = self::u16($b, 4) === 0x0600;
        for ($o = 0; $o + 4 <= $len;) {
            $type = self::u16($b, $o);
            $n = self::u16($b, $o + 2);
            $data = substr($b, $o + 4, $n);
            $o += 4 + $n;
            if ($type === 0x2F) {
                throw new \RuntimeException('Excel dosyası şifreli. Şifresini kaldırıp yeniden kaydedin.');
            }
            if ($type === 0x85 && $n >= 6) {
                $sheets[] = ['at' => self::u32($data, 0), 'visible' => (ord($data[4]) & 3) === 0, 'sheet' => ord($data[5]) === 0];
            } elseif ($type === 0xFC) {
                $parts = [$data];
                while ($o + 4 <= $len && self::u16($b, $o) === 0x3C) {
                    $n = self::u16($b, $o + 2);
                    $parts[] = substr($b, $o + 4, $n);
                    $o += 4 + $n;
                }
                $this->sst($parts);
            } elseif ($type === 0x0A) {
                break;
            }
        }
        $sheets = array_values(array_filter($sheets, fn($s) => $s['sheet']));
        $pick = array_values(array_filter($sheets, fn($s) => $s['visible']))[0] ?? $sheets[0] ?? null;
        if (!$pick) {
            throw new \RuntimeException('Excel dosyasında çalışma sayfası bulunamadı.');
        }
        $this->sheet($b, $pick['at']);
    }

    private function sheet(string $b, int $o): void
    {
        $len = strlen($b);
        $pending = null;     // sonucu metin olan formül: değer sonraki STRING kaydında
        $depth = 0;
        while ($o + 4 <= $len) {
            $type = self::u16($b, $o);
            $n = self::u16($b, $o + 2);
            $d = substr($b, $o + 4, $n);
            $o += 4 + $n;
            if ($type === 0x0809) {
                $depth++;
                continue;
            }
            if ($type === 0x0A) {
                if (--$depth <= 0) {
                    break;
                }
                continue;
            }
            if ($depth > 1) {
                continue;    // sayfaya gömülü grafik
            }
            $r = self::u16($d, 0);
            $c = self::u16($d, 2);
            switch ($type) {
                case 0x0203:                                                                  // NUMBER
                    $this->cells[$r][$c] = self::numberText(self::float(substr($d, 6, 8)));
                    break;
                case 0x027E:                                                                  // RK
                    $this->cells[$r][$c] = self::numberText(self::rk(self::u32($d, 6)));
                    break;
                case 0x00BD:                                                                  // MULRK
                    for ($i = 4; $i + 6 <= $n - 2; $i += 6) {
                        $this->cells[$r][$c++] = self::numberText(self::rk(self::u32($d, $i + 2)));
                    }
                    break;
                case 0x00FD:                                                                  // LABELSST
                    $this->cells[$r][$c] = $this->strings[self::u32($d, 6)] ?? '';
                    break;
                case 0x0204:                                                                  // LABEL
                case 0x00D6:                                                                  // RSTRING
                    $this->cells[$r][$c] = $this->text(substr($d, 6));
                    break;
                case 0x0006:                                                                  // FORMULA
                    if (self::u16($d, 12) !== 0xFFFF) {
                        $this->cells[$r][$c] = self::numberText(self::float(substr($d, 6, 8)));
                    } elseif (ord($d[6]) === 0) {
                        $pending = [$r, $c];
                    }
                    break;
                case 0x0207:                                                                  // STRING
                    if ($pending) {
                        $this->cells[$pending[0]][$pending[1]] = $this->text($d);
                        $pending = null;
                    }
                    break;
            }
        }
    }

    private static function float(string $b): float
    {
        return strlen($b) === 8 ? (float) unpack('e', $b)[1] : 0.0;
    }

    /** RK: 30 bitte sıkıştırılmış sayı (tam sayı ya da ondalık; 100'e bölünmüş olabilir) */
    private static function rk(int $v): float
    {
        if ($v & 2) {
            $n = $v >> 2;
            $f = (float) ($n & 0x20000000 ? $n - 0x40000000 : $n);
        } else {
            $f = self::float("\0\0\0\0" . pack('V', $v & 0xFFFFFFFC));
        }
        return $v & 1 ? $f / 100 : $f;
    }

    /** 2 bayt uzunluklu metin */
    private function text(string $d): string
    {
        $n = self::u16($d, 0);
        if (!$this->biff8) {
            return (string) iconv('Windows-1254', 'UTF-8//IGNORE', substr($d, 2, $n));
        }
        return isset($d[2]) && ord($d[2]) & 1 ? self::utf16(substr($d, 3, $n * 2)) : self::latin(substr($d, 3, $n));
    }

    private static function utf16(string $s): string
    {
        return (string) mb_convert_encoding($s, 'UTF-8', 'UTF-16LE');
    }

    private static function latin(string $s): string
    {
        return (string) mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1');
    }

    /**
     * Ortak metin tablosu. Bir metin kayıt sınırında bölünebilir; devam kaydı, metnin ortasındaysa yeni bir sıkıştırma
     * baytıyla başlar. @param list<string> $parts
     */
    private function sst(array $parts): void
    {
        $p = 0;
        $o = 8;
        $total = self::u32($parts[0], 4);
        $take = function (int $n) use (&$p, &$o, $parts): string {      // bölünebilen düz veri
            $out = '';
            while ($n > 0 && isset($parts[$p])) {
                $chunk = substr($parts[$p], $o, $n);
                $out .= $chunk;
                $n -= strlen($chunk);
                $o += strlen($chunk);
                if ($n > 0) {
                    $p++;
                    $o = 0;
                }
            }
            return $out;
        };
        for ($i = 0; $i < $total; $i++) {
            $head = $take(3);
            if (strlen($head) < 3) {
                break;
            }
            $chars = self::u16($head, 0);
            $flags = ord($head[2]);
            $runs = $flags & 8 ? self::u16($take(2), 0) : 0;
            $ext = $flags & 4 ? self::u32($take(4), 0) : 0;
            $wide = $flags & 1;
            $s = '';
            while ($chars > 0 && isset($parts[$p])) {
                $w = $wide ? 2 : 1;
                $n = min($chars, intdiv(strlen($parts[$p]) - $o, $w));
                if ($n > 0) {
                    $raw = substr($parts[$p], $o, $n * $w);
                    $s .= $wide ? self::utf16($raw) : self::latin($raw);
                    $o += $n * $w;
                    $chars -= $n;
                }
                if ($chars > 0) {
                    $p++;
                    $o = 1;
                    $wide = isset($parts[$p][0]) ? ord($parts[$p][0]) & 1 : 0;
                }
            }
            $take($runs * 4 + $ext);
            $this->strings[] = $s;
        }
    }
}
