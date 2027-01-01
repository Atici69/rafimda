<?php
declare(strict_types=1);

namespace Sp\Modules\Catalog;

use Sp\Core\App;

/**
 * Ürün açıklaması şablonu. Bütün ürünler ürün sayfasında aynı düzende gösterilir; yalnızca ürünün gerçekten sahip olduğu bilgiyle
 * (açıklamadaki yazı ve özellik tabloları, özellik listesi, barkod, marka, model, garanti) doldurulur. Boş bölüm gizlenir.
 * Saklı açıklama değiştirilmez: şablon sayfa açılırken kurulur, kapatılınca açıklama olduğu gibi görünür.
 */
final class DescriptionTemplate
{
    public const SECTIONS = ['highlights' => 'Öne çıkanlar', 'about' => 'Ürün hakkında', 'specs' => 'Teknik özellikler', 'box' => 'Kutu içeriği',
        'warranty' => 'Garanti ve teslimat', 'info' => 'Ürün bilgileri'];
    /** Öne çıkanlarda aranan özellik adları (küçük harfle, içinde geçmesi yeter); yönetimden değişir. */
    public const DEFAULT_HIGHLIGHTS = ['ürün tipi', 'emme gücü', 'emiş gücü', 'batarya süresi', 'çalışma süresi', 'toz haznesi', 'hazne', 'ses seviyesi', 'ağırlık',
        'kapasite', 'güç', 'ekran', 'hafıza', 'depolama', 'pil', 'bağlantı', 'malzeme', 'renk', 'boyut', 'özel nitelikler'];
    private const BOX = '/(kutu|paket)\s*içeriği/u';
    private const WARRANTY = '/garanti/u';
    private const INFO_KEYS = '/^(marka|model|üretici firma|üretim yeri|manufacturer part number|mpn|barkod|gtin|ean)/u';

    public function __construct(private App $app)
    {
    }

    /** @return array{enabled: bool, note: string, highlights: list<string>, sections: array<string, array{on: bool, title: string, sort: int}>} */
    public function config(): array
    {
        $saved = json_decode((string) setting('catalog.desc_template', ''), true);
        $saved = is_array($saved) ? $saved : [];
        $sections = [];
        $i = 0;
        foreach (self::SECTIONS as $key => $title) {
            $s = (array) ($saved['sections'][$key] ?? []);
            $sections[$key] = ['on' => (bool) ($s['on'] ?? true), 'title' => trim((string) ($s['title'] ?? '')) ?: $title, 'sort' => (int) ($s['sort'] ?? ++$i)];
        }
        uasort($sections, fn($a, $b) => $a['sort'] <=> $b['sort']);
        $hl = array_values(array_filter(array_map(fn($x) => tr_lower(trim((string) $x)), (array) ($saved['highlights'] ?? self::DEFAULT_HIGHLIGHTS)), fn($x) => $x !== ''));
        return ['enabled' => (bool) ($saved['enabled'] ?? true), 'note' => mb_substr(trim((string) ($saved['note'] ?? '')), 0, 500), 'highlights' => $hl ?: self::DEFAULT_HIGHLIGHTS, 'sections' => $sections];
    }

    /** @param array<string, mixed> $in */
    public function save(array $in): void
    {
        $cur = $this->config();
        $sections = [];
        foreach (self::SECTIONS as $key => $title) {
            $s = (array) ($in['sections'][$key] ?? []);
            $sections[$key] = isset($in['sections']) ? ['on' => !empty($s['on']), 'title' => mb_substr(trim((string) ($s['title'] ?? '')), 0, 60) ?: $title, 'sort' => (int) ($s['sort'] ?? 0)]
                : $cur['sections'][$key];
        }
        $hl = isset($in['highlights']) ? array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/u', (string) $in['highlights']) ?: []))) : $cur['highlights'];
        $this->app->settings()->set('catalog.desc_template', (string) json_encode(['enabled' => !empty($in['enabled']),
            'note' => isset($in['note']) ? mb_substr(trim(strip_tags((string) $in['note'])), 0, 500) : $cur['note'], 'highlights' => $hl, 'sections' => $sections], JSON_UNESCAPED_UNICODE));
    }

    /**
     * Açıklamayı ayrıştırır: tablolardaki ya da "Ad: değer" satırlarındaki özellikler ve kalan yazı.
     * @return array{pairs: list<array{k: string, v: string}>, prose: string}
     */
    public static function parse(string $html): array
    {
        $pairs = [];
        $html = (string) preg_replace('~<(script|style)\b[^>]*>.*?</\1>~is', '', $html);
        $prose = (string) preg_replace_callback('~<table\b[^>]*>(.*?)</table>~is', function ($m) use (&$pairs) {
            preg_match_all('~<tr\b[^>]*>(.*?)</tr>~is', $m[1], $rows);
            $kept = '';
            foreach ($rows[1] as $row) {
                preg_match_all('~<(?:td|th)\b[^>]*>(.*?)</(?:td|th)>~is', $row, $cells);
                $c = array_map(fn($x) => trim(html_entity_decode(strip_tags((string) preg_replace('~<br\s*/?>~i', ', ', $x)), ENT_QUOTES | ENT_HTML5, 'UTF-8')), $cells[1]);
                if (count($c) === 2 && $c[0] !== '' && $c[1] !== '') {
                    $pairs[] = ['k' => self::norm($c[0]), 'v' => self::norm($c[1])];
                } elseif ($c && trim(implode('', $c)) !== '') {
                    $kept .= '<tr>' . implode('', array_map(fn($x) => '<td>' . e($x) . '</td>', $c)) . '</tr>';
                }
            }
            return $kept !== '' ? '<table>' . $kept . '</table>' : '';
        }, $html);
        // tablodan hemen önceki "Teknik Özellikler" başlığı yazıda boş başlık olarak kalmasın
        $prose = (string) preg_replace('~<h[2-5]\b[^>]*>\s*(teknik\s+özellikler|ürün\s+özellikleri|özellikler)\s*</h[2-5]>~iu', '', $prose);
        return ['pairs' => $pairs, 'prose' => trim($prose)];
    }

    private static function norm(string $s): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $s), " \t\n\r\0\x0B:"), 0, 300);
    }

    /** Aktarılan ürün mü (ürün aktarımından geldiyse garanti süresi kaynakta yoksa bilinmez, varsayılan 24 ay yazılmaz)? */
    public function imported(int $productId): bool
    {
        $db = $this->app->db();
        return $db->tableExists('import_links') && (bool) $db->value('SELECT id FROM import_links WHERE product_id = ? LIMIT 1', [$productId]);
    }

    /** Ürünün bilinen garanti yazısı ya da bilinmiyorsa boş. */
    public function warrantyText(array $p, ?array $parsed = null): string
    {
        $parsed ??= self::parse((string) ($p['description'] ?? ''));
        foreach (array_merge($this->specPairs($p), $parsed['pairs']) as $pair) {
            if (preg_match(self::WARRANTY, tr_lower($pair['k']))) {
                return $pair['v'];
            }
        }
        $m = (int) ($p['warranty_months'] ?? 0);
        return $m > 0 && !$this->imported((int) ($p['id'] ?? 0)) ? $m . ' ay' : '';
    }

    /** @return list<array{k: string, v: string}> */
    private function specPairs(array $p): array
    {
        $specs = is_array($p['specs'] ?? null) ? $p['specs'] : (json_decode((string) ($p['specs'] ?? ''), true) ?: []);
        return array_values(array_filter(array_map(fn($s) => ['k' => self::norm((string) ($s['k'] ?? '')), 'v' => self::norm((string) ($s['v'] ?? ''))], $specs), fn($s) => $s['k'] !== '' && $s['v'] !== ''));
    }

    /** Ürün sayfasındaki açıklama bölümü (şablon kapalıysa null). */
    public function render(array $p): ?string
    {
        $cfg = $this->config();
        if (!$cfg['enabled']) {
            return null;
        }
        $parsed = self::parse((string) ($p['description'] ?? ''));
        $all = [];
        $seen = [];
        foreach (array_merge($this->specPairs($p), $parsed['pairs']) as $pair) {
            $k = tr_lower($pair['k']);
            if (!isset($seen[$k])) {   // aynı özellik iki kez yazılmaz (ürün özellik listesi önce)
                $seen[$k] = true;
                $all[] = $pair;
            }
        }
        $box = '';
        $specs = [];
        $info = [];
        foreach ($all as $pair) {
            $k = tr_lower($pair['k']);
            if (preg_match(self::BOX, $k)) {
                $box = $pair['v'];
            } elseif (preg_match(self::WARRANTY, $k)) {
                continue;
            } elseif (preg_match(self::INFO_KEYS, $k)) {
                $info[] = $pair;
            } else {
                $specs[] = $pair;
            }
        }
        $highlights = [];
        foreach ($specs as $pair) {
            $k = tr_lower($pair['k']);
            foreach ($cfg['highlights'] as $h) {
                if (str_contains($k, $h) && mb_strlen($pair['v']) <= 80) {
                    $highlights[] = $pair;
                    break;
                }
            }
            if (count($highlights) >= 6) {
                break;
            }
        }
        $brand = '';
        if ((int) ($p['brand_id'] ?? 0)) {
            $brand = (string) ($p['brand_name'] ?? '') ?: (string) $this->app->db()->value('SELECT name FROM brands WHERE id = ?', [(int) $p['brand_id']]);
        }
        $base = array_filter(['Marka' => $brand, 'Model' => (string) ($p['model'] ?? ''), 'Barkod' => (string) ($p['barcode'] ?? ''), 'Stok kodu' => (string) ($p['sku'] ?? '')], fn($v) => trim($v) !== '');
        $infoRows = array_merge(array_map(fn($k, $v) => ['k' => $k, 'v' => $v], array_keys($base), array_values($base)),
            array_values(array_filter($info, fn($x) => !in_array(tr_lower($x['k']), ['marka', 'model', 'barkod'], true))));
        $proseText = trim(strip_tags($parsed['prose']));
        $about = $proseText !== '' ? clean_html($parsed['prose']) : (trim((string) ($p['short_description'] ?? '')) !== '' ? '<p>' . e((string) $p['short_description']) . '</p>' : '');
        $warranty = $this->warrantyText($p, $parsed);
        $dispatch = trim((string) setting('store.dispatch_text', ''));
        $data = ['highlights' => $highlights, 'about' => $about, 'specs' => $specs, 'box' => $box, 'warranty' => $warranty, 'dispatch' => $dispatch,
            'info' => $infoRows, 'cfg' => $cfg, 'p' => $p];
        return $this->app->view()->render('catalog::store/description', $data);
    }
}
