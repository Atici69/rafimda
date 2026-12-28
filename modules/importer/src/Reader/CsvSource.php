<?php
declare(strict_types=1);

namespace Sp\Modules\Importer\Reader;

/**
 * CSV okuyucu: ayıracı (; , sekme |) ve karakter kodlamasını (UTF-8 / Windows-1254 Türkçe) kendisi bulur.
 * İlk dolu satır başlık kabul edilir. Aynı adlı sütunlar "Resim", "Resim_2" … olur.
 */
final class CsvSource implements Source
{
    use TableRows;

    private string $delimiter;
    private bool $utf8;

    public function __construct(private string $file)
    {
        $sample = (string) file_get_contents($file, false, null, 0, 65536);
        // örneğin sonu bir çok baytlı harfin ortasına denk gelebilir: son 3 bayta kadar kırparak dene
        $chunk = substr($sample, 0, 60000);
        $this->utf8 = false;
        for ($cut = 0; $cut <= 3 && !$this->utf8; $cut++) {
            $this->utf8 = mb_check_encoding($cut ? substr($chunk, 0, -$cut) : $chunk, 'UTF-8');
        }
        $lines = array_slice(array_values(array_filter(preg_split('/\r\n|\r|\n/', $sample) ?: [], fn($l) => trim($l) !== '')), 0, 15);
        $scores = [];
        foreach ([';', ',', "\t", '|'] as $d) {
            $scores[$d] = substr_count($lines[0] ?? '', $d);
        }
        if (max($scores) === 0) {
            // ilk satır yalnızca bir başlık yazısı: ayıracı sonraki satırlardan bul
            foreach ($scores as $d => $_) {
                $scores[$d] = max(array_map(fn($l) => substr_count($l, (string) $d), $lines ?: ['']));
            }
        }
        arsort($scores);
        $this->delimiter = (string) array_key_first($scores);
    }

    public function delimiter(): string
    {
        return $this->delimiter;
    }

    private function conv(string $s): string
    {
        if (!$this->utf8) {
            $s = (string) iconv('Windows-1254', 'UTF-8//IGNORE', $s);
        }
        return trim(preg_replace('/^\xEF\xBB\xBF/', '', $s) ?? '');
    }

    /** @return \Generator<int, list<string>> */
    private function rows(): \Generator
    {
        $fh = fopen($this->file, 'rb');
        if (!$fh) {
            throw new \RuntimeException('CSV dosyası açılamadı.');
        }
        while (($row = fgetcsv($fh, 0, $this->delimiter, '"', '')) !== false) {
            if ($row === [null] || !array_filter($row, fn($c) => trim((string) $c) !== '')) {
                continue;
            }
            yield array_map(fn($c) => $this->conv((string) $c), $row);
        }
        fclose($fh);
    }

    /** @param list<string> $header @return list<string> */
    public static function uniqueHeader(array $header): array
    {
        $seen = [];
        foreach ($header as $i => $h) {
            $h = $h !== '' ? $h : 'Sutun' . ($i + 1);
            $seen[$h] = ($seen[$h] ?? 0) + 1;
            $header[$i] = $seen[$h] > 1 ? $h . '_' . $seen[$h] : $h;
        }
        return $header;
    }
}
