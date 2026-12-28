<?php
declare(strict_types=1);

namespace Sp\Modules\Feeds;

/** Küçük Excel (.xlsx) yazıcı: satırlar diske akıtılır, bellek dolmaz. Sayılar sayı, barkod ve kodlar metin olarak yazılır. */
final class XlsxWriter
{
    /** @var list<array{name: string, file: string, fh: resource, row: int}> */
    private array $sheets = [];

    public function __construct(private string $path)
    {
    }

    /** @param list<string> $header */
    public function sheet(string $name, array $header): void
    {
        $file = \Sp\Core\Support\Env::tmpFile('xlw');
        $fh = fopen($file, 'wb');
        fwrite($fh, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<cols><col min="1" max="' . count($header) . '" width="20" customWidth="1"/></cols><sheetData>');
        $this->sheets[] = ['name' => $name, 'file' => $file, 'fh' => $fh, 'row' => 0];
        $this->row($header, true);
    }

    private static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }
        return $s;
    }

    /** @param list<string|int|float|null> $cells */
    public function row(array $cells, bool $bold = false): void
    {
        $s = &$this->sheets[count($this->sheets) - 1];
        $n = ++$s['row'];
        $x = '<row r="' . $n . '">';
        foreach (array_values($cells) as $i => $v) {
            if ($v === null || $v === '') {
                continue;
            }
            $ref = self::col($i) . $n;
            if (is_int($v) || is_float($v)) {
                $x .= '<c r="' . $ref . '"><v>' . (is_int($v) ? $v : rtrim(rtrim(sprintf('%.4F', $v), '0'), '.')) . '</v></c>';
            } else {
                $x .= '<c r="' . $ref . '" t="inlineStr"' . ($bold ? ' s="1"' : '') . '><is><t xml:space="preserve">' . OutFeed::xmlText(mb_substr($v, 0, 32000)) . '</t></is></c>';
            }
        }
        fwrite($s['fh'], $x . '</row>');
    }

    public function save(): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($this->path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Excel dosyası oluşturulamadı.');
        }
        $types = $book = $rels = '';
        foreach ($this->sheets as $i => $s) {
            fwrite($s['fh'], '</sheetData></worksheet>');
            fclose($s['fh']);
            $n = $i + 1;
            $zip->addFile($s['file'], "xl/worksheets/sheet$n.xml");
            $types .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $book .= '<sheet name="' . OutFeed::xmlText($s['name']) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
            $rels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
        }
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $zip->addFromString('[Content_Types].xml', $head . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $types . '</Types>');
        $zip->addFromString('_rels/.rels', $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', $head . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $book . '</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels
            . '<Relationship Id="rIdS" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', $head . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs>'
            . '<cellXfs count="2"><xf fontId="0"/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>');
        $ok = $zip->close();
        foreach ($this->sheets as $s) {
            @unlink($s['file']);
        }
        if (!$ok) {
            throw new \RuntimeException('Excel dosyası oluşturulamadı.');
        }
    }
}
