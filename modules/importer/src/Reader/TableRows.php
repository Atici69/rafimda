<?php
declare(strict_types=1);

namespace Sp\Modules\Importer\Reader;

use Sp\Modules\Importer\Detector;

/**
 * Tablo biçimli kaynakların (Excel, CSV, HTML tablo) ortak kısmı. Başlık satırı ilk satır olmayabilir: üstte mağaza adı ya da
 * açıklama bulunan dosyalarda ilk 15 satır içinden tanınan sütun adı en çok olan satır başlık sayılır.
 */
trait TableRows
{
    private ?int $headerAt = null;

    /** @return \Generator<int, list<string>> boş olmayan satırlar */
    abstract private function rows(): \Generator;

    private function headerAt(): int
    {
        if ($this->headerAt !== null) {
            return $this->headerAt;
        }
        $scores = [];
        foreach ($this->rows() as $row) {
            $scores[] = count(array_filter($row, fn($c) => Detector::knownHeader((string) $c)));
            if (count($scores) >= 15) {
                break;
            }
        }
        if (!$scores) {
            return $this->headerAt = 0;
        }
        $best = max($scores);
        // ilk satır zaten başlığa benziyorsa ona dokunma
        return $this->headerAt = $best < 2 || $scores[0] * 1.5 >= $best ? 0 : (int) array_search($best, $scores, true);
    }

    public function count(): int
    {
        $n = 0;
        foreach ($this->rows() as $_) {
            $n++;
        }
        return max(0, $n - 1 - $this->headerAt());
    }

    public function items(int $offset = 0, int $limit = PHP_INT_MAX): \Generator
    {
        $skip = $this->headerAt();
        $header = null;
        $i = 0;
        $done = 0;
        foreach ($this->rows() as $row) {
            if ($skip-- > 0) {
                continue;
            }
            if ($header === null) {
                $header = CsvSource::uniqueHeader($row);
                continue;
            }
            if ($i++ < $offset) {
                continue;
            }
            $item = [];
            foreach ($header as $k => $h) {
                $item[$h] = $row[$k] ?? '';
            }
            yield $i - 1 => $item;
            if (++$done >= $limit) {
                break;
            }
        }
    }

    /**
     * Sayı hücresini metne çevirir. Tam sayılar (barkod) üslü yazılmaz; ondalık kısmı tam 3 hane olan sayıya sıfır eklenir ki
     * "149.125" sonradan binlik ayıraçlı 149125 sanılmasın.
     */
    private static function numberText(float $v): string
    {
        if (floor($v) === $v && abs($v) < 1e15) {
            return sprintf('%.0F', $v);
        }
        $s = rtrim(rtrim(sprintf('%.4F', $v), '0'), '.');
        $dot = strrpos($s, '.');
        return $dot !== false && strlen($s) - $dot - 1 === 3 ? $s . '0' : $s;
    }
}
