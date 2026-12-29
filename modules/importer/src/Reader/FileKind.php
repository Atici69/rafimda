<?php
declare(strict_types=1);

namespace Sp\Modules\Importer\Reader;

/** Dosyanın türünü adına değil içeriğine bakarak bulur: satıcı dosyayı seçer, türünü bilmek zorunda kalmaz. */
final class FileKind
{
    /** Kaynak site, ürün listesi yerine bot doğrulama sayfası döndürdü (ör. Natro/LiteSpeed "request is being verified"). */
    public const BOT_CHECK_MESSAGE = 'Kaynak adres ürün listesi yerine bir web sayfası döndü: sitenin bot koruması ("Please wait while your request is being verified") '
        . 'sunucudan gelen isteği doğrulama sayfasına yönlendiriyor. Kaynak sitenin barındırma panelinde (ör. Natro, LiteSpeed bot/reCAPTCHA koruması) '
        . 'bu adres için korumayı kapatın ya da Rafımda sunucusunun IP adresini izinli listeye ekletin, sonra aktarımı yeniden başlatın.';

    public static function isBotCheck(string $page): bool
    {
        return (bool) preg_match('/request is being verified|checking your browser|verify you are human|cf-browser-verification|lsrecaptcha|captcha|just a moment|one moment, please/i', $page);
    }

    public const LABELS = ['xml' => 'XML', 'xlsx' => 'Excel (.xlsx)', 'xls' => 'Excel (.xls)', 'html' => 'Excel (.xls)', 'csv' => 'CSV'];

    public static function detect(string $path): string
    {
        $head = (string) file_get_contents($path, false, null, 0, 4096);
        if (trim($head) === '') {
            throw new \RuntimeException('Dosya boş.');
        }
        if (str_starts_with($head, "PK\x03\x04")) {
            return 'xlsx';
        }
        if (str_starts_with($head, "\xD0\xCF\x11\xE0")) {
            return 'xls';
        }
        if (str_contains($head, "\0") || str_starts_with($head, '%PDF') || str_starts_with($head, "\x1F\x8B")) {
            throw new \RuntimeException('Bu dosya türü okunamıyor. XML, Excel (.xlsx, .xls) ya da CSV yükleyin.');
        }
        $text = ltrim((string) preg_replace('/^\xEF\xBB\xBF/', '', $head));
        if (str_starts_with($text, '<')) {
            if (str_contains($head, 'schemas-microsoft-com:office:spreadsheet')) {
                throw new \RuntimeException('Bu dosya eski bir Excel XML biçiminde. Excel\'de açıp .xlsx olarak kaydedin.');
            }
            // "<!DOCTYPE html>", "<html", "<table" ya da Excel'in HTML çıktısı
            if (preg_match('/^(<\?xml[^>]*\?>\s*)?(<!--.*?-->\s*)*<(!doctype\s+html|html|head|meta|style|table|div|body)\b/is', $text)) {
                $page = (string) file_get_contents($path, false, null, 0, 2 * 1024 * 1024);
                if (self::isBotCheck($page)) {
                    throw new \RuntimeException(self::BOT_CHECK_MESSAGE);
                }
                if (stripos($page, '<table') === false) {
                    throw new \RuntimeException('Bu adres bir ürün dosyası değil, web sayfası açıyor. XML bağlantınızı kontrol edin.');
                }
                return 'html';
            }
            self::safeXml($path, $head);
            return 'xml';
        }
        if (preg_match('/^[\[{]/', $text)) {
            throw new \RuntimeException('JSON dosyası okunamıyor. XML, Excel ya da CSV kullanın.');
        }
        return 'csv';
    }

    /** İçinde varlık (ENTITY) tanımı olan ya da tanımadığımız kodlamalı XML okunmaz: küçük dosyayla sunucuyu doldurmaya yarar. */
    private static function safeXml(string $path, string $head): void
    {
        if (preg_match('/^[^>]*encoding=["\']([^"\']+)/i', $head, $m)
            && !in_array(strtolower($m[1]), ['utf-8', 'utf8', 'iso-8859-9', 'iso-8859-1', 'iso-8859-3', 'windows-1254', 'windows-1252', 'us-ascii', 'ascii'], true)) {
            throw new \RuntimeException('XML dosyasının karakter kodlaması desteklenmiyor (' . mb_substr($m[1], 0, 30) . '). UTF-8 olarak verin.');
        }
        $fh = fopen($path, 'rb');
        $tail = '';
        while ($fh && !feof($fh)) {
            $chunk = $tail . fread($fh, 1 << 20);
            if (stripos($chunk, '<!ENTITY') !== false) {
                fclose($fh);
                throw new \RuntimeException('XML dosyasında güvenlik nedeniyle izin verilmeyen bir tanım (ENTITY) var.');
            }
            $tail = substr($chunk, -16);
        }
        if ($fh) {
            fclose($fh);
        }
    }

    public static function open(string $path, string $itemPath = ''): Source
    {
        return match (self::detect($path)) {
            'xlsx' => new XlsxSource($path),
            'xls' => new XlsSource($path),
            'html' => new HtmlTableSource($path),
            'xml' => new XmlSource($path, $itemPath),
            default => new CsvSource($path),
        };
    }
}
