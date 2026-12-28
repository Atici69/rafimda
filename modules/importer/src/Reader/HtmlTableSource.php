<?php
declare(strict_types=1);

namespace Sp\Modules\Importer\Reader;

/** Uzantısı .xls olan ama içi HTML tablosu olan dosyalar (birçok site ve muhasebe programı Excel çıktısını böyle verir). */
final class HtmlTableSource implements Source
{
    use TableRows;

    /** @var list<list<string>> */
    private array $data = [];

    public function __construct(string $file)
    {
        if ((int) @filesize($file) > 40 * 1024 * 1024) {
            throw new \RuntimeException('Dosya çok büyük. Excel\'de açıp .xlsx olarak kaydedin.');
        }
        $html = (string) file_get_contents($file);
        if (!mb_check_encoding($html, 'UTF-8')) {
            $html = (string) iconv('Windows-1254', 'UTF-8//IGNORE', $html);
        }
        $html = (string) preg_replace('/<meta[^>]*charset[^>]*>/i', '', $html);
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_COMPACT);
        $best = null;
        $max = 0;
        foreach ($dom->getElementsByTagName('table') as $t) {
            $n = $t->getElementsByTagName('tr')->length;
            if ($n > $max) {
                $max = $n;
                $best = $t;
            }
        }
        if (!$best) {
            throw new \RuntimeException('Dosyada ürün tablosu bulunamadı.');
        }
        foreach ($best->getElementsByTagName('tr') as $tr) {
            $row = [];
            foreach ($tr->childNodes as $c) {
                if ($c instanceof \DOMElement && in_array(strtolower($c->nodeName), ['td', 'th'], true)) {
                    $row[] = trim((string) preg_replace('/\s+/u', ' ', $c->textContent));
                }
            }
            if (array_filter($row, fn($v) => $v !== '')) {
                $this->data[] = $row;
            }
        }
    }

    private function rows(): \Generator
    {
        yield from $this->data;
    }
}
