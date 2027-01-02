<?php
declare(strict_types=1);

namespace Sp\Modules\Feeds;

use Sp\Core\App;
use Sp\Modules\Importer\Currency;
use Sp\Modules\Importer\Detector;
use Sp\Modules\Importer\Importer;
use Sp\Modules\Importer\Pricing;
use Sp\Modules\Importer\VendorHandler;

/**
 * Satıcının kendi sitesinden ya da dosyasından Rafımda'ya ürün aktarımı. Motor (indirme, parça parça çalışma, zamanlama) importer
 * modülündedir; burada satıcıya özel kurallar vardır: satıcı yalnızca kendi ürününe dokunur, kategori yalnızca Rafımda ağacından
 * seçilir (yeni kategori açılmaz), yeni ürün onaya gider, zorunlu özelliği eksik ürün taslakta bekler.
 */
final class Feeds implements VendorHandler
{
    /** Kategorisi yazılmamış ürünlerin eşleştirme anahtarı */
    public const NO_CATEGORY = '(kategori yazılmamış)';
    public const SCHEDULES = [60 => 'Saatte bir', 180 => '3 saatte bir', 360 => '6 saatte bir', 720 => '12 saatte bir', 1440 => 'Günde bir', 0 => 'Yalnızca ben başlatınca'];
    public const MAX_SOURCES = 10;
    private const MAX_IMAGES = 10;
    private const SCAN_SECONDS = 15;

    public const OPTIONS = [
        'currency' => 'TRY', 'prices_include_vat' => 1, 'default_vat' => 20, 'price_base' => 'price', 'default_percent' => 0, 'default_fixed' => 0, 'rounding' => 'none',
        'compare_mode' => 'source', 'compare_percent' => 0, 'decimal' => '', 'create_new' => 1, 'update_price' => 1, 'update_stock' => 1, 'update_info' => 0,
        'in_stock_qty' => 1, 'min_stock' => 0, 'price_guard' => 1, 'missing' => 'stock0', 'stock_binary' => 'no',
    ];

    private ?CategoryMatcher $matcher = null;
    /** son üründe fiyat koruması devreye girdiyse mesajı */
    private string $low = '';
    /** @var array<int, array<string, int>> kaynak => (kategori anahtarı => id) */
    private array $catCache = [];
    private int $catRun = 0;

    public function __construct(private App $app)
    {
    }

    public function importer(): Importer
    {
        return $this->app->container->get('importer');
    }

    public function matcher(): CategoryMatcher
    {
        return $this->matcher ??= new CategoryMatcher($this->app);
    }

    private function db(): \Sp\Core\Database\Database
    {
        return $this->app->db();
    }

    // ---------------------------------------------------------------- kaynaklar

    /** @return array<string, mixed>|null yalnızca bu satıcının kaynağı */
    public function source(int $id, int $vendorId): ?array
    {
        $s = $this->importer()->source($id);
        return $s && $vendorId > 0 && (int) $s['vendor_id'] === $vendorId ? $s : null;
    }

    /** Yeni kaynak: bağlantı ya da yüklenmiş dosya. @return int kaynak no */
    public function create(int $vendorId, string $name, string $url, string $file): int
    {
        if (count($this->importer()->sources($vendorId)) >= self::MAX_SOURCES) {
            throw new \RuntimeException('En fazla ' . self::MAX_SOURCES . ' aktarım ekleyebilirsiniz. Kullanmadığınız birini silin.');
        }
        if ($url !== '') {
            $url = $this->checkUrl($url);
        }
        return $this->importer()->saveSource(['name' => mb_substr($name, 0, 120), 'type' => 'auto', 'url' => $url, 'file_path' => $file, 'vendor_id' => $vendorId,
            // dosyada olmayan ürün: bağlantıda stoksuz yapılır; elle yüklenen dosya mağazanın tamamı olmayabilir, dokunulmaz
            'options' => ['missing' => $url !== '' ? 'stock0' : 'none'] + self::OPTIONS, 'schedule_minutes' => 0, 'active' => 1]);
    }

    public function checkUrl(string $url): string
    {
        $url = trim($url);
        if (!preg_match('~^https?://~i', $url)) {
            $url = 'https://' . $url;
        }
        if (mb_strlen($url) > 1000 || !filter_var($url, FILTER_VALIDATE_URL)) {
            throw new \RuntimeException('Bağlantı geçerli bir adres değil. https:// ile başlayan XML bağlantınızı yapıştırın.');
        }
        $own = (string) parse_url(url('/'), PHP_URL_HOST);
        if (strcasecmp((string) parse_url($url, PHP_URL_HOST), $own) === 0) {
            throw new \RuntimeException('Bu, Rafımda\'nın kendi bağlantısı. Buraya kendi sitenizin XML bağlantısını yapıştırın.');
        }
        return $url;
    }

    // ---------------------------------------------------------------- inceleme

    /**
     * Dosyayı baştan sona okur: alanlar, bütün kategoriler ve önizleme. Satıcının elle yaptığı seçimler korunur.
     * @return array<string, mixed>
     */
    public function analyze(int $sourceId): array
    {
        $imp = $this->importer();
        $s = $imp->source($sourceId) ?? throw new \RuntimeException('Aktarım bulunamadı.');
        $file = $imp->fetch($s);
        try {
            $reader = $imp->reader($s, $file);
            $samples = [];
            $n = 0;
            $total = 0;
            $complete = true;
            $deadline = microtime(true) + self::SCAN_SECONDS;
            $cats = [];
            $names = [];
            $mapping = [];
            foreach ($reader->items() as $raw) {
                $n++;
                $item = Formats::normalize($raw);
                if ($n <= 60) {
                    $samples[] = $item;
                    continue;
                }
                if (!$mapping) {
                    $mapping = $this->mapping($s, $samples);
                    foreach ($samples as $sm) {
                        $this->countCategory($sm, $mapping, $cats, $names);
                    }
                }
                $this->countCategory($item, $mapping, $cats, $names);
                if (microtime(true) > $deadline) {
                    $complete = false;
                    break;
                }
            }
            if (!$samples || !array_filter($samples)) {
                throw new \RuntimeException('Dosyada ürün bulunamadı. Dosyanın içinde ürün listesi olduğundan emin olun.');
            }
            if (!$mapping) {
                $mapping = $this->mapping($s, $samples);
                foreach ($samples as $sm) {
                    $this->countCategory($sm, $mapping, $cats, $names);
                }
            }
            $total = $complete ? $n : $reader->count();
            $this->checkTotal($total);
            $s['mapping'] = $mapping;
            $s['options'] = $this->detectOptions($s, $samples);
            arsort($cats);
            [$map, $auto, $suggest] = $this->matchAll($s, $cats, $names);
            $fields = [];
            foreach ($samples as $sm) {
                foreach ($sm as $k => $v) {
                    if (((string) $k)[0] !== '_') {
                        $fields[$k] ??= '';
                        if ($fields[$k] === '') {
                            $fields[$k] = mb_substr(implode(' | ', array_slice(Detector::values($v), 0, 2)), 0, 160);
                        }
                    }
                }
            }
            $s['category_map'] = $map;
            $detected = ['at' => date('Y-m-d H:i'), 'count' => $total, 'complete' => $complete, 'kind' => \Sp\Modules\Importer\Reader\FileKind::detect($file),
                'fields' => array_slice($fields, 0, 200, true), 'categories' => array_slice($cats, 0, 1000, true), 'auto' => $auto, 'suggest' => $suggest,
                'variants' => (bool) array_filter($samples, fn($x) => !empty($x['_variants'])), 'preview' => []];
            $detected['preview'] = $this->previews($s, $samples);
            file_put_contents($this->sampleFile($sourceId), (string) json_encode(array_slice($samples, 0, 40), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
            $imp->saveSource(['mapping' => $mapping, 'options' => $s['options'], 'category_map' => $map, 'detected' => $detected,
                'item_path' => $reader instanceof \Sp\Modules\Importer\Reader\XmlSource ? $reader->itemPath() : ''], $sourceId);
            return $detected;
        } finally {
            if (str_contains(basename($file), '-analiz.')) {
                @unlink($file);
            }
        }
    }

    /** @param list<array<string, mixed>> $samples @return array<string, mixed> */
    private function mapping(array $s, array $samples): array
    {
        $variantPath = '';
        $vars = [];
        foreach ($samples as $sm) {
            if (!empty($sm['_variants'])) {
                $variantPath = (string) $sm['_variant_path'];
                array_push($vars, ...array_slice((array) $sm['_variants'], 0, 5));
            }
        }
        $auto = AutoMap::detect($samples, $variantPath);
        $keys = [];
        foreach ($samples as $sm) {
            $keys += $sm;
        }
        $map = [];
        foreach (array_keys(AutoMap::TARGETS) as $t) {
            // elle seçilmiş alan hâlâ dosyadaysa o geçerli; boş bırakılan alan ("-") yeniden doldurulmaz
            $mine = $s['mapping'][$t] ?? null;
            if ($mine === '-') {
                $map[$t] = '-';
                continue;
            }
            $ok = array_values(array_filter((array) $mine, fn($k) => is_string($k) && array_key_exists($k, $keys)));
            if ($ok) {
                $map[$t] = in_array($t, AutoMap::MULTI, true) ? $ok : $ok[0];
            } elseif (isset($auto[$t])) {
                $map[$t] = $auto[$t];
            }
        }
        if ($vars) {
            $map['variant'] = AutoMap::detect($vars);
        }
        return $map;
    }

    /** KDV dahil mi, ondalık ayıracı nokta mı? Satıcı elle seçtiyse dokunulmaz. */
    private function detectOptions(array $s, array $samples): array
    {
        $o = $s['options'];
        $m = $s['mapping'];
        $keys = array_filter(array_merge(array_map(fn($t) => (string) ($m[$t] ?? ''), ['price', 'sale_price', 'compare_price'])), fn($k) => $k !== '' && $k !== '-');
        if (empty($o['vat_chosen'])) {
            $o['prices_include_vat'] = 1;
            foreach ([(string) ($m['price'] ?? ''), (string) ($m['variant']['price'] ?? '')] as $k) {
                if ($k !== '' && preg_match('/(haric|excluded|excl|netfiyat)/', Detector::norm(str_replace('/', ' ', $k)))) {
                    $o['prices_include_vat'] = 0;
                }
            }
            foreach ($samples as $sm) {
                foreach ($sm as $k => $v) {
                    if (preg_match('/^(kdvdahil|kdvdahilmi|vatincluded|taxincluded)$/', Detector::norm((string) $k))) {
                        $o['prices_include_vat'] = in_array(Detector::norm(Detector::values($v)[0] ?? ''), ['false', '0', 'hayir', 'no'], true) ? 0 : 1;
                        break 2;
                    }
                }
            }
        }
        // "149.900" hem 149,90 hem 149900 olabilir: dosyanın başka fiyatlarına bakarak nokta ondalık mı anla
        $dot = false;
        $values = [];
        foreach ($samples as $sm) {
            foreach ($keys as $k) {
                array_push($values, ...Detector::values($sm[$k] ?? ''));
            }
            foreach ((array) ($sm['_variants'] ?? []) as $v) {
                foreach (['price', 'sale_price', 'compare_price'] as $t) {
                    array_push($values, ...Detector::values($v[$m['variant'][$t] ?? ''] ?? ''));
                }
            }
        }
        foreach ($values as $v) {
            $v = (string) preg_replace('/[^0-9.,]/', '', $v);
            if (str_contains($v, ',')) {
                $dot = false;
                break;
            }
            if (preg_match('/^\d+\.(\d{1,2}|\d{4,})$/', $v) || preg_match('/^(0|\d{4,})\.\d{3}$/', $v)) {
                $dot = true;
            }
        }
        $o['decimal'] = $dot ? '.' : '';
        return $o;
    }

    private function countCategory(array $item, array $mapping, array &$cats, array &$names): void
    {
        if (!$item || !empty($item['_image_only'])) {
            return;
        }
        $name = trim((string) ($this->values($item, $mapping['name'] ?? '')[0] ?? ''));
        if ($name === '') {
            return;       // yalnızca stok/fiyat güncelleyen satır ya da varyant satırı: kategori gerekmez
        }
        $path = $this->path($item, $mapping);
        $key = $path ? implode(' > ', $path) : self::NO_CATEGORY;
        $cats[$key] = ($cats[$key] ?? 0) + 1;
        if (count($names[$key] ?? []) < 5) {
            $names[$key][] = $name;
        }
    }

    /** @return array{0: array<string, int>, 1: array<string, string>, 2: array<string, list<int>>} [eşleşme, nasıl bulundu, öneriler] */
    private function matchAll(array $s, array $cats, array $names): array
    {
        $map = $s['category_map'];
        $auto = (array) ($s['detected']['auto'] ?? []);
        $suggest = [];
        foreach (array_keys($cats) as $key) {
            $key = (string) $key;
            $cur = (int) ($map[$key] ?? 0);
            if ($cur === -1 || ($cur > 0 && $this->matcher()->usable($cur))) {
                continue;
            }
            $map[$key] = 0;
            if ($key === self::NO_CATEGORY) {
                continue;
            }
            $r = $this->matcher()->match(explode(' > ', $key), (int) $s['vendor_id'], $names[$key] ?? []);
            $map[$key] = $r['id'];
            if ($r['id']) {
                $auto[$key] = $r['how'];
            } elseif ($r['suggest']) {
                $suggest[$key] = $r['suggest'];
            }
        }
        return [$map, $auto, $suggest];
    }

    /** Satıcının seçtiği kategoriler; sonraki dosyalarda da kullanılmak üzere hatırlanır. @param array<string, int> $choices */
    public function saveCategories(array $s, array $choices): void
    {
        $map = $s['category_map'];
        $detected = $s['detected'];
        foreach ($choices as $key => $id) {
            if (!array_key_exists($key, $map) || ($id > 0 && !$this->matcher()->usable($id))) {
                continue;
            }
            if ((int) $map[$key] !== $id) {
                unset($detected['auto'][$key]);
            }
            $map[$key] = $id;
            if ($id > 0 && $key !== self::NO_CATEGORY && !isset($detected['auto'][$key])) {
                $this->matcher()->remember(explode(' > ', (string) $key), (int) $s['vendor_id'], $id);
            }
        }
        $this->importer()->saveSource(['category_map' => $map, 'detected' => $detected], (int) $s['id']);
    }

    /** @return array<string, int> eşleşmeyi bekleyen kategoriler => ürün sayısı (dosyada görülen) */
    public static function waiting(array $s): array
    {
        $out = [];
        foreach ($s['category_map'] as $key => $id) {
            if ((int) $id === 0 && isset($s['detected']['categories'][$key])) {
                $out[(string) $key] = (int) $s['detected']['categories'][$key];
            }
        }
        arsort($out);
        return $out;
    }

    private function sampleFile(int $sourceId): string
    {
        return $this->importer()->dir() . '/ornek-' . $sourceId . '.json';
    }

    /** @return list<array<string, mixed>> */
    private function previews(array $s, array $samples): array
    {
        $out = [];
        $seen = [];
        foreach (array_slice($samples, 0, 40) as $sm) {
            $p = $this->preview($s, (array) $sm);
            if ($p && !isset($seen[$p['name']]) && count($out) < 5) {
                $seen[$p['name']] = true;
                $out[] = $p;
            }
        }
        return $out;
    }

    /** Ayar değişince önizleme, dosyayı yeniden indirmeden son örneklerle tazelenir. */
    public function refreshPreview(int $sourceId): void
    {
        $s = $this->importer()->source($sourceId);
        $samples = json_decode((string) @file_get_contents($this->sampleFile($sourceId)), true);
        if ($s && is_array($samples)) {
            $s['detected']['preview'] = $this->previews($s, $samples);
            $this->importer()->saveSource(['detected' => $s['detected']], $sourceId);
        }
    }

    public function delete(int $sourceId): void
    {
        $this->importer()->deleteSource($sourceId);
        @unlink($this->sampleFile($sourceId));
    }

    /** @return array<string, mixed>|null */
    private function preview(array $s, array $item): ?array
    {
        $r = $this->record($s, $item);
        if ($r['name'] === '') {
            return null;
        }
        $rates = Currency::rates($this->app);
        $price = $this->price($s, $r, $rates);
        $stock = $r['stock'];
        if ($r['variants']) {
            $prices = array_filter(array_map(fn($v) => $this->price($s, $v + $r, $rates), $r['variants']));
            $price = $prices ? array_values($prices)[0] : $price;
            $stock = array_sum(array_map(fn($v) => (int) $v['stock'], $r['variants']));
        }
        $key = $r['category'] ? implode(' > ', $r['category']) : self::NO_CATEGORY;
        $cat = (int) ($s['category_map'][$key] ?? 0);
        $cat = $cat > 0 ? $this->matcher()->refine($cat, $r['name']) : $cat;
        return ['name' => $r['name'], 'code' => $r['barcode'] ?: $r['sku'], 'brand' => $r['brand'], 'category' => $cat > 0 ? ($this->matcher()->labels()[$cat] ?? '') : '',
            'price' => $price['price'] ?? null, 'compare' => $price['compare'] ?? 0, 'stock' => $stock, 'image' => $r['images'][0] ?? '', 'images' => count($r['images']),
            'variants' => count($r['variants']), 'options' => $r['options']];
    }

    // ---------------------------------------------------------------- tek ürün

    public function checkTotal(int $total): void
    {
        $max = setting_int('feeds.max_items', 50000, 100);
        if ($total > $max) {
            throw new \RuntimeException('Dosyada ' . number_format($total, 0, ',', '.') . ' ürün var; bir dosyada en fazla ' . number_format($max, 0, ',', '.') . ' ürün olabilir.');
        }
    }

    /** @return list<string> */
    private function values(array $item, mixed $keys): array
    {
        return $keys === '-' ? [] : $this->importer()->value($item, is_array($keys) ? $keys : (string) $keys);
    }

    /** @return list<string> */
    private function path(array $item, array $m): array
    {
        $path = $this->importer()->categoryPath($this->values($item, $m['category'] ?? []));
        // "Kadın Giyim/Elbiseler": boşluksuz eğik çizgi de yol ayıracıdır
        return count($path) === 1 && str_contains($path[0], '/') ? array_values(array_filter(array_map('trim', explode('/', $path[0])), 'strlen')) : $path;
    }

    /** Ham satırı ortak kayda çevirir. @return array<string, mixed> */
    public function record(array $s, array $item): array
    {
        $m = $s['mapping'];
        $r = $this->offer($s, $item, $m, false);
        $first = fn(string $t) => trim(html_entity_decode((string) ($this->values($item, $m[$t] ?? '')[0] ?? ''), ENT_QUOTES, 'UTF-8'));
        // KDV oranı ve para birimi varyantın içinde yazılı olabilir
        $inner = fn(string $t) => empty($item['_variants']) ? '' : trim((string) ($this->values((array) $item['_variants'][0], $m['variant'][$t] ?? '')[0] ?? ''));
        $vat = Detector::number($first('vat') !== '' ? $first('vat') : $inner('vat'));
        $vat = $vat === null ? (int) $s['options']['default_vat'] : (int) round($vat > 0 && $vat < 1 ? $vat * 100 : $vat);
        $vat = [18 => 20, 8 => 10][$vat] ?? $vat;     // eski oranlar
        $r += [
            'name' => mb_substr($this->stripPrefix($s, trim((string) preg_replace('/\s+/u', ' ', strip_tags($first('name'))))), 0, 255),
            'description' => (string) ($this->values($item, $m['description'] ?? '')[0] ?? ''), 'short_description' => mb_substr(trim(strip_tags($first('short_description'))), 0, 500),
            'brand' => mb_substr($first('brand'), 0, 120), 'category' => $this->path($item, $m), 'currency' => $first('currency') ?: $inner('currency'),
            'vat' => in_array($vat, [0, 1, 10, 20], true) ? $vat : (int) $s['options']['default_vat'],
            'desi' => max(0.0, (float) (Detector::number($first('desi')) ?? 0)), 'weight' => max(0.0, (float) (Detector::number($first('weight')) ?? 0)),
            'model' => mb_substr($first('model'), 0, 120), 'specs' => Detector::specs($item), 'group' => mb_substr($item['_group'] ?? $first('group'), 0, 120), 'variants' => [],
        ];
        if ($r['currency'] === '' && preg_match('/(USD|EUR|GBP|\$|€|£)/u', $first('price'), $c)) {
            $r['currency'] = $c[1];
        }
        foreach ((array) ($item['_variants'] ?? []) as $v) {
            $o = $this->offer($s, (array) $v, (array) ($m['variant'] ?? []));
            if ($o['price'] !== null || $o['stock'] !== null || $o['ext'] !== '') {
                $r['variants'][] = $o;
            }
        }
        if (count($r['variants']) === 1 && !$r['variants'][0]['options']) {
            // tek seçeneksiz varyant = varyantsız ürün; fiyat ve stok varyantın içinde yazılı
            foreach (['sku', 'barcode', 'price', 'sale', 'compare', 'stock'] as $k) {
                if ($r['variants'][0][$k] !== null && $r['variants'][0][$k] !== '') {
                    $r[$k] = $r['variants'][0][$k];
                }
            }
            $r['images'] = $r['images'] ?: $r['variants'][0]['images'];
            $r['variants'] = [];
        }
        foreach ($r['variants'] as $i => &$v) {
            $v['options'] = $v['options'] ?: ['Seçenek' => $v['sku'] !== '' ? $v['sku'] : (string) ($i + 1)];
        }
        unset($v);
        if ($r['ext'] === '') {
            $r['ext'] = $r['group'] !== '' ? $r['group'] : ($r['variants'][0]['ext'] ?? '');
        }
        return $r;
    }

    /** Satılabilir birimin (ürün ya da varyant) kodları, fiyatı, stoğu, seçenekleri. @return array<string, mixed> */
    private function offer(array $s, array $item, array $m, bool $variant = true): array
    {
        $first = fn(string $t) => trim(html_entity_decode((string) ($this->values($item, $m[$t] ?? '')[0] ?? ''), ENT_QUOTES, 'UTF-8'));
        $num = fn(string $t) => $this->amount($s, $first($t));
        $barcode = mb_substr((string) preg_replace('/[^0-9A-Za-z\-]/', '', $first('barcode')), 0, 40);
        $sku = mb_substr($first('sku'), 0, 80);
        $images = [];
        foreach ((array) ($m['images'] ?? []) as $k) {
            foreach ($this->values($item, $k) as $v) {
                foreach (preg_split('~[\s,;|]+(?=(?:https?:)?//)~i', trim($v)) ?: [] as $u) {
                    $u = str_starts_with($u, '//') ? 'https:' . $u : $u;
                    if (preg_match('~^https?://\S+$~i', $u)) {
                        $images[$u] = true;
                    }
                }
            }
        }
        $options = [];
        foreach ((array) ($m['options'] ?? []) as $k) {
            $v = trim((string) ($k === '-' ? '' : ($this->values($item, $k)[0] ?? '')));
            if ($v !== '' && $v !== '-') {
                $options[AutoMap::optionLabel($k)] ??= mb_substr($v, 0, 60);
            }
        }
        foreach (Formats::pairs($item, !$variant) as $k => $v) {
            if (count($options) < 6) {
                $options[mb_substr($k, 0, 60)] ??= mb_substr($v, 0, 60);
            }
        }
        return ['ext' => mb_substr($first('external_id') ?: ($sku ?: $barcode), 0, 150), 'sku' => $sku, 'barcode' => strlen($barcode) >= 6 ? $barcode : '',
            'price' => $num('price'), 'sale' => $num('sale_price'), 'compare' => $num('compare_price'), 'stock' => $this->stock($s, $first('stock')),
            'options' => $options, 'images' => array_slice(array_keys($images), 0, self::MAX_IMAGES)];
    }

    private function amount(array $s, string $raw): ?float
    {
        if (($s['options']['decimal'] ?? '') === '.' && preg_match('/^\D*(\d+)\.(\d{3})\D*$/', $raw, $m)) {
            return (float) ($m[1] . '.' . $m[2]);
        }
        return Detector::number($raw);
    }

    private function stock(array $s, string $raw): ?int
    {
        if ($raw === '') {
            return null;
        }
        $have = max(1, (int) $s['options']['in_stock_qty']);
        if (preg_match('/^\D*\d/', $raw)) {
            $n = (int) max(0, floor((float) (preg_match('/^\s*-?\d+\.\d{3,}\s*$/', $raw) ? $raw : Detector::number($raw))));
        } else {
            $t = Detector::norm($raw);
            $n = preg_match('/(yok|tukendi|outofstock|soldout|false|hayir|pasif)/', $t) ? 0 : (preg_match('/(var|instock|stokta|available|true|evet|mevcut)/', $t) ? $have : 0);
        }
        return $n < (int) $s['options']['min_stock'] ? 0 : min($n, 1000000);
    }

    /** @return array{price: float, compare: float, cost: float}|null */
    private function price(array $s, array $r, array $rates): ?array
    {
        $sale = $r['sale'] !== null && $r['sale'] > 0 && ($r['price'] === null || $r['price'] <= 0 || $r['sale'] < $r['price']) ? $r['sale'] : null;
        $price = $sale ?? $r['price'];
        $compare = $sale !== null && $r['price'] ? $r['price'] : $r['compare'];
        return Pricing::calculate(null, $price, $compare, (string) $r['currency'], (int) $r['vat'], $s['options'], [], $rates);
    }

    public function importItem(array $s, array $item, int $runId, array $rates): array
    {
        if (!$item) {
            return ['error', 0, 'Satır okunamadı', '', ''];
        }
        $item = Formats::normalize($item);
        $r = $this->record($s, $item);
        $o = $s['options'];
        $vendorId = (int) $s['vendor_id'];
        // Aynı grup koduyla ayrı satırlarda gelen varyantlar tek ürünün seçenekleri olur
        $flat = false;
        $container = !empty($item['_container']);
        if (!$r['variants'] && $r['group'] !== '' && $r['options'] && !$container) {
            $flat = true;
            $r['variants'] = [array_intersect_key($r, array_flip(['ext', 'sku', 'barcode', 'price', 'sale', 'compare', 'stock', 'options', 'images']))];
        }
        $grouped = $flat || $container || !empty($item['_image_only']);
        $ext = $grouped ? 'g:' . $r['group'] : $r['ext'];
        $show = $r['sku'] ?: ($r['barcode'] ?: $r['ext']);
        if ($ext === '' || $ext === 'g:') {
            return ['error', 0, 'Barkod, stok kodu ya da ürün no yok; ürün tanınamadı', $r['name'], ''];
        }
        $link = $this->link($s, $ext);
        if ($link && !empty($link['blocked'])) {
            // yönetimden toplu silindi (Yakup, 2 Ocak 2027: "Bir daha getirmesin")
            return ['skipped', 0, 'Yönetimden toplu silindi; yeniden eklenmez', $r['name'], $show];
        }
        $productId = $link ? $this->own((int) $link['product_id'], $vendorId) : 0;
        if (!$productId) {
            $productId = $this->findOwn($vendorId, $r, $grouped ? $r['group'] : '');
        }
        if ($flat && isset($r['options']['#1']) && $productId) {
            // Shopify seçenek adını yalnızca ilk satıra yazar: sonraki satırlar ürünün seçenek adlarını kullanır
            $names = array_column($this->db()->all('SELECT name FROM product_options WHERE product_id = ? ORDER BY sort', [$productId]), 'name');
            $named = [];
            foreach ($r['options'] as $k => $v) {
                $named[$names[(int) substr((string) $k, 1) - 1] ?? $k] = $v;
            }
            $r['options'] = $r['variants'][0]['options'] = $named;
        }
        if (!empty($item['_image_only'])) {
            if ($productId && $r['images']) {
                $this->images($productId, $r['images'], sha1($r['images'][0]));
            }
            return ['unchanged', $productId, '', $r['name'], $show];
        }
        $hash = sha1((string) json_encode([$r, array_intersect_key($o, array_flip(['prices_include_vat', 'default_percent', 'default_fixed', 'rounding', 'decimal', 'currency',
            'in_stock_qty', 'min_stock', 'update_price', 'update_stock', 'update_info', 'default_vat'])), $r['currency'] !== '' && Pricing::currency($r['currency']) !== 'TRY' ? $rates : 0],
            JSON_UNESCAPED_UNICODE));
        $vext = $flat ? 'v:' . mb_substr($r['ext'] !== $r['group'] ? $r['ext'] : sha1((string) json_encode($r['options'])), 0, 180) : '';
        $mark = $flat ? $this->link($s, $vext) : $link;
        if ($productId && $mark && $mark['hash'] === $hash) {
            $this->touch($s, $ext, $productId, $flat ? '' : $hash, $runId);
            if ($flat) {
                $this->touch($s, $vext, $productId, $hash, $runId, (int) $mark['variant_id']);
            }
            return ['unchanged', $productId, '', $r['name'], $show];
        }
        $price = $this->price($s, $r, $rates);
        $variants = [];
        foreach ($r['variants'] as $v) {
            $variants[] = $v + ['amount' => $this->price($s, $v + $r, $rates) ?? $price];
        }

        if (!$productId) {
            [$status, $productId, $msg] = $this->createProduct($s, $r, $price, $variants, $container, $runId);
            if (!$productId) {
                return [$status, 0, $msg, $r['name'], $show];
            }
        } else {
            [$status, $msg] = $this->updateProduct($s, $productId, $r, $price, $variants);
        }
        $this->low = '';
        $variantId = $variants ? $this->syncVariants($s, $productId, $variants, $flat) : 0;
        if ($this->low !== '') {
            [$status, $msg] = ['error', $this->low];
        }
        $p = $this->db()->first('SELECT category_id, approval_status, price FROM products WHERE id = ?', [$productId]);
        if ($p['approval_status'] === 'draft') {
            $missing = $this->attributes($productId, (int) $p['category_id'], $r, $variants);
            if ((float) $p['price'] <= 0) {
                $missing[] = 'fiyat';
            }
            $this->release($productId, $missing);
        }
        $this->touch($s, $ext, $productId, $flat || $status === 'error' ? '' : $hash, $runId);
        if ($flat) {
            $this->touch($s, $vext, $productId, $status === 'error' ? '' : $hash, $runId, $variantId);
        }
        return [$status, $productId, $msg, $r['name'], $show];
    }

    /** @return array{0: string, 1: int, 2: string} */
    private function createProduct(array $s, array $r, ?array $price, array $variants, bool $container, int $runId): array
    {
        $o = $s['options'];
        $vendorId = (int) $s['vendor_id'];
        if (empty($o['create_new'])) {
            return ['skipped', 0, 'Mağazanızda olmayan ürün; yeni ürün ekleme kapalı'];
        }
        if ($r['name'] === '') {
            return ['error', 0, 'Ürün adı yok ve bu kodla kayıtlı ürününüz bulunamadı'];
        }
        $first = $price ?? ($variants[0]['amount'] ?? null);
        if ($first === null && !$container) {
            $cur = Pricing::currency((string) $r['currency']);
            return ['error', 0, $cur !== 'TRY' && empty(Currency::rates($this->app)[$cur]) ? "$cur kuru bilinmiyor" : 'Fiyat yok ya da sıfır'];
        }
        $cat = $this->category($s, $r, $runId);
        if ($cat === -1) {
            return ['skipped', 0, (!empty($o['path_rules']) ? 'Aktarım kuralının dışındaki kategori: ' : 'Bu kategoriyi aktarmamayı seçtiniz: ') . implode(' > ', $r['category'])];
        }
        if ($cat === 0) {
            return ['skipped', 0, 'Kategori seçilmesi gerekiyor: ' . ($r['category'] ? implode(' > ', $r['category']) : self::NO_CATEGORY)];
        }
        $db = $this->db();
        $catalog = $this->app->container->get('catalog');
        $data = [
            'name' => $r['name'], 'sku' => 'S' . $vendorId . '-' . strtoupper(bin2hex(random_bytes(4))), 'barcode' => $variants ? '' : $r['barcode'],
            'description' => $r['description'], 'short_description' => $r['short_description'], 'specs' => $r['specs'], 'price' => $first['price'] ?? 0,
            'compare_price' => $first['compare'] ?? 0, 'vat_rate' => $r['vat'], 'stock' => $variants || $container ? 0 : ($r['stock'] ?? (int) $o['in_stock_qty']), 'track_stock' => 1,
            'active' => 0, 'item_condition' => 'new', 'brand_id' => $r['brand'] !== '' ? $this->importer()->resolveBrand($r['brand'], true) : 0,
            'category_id' => $cat, 'category_ids' => [$cat], 'model' => $r['model'], 'desi' => $r['desi'], 'weight' => $r['weight'],
            'supplier_id' => (int) $s['id'], 'supplier_code' => mb_substr($r['ext'], 0, 120),
        ];
        $id = $db->transaction(function () use ($db, $catalog, $data, $vendorId, $r) {
            $id = $catalog->save($data);
            $db->update('products', ['vendor_id' => $vendorId, 'seller_sku' => mb_substr($r['group'] !== '' && $r['variants'] ? $r['group'] : $r['sku'], 0, 80),
                'approval_status' => 'draft', 'reject_reason' => ''], ['id' => $id]);
            return $id;
        });
        if ($r['images']) {
            $this->images($id, $r['images']);
        }
        return ['created', $id, ''];
    }

    /** @return array{0: string, 1: string} */
    private function updateProduct(array $s, int $id, array $r, ?array $price, array $variants): array
    {
        $o = $s['options'];
        $db = $this->db();
        $p = $db->first('SELECT * FROM products WHERE id = ?', [$id]);
        $data = [];
        $status = 'updated';
        $msg = '';
        $hasVariants = $variants || $db->value('SELECT id FROM product_variants WHERE product_id = ? LIMIT 1', [$id]);
        if (!$hasVariants) {
            if (!empty($o['update_price']) && $price && !$p['price_locked']) {
                if ($this->tooLow($o, (float) $p['price'], $price['price'])) {
                    [$status, $msg] = ['error', $this->lowMessage((float) $p['price'], $price['price'])];
                } else {
                    $data += ['price' => $price['price'], 'compare_price' => $price['compare']];
                }
            }
            if (!empty($o['update_stock']) && $r['stock'] !== null) {
                $data['stock'] = $r['stock'];
            }
        } elseif (!$variants && ($r['stock'] !== null || $price)) {
            // yalnızca barkod/stok kodu + stok/fiyat içeren güncelleme dosyasında varyant satırı
            $v = $this->findVariant($id, $r);
            if ($v) {
                $this->ownPrices($id);
                $v['price'] = (float) $v['price'] > 0 ? $v['price'] : $p['price'];
                $row = [];
                if (!empty($o['update_price']) && $price && !$p['price_locked']) {
                    if ($this->tooLow($o, (float) $v['price'], $price['price'])) {
                        [$status, $msg] = ['error', $this->lowMessage((float) $v['price'], $price['price'])];
                    } else {
                        $row = ['price' => $price['price'], 'compare_price' => $price['compare']];
                    }
                }
                if (!empty($o['update_stock']) && $r['stock'] !== null) {
                    $row['stock'] = $r['stock'];
                }
                if ($row) {
                    $db->update('product_variants', $row, ['id' => $v['id']]);
                    $this->recompute($id);
                }
            }
        }
        if (!empty($o['update_info'])) {
            foreach (['name', 'description', 'short_description', 'model'] as $k) {
                if ($r[$k] !== '') {
                    $data[$k] = $r[$k];
                }
            }
            if ($r['brand'] !== '') {
                $data['brand_id'] = $this->importer()->resolveBrand($r['brand'], true);
            }
            if ($r['desi'] > 0) {
                $data['desi'] = $r['desi'];
            }
            if ($r['images']) {
                $this->images($id, $r['images'], '', true);
            }
        } elseif ($r['images'] && !(int) $db->value('SELECT COUNT(*) FROM product_images WHERE product_id = ?', [$id])) {
            $this->images($id, $r['images']);
        }
        if ($data) {
            if (isset($data['name'])) {
                $data['slug'] = $p['slug'];      // yayındaki ürünün adresi değişmesin
            }
            $this->app->container->get('catalog')->save($data, $id);
            // yayındaki ürünün adı, açıklaması ya da markası değiştiyse elle düzenlemedeki gibi yeniden onaya gider; bu sırada satışta kalır
            $changed = array_filter(array_intersect_key($data, array_flip(['name', 'description', 'short_description', 'model', 'brand_id'])),
                fn($v, $k) => trim($k === 'description' ? clean_html((string) $v) : (string) $v) !== trim((string) $p[$k]), ARRAY_FILTER_USE_BOTH);
            if ($changed && $p['approval_status'] === 'approved' && setting('vendor.product_approval', '1') === '1' && setting('vendor.reapprove_on_edit', '1') === '1' && !$this->autoApprove($id)) {
                $db->update('products', ['approval_status' => 'pending'], ['id' => $id]);
            }
        }
        return [$status, $msg];
    }

    /** Bozuk dosya yüzünden ürün yok pahasına satılmasın: fiyat bir seferde %60'tan fazla düşerse uygulanmaz. */
    private function tooLow(array $o, float $old, float $new): bool
    {
        return !empty($o['price_guard']) && $old > 0 && $new < $old * 0.4;
    }

    private function lowMessage(float $old, float $new): string
    {
        return 'Fiyat çok düştü (' . money($old) . ' → ' . money($new) . '), güvenlik için uygulanmadı. Doğruysa aktarım ayarından "ani fiyat düşüşü koruması"nı kapatın.';
    }

    /** Onay akışı: eksiği olmayan yeni ürün onaya gider; onay kapalıysa yayına girer. @param list<string> $missing */
    private function release(int $id, array $missing): void
    {
        if ($missing) {
            $this->db()->update('products', ['approval_status' => 'draft', 'active' => 0, 'reject_reason' => mb_substr('Eksik bilgi: ' . implode(', ', $missing), 0, 255)], ['id' => $id]);
            return;
        }
        $needs = setting('vendor.product_approval', '1') === '1' && !$this->autoApprove($id);
        $this->db()->update('products', ['approval_status' => $needs ? 'pending' : 'approved', 'active' => $needs ? 0 : 1, 'reject_reason' => '', 'approved_at' => $needs ? null : $this->db()->now()], ['id' => $id]);
    }

    /**
     * Dosyadaki özellikleri (Renk, Materyal…) kategorinin özelliklerine yazar.
     * @return list<string> zorunlu olup dosyada bulunmayan özellikler
     */
    private function attributes(int $productId, int $catId, array $r, array $variants): array
    {
        $svc = $this->app->container->get('catalog.attributes');
        $attrs = $svc->forCategory($catId);
        if (!$attrs) {
            return [];
        }
        $have = [];
        foreach ($r['specs'] as $sp) {
            $have[slugify((string) $sp['k'], '')][] = (string) $sp['v'];
        }
        foreach (array_merge([$r['options']], array_column($variants, 'options')) as $opts) {
            foreach ($opts as $k => $v) {
                $have[slugify((string) $k, '')][] = (string) $v;
            }
        }
        $old = $svc->valuesFor($productId);
        $values = [];
        $missing = [];
        foreach ($attrs as $a) {
            $id = (int) $a['id'];
            $vals = array_values(array_unique($have[slugify((string) $a['name'], '')] ?? []));
            if (in_array($a['type'], ['select', 'multiselect'], true)) {
                $bySlug = [];
                foreach ($a['options'] as $opt) {
                    $bySlug[slugify($opt, '')] = $opt;
                }
                $vals = array_values(array_filter(array_map(fn($v) => $bySlug[slugify($v, '')] ?? '', $vals), 'strlen'));
            }
            $values[$id] = $a['type'] === 'multiselect' ? $vals : array_slice($vals, 0, 1);
            if (!$values[$id] && !empty($old[$id])) {
                $values[$id] = $old[$id];
            }
            if ($a['required'] && !$values[$id]) {
                $missing[] = (string) $a['name'];
            }
        }
        [$clean] = $svc->validate($catId, array_filter($values));
        $svc->saveValues($productId, $catId, $clean);
        return $missing;
    }

    /** Dosyadaki kategori → Rafımda kategorisi. 0: seçilmesi gerekiyor, -1: aktarılmayacak */
    private function category(array $s, array $r, int $runId): int
    {
        $sid = (int) $s['id'];
        if (!empty($s['options']['path_rules'])) {
            return $this->ruleCategory((array) $s['options']['path_rules'], $r);
        }
        $key = $r['category'] ? implode(' > ', $r['category']) : self::NO_CATEGORY;
        if ($this->catRun !== $runId) {
            $this->catRun = $runId;      // satıcı iki aktarım arasında kategori seçmiş olabilir
            $this->catCache = [$sid => array_map('intval', $s['category_map'])];
        }
        $id = $this->catCache[$sid][$key] ?? null;
        if ($id === null || ($id > 0 && !$this->matcher()->usable($id))) {
            // dosyaya sonradan eklenmiş kategori
            $m = $r['category'] ? $this->matcher()->match($r['category'], (int) $s['vendor_id'], [$r['name']]) : ['id' => 0, 'how' => '', 'suggest' => []];
            $id = $this->catCache[$sid][$key] = $m['id'];
            $fresh = $this->importer()->source($sid);
            $fresh['category_map'][$key] = $id;
            $fresh['detected']['categories'][$key] ??= 1;
            if ($id) {
                $fresh['detected']['auto'][$key] = $m['how'];
            } elseif ($m['suggest']) {
                $fresh['detected']['suggest'][$key] = $m['suggest'];
            }
            $this->importer()->saveSource(['category_map' => $fresh['category_map'], 'detected' => $fresh['detected']], $sid);
        }
        if ($id === 0) {
            return $r['category'] ? 0 : $this->matcher()->fromName($r['name']);
        }
        return $id > 0 ? $this->matcher()->refine($id, $r['name']) : $id;
    }

    /** Ürün adlarının başındaki mağaza adı ("Mağaza Marka Model" → "Marka Model"); mağaza adı zaten satıcı olarak görünür. */
    private function stripPrefix(array $s, string $name): string
    {
        $p = trim((string) ($s['options']['strip_name_prefix'] ?? ''));
        if ($p !== '' && mb_stripos($name, $p . ' ') === 0 && mb_strlen($name) > mb_strlen($p) + 3) {
            return trim(mb_substr($name, mb_strlen($p)));
        }
        return $name;
    }

    /** Yönetimin "ürünleri onaysız yayınlansın" dediği mağazanın ürünü mü */
    private function autoApprove(int $productId): bool
    {
        return (bool) $this->db()->value('SELECT v.auto_approve FROM products p JOIN vendors v ON v.id = p.vendor_id WHERE p.id = ?', [$productId]);
    }

    /**
     * Kurallı aktarım: dosyadaki kategori yolunun ilk adı kurallardan birine uyarsa o Rafımda kategorisine (alt türü ürün adından),
     * hiçbirine uymazsa ürün aktarılmaz (ör. bir mağazadan yalnızca iki ana kategorinin ürünleri alınır, aksesuarlar alınmaz).
     * Kural: ['from' => dosyadaki ilk kategori adı, 'to' => Rafımda kategori adı, 'default' => alt tür bulunamazsa konacak en alt kategori adı]
     */
    private function ruleCategory(array $rules, array $r): int
    {
        $first = mb_strtolower(trim((string) ($r['category'][0] ?? '')));
        foreach ($rules as $rule) {
            if ($first === '' || mb_strtolower(trim((string) ($rule['from'] ?? ''))) !== $first) {
                continue;
            }
            if (!empty($rule['setting']) && setting((string) $rule['setting'], '1') !== '1') {
                return -1;   // yönetim bu bölümü kapattı: aktarılmaz
            }
            $id = $this->matcher()->byName((string) ($rule['to'] ?? ''));
            if (!$id) {
                return 0;
            }
            // alt tür ürün adından ya da dosyadaki alt kategoriden ("Elbiseler > Abiye Elbise")
            $id = $this->matcher()->refine($id, $r['name'] . ' ' . implode(' ', array_slice($r['category'], 1)));
            if (!$this->matcher()->isLeaf($id) && !empty($rule['default'])) {
                $id = $this->matcher()->byName((string) $rule['default']) ?: $id;
            }
            return $this->matcher()->isLeaf($id) ? $id : 0;
        }
        return -1;
    }

    /**
     * Ayara bağlı kuralların hedef kategorilerindeki ürünleri kapatır ya da geri açar.
     * Kapatılanlar işaretlenir; açınca yalnızca bu yüzden kapananlar satışa döner. @return int etkilenen ürün
     */
    public function applySectionSwitch(string $settingKey): int
    {
        $db = $this->db();
        if (!$db->tableExists('import_sources')) {
            return 0;
        }
        $on = setting($settingKey, '1') === '1';
        $now = $db->now();
        $count = 0;
        foreach ($db->all("SELECT id, vendor_id, options FROM import_sources WHERE options LIKE ?", ['%' . $settingKey . '%']) as $src) {
            $o = json_decode((string) $src['options'], true) ?: [];
            $cats = [];
            foreach ((array) ($o['path_rules'] ?? []) as $rule) {
                if (($rule['setting'] ?? '') === $settingKey && ($id = $this->matcher()->byName((string) ($rule['to'] ?? '')))) {
                    array_push($cats, ...$this->app->container->get('catalog')->descendantIds($id));
                }
            }
            if (!$cats) {
                continue;
            }
            $in = implode(',', array_map('intval', array_unique($cats)));
            $vid = (int) $src['vendor_id'];
            if ($on) {
                $count += $db->query("UPDATE products SET active = 1, updated_at = ? WHERE vendor_id = ? AND source_hidden = 1 AND category_id IN ($in) AND vendor_paused = 0
                    AND vendor_archived = 0 AND vacation_hidden = 0 AND approval_status = 'approved'", [$now, $vid])->rowCount();
                $db->query("UPDATE products SET source_hidden = 0 WHERE vendor_id = ? AND source_hidden = 1 AND category_id IN ($in)", [$vid]);
            } else {
                $count += $db->query("UPDATE products SET active = 0, source_hidden = 1, updated_at = ? WHERE vendor_id = ? AND active = 1 AND category_id IN ($in)
                    AND id IN (SELECT product_id FROM import_links WHERE source_id = ?)", [$now, $vid, (int) $src['id']])->rowCount();
            }
        }
        $this->app->container->get('catalog')->flush();
        return $count;
    }

    // ---------------------------------------------------------------- varyantlar

    /** @param list<array<string, mixed>> $variants @param bool $flat her varyant ayrı satırda mı @return int son varyantın kimliği */
    private function syncVariants(array $s, int $productId, array $variants, bool $flat): int
    {
        $o = $s['options'];
        $db = $this->db();
        $vendorId = (int) $s['vendor_id'];
        $locked = (int) $db->value('SELECT price_locked FROM products WHERE id = ?', [$productId]);
        $this->ownPrices($productId);
        $seen = [];
        $id = 0;
        foreach ($variants as $v) {
            $cur = $this->findVariant($productId, $v);
            $row = ['title' => mb_substr(implode(' / ', $v['options']), 0, 190), 'option_map' => json_encode($v['options'], JSON_UNESCAPED_UNICODE), 'barcode' => $v['barcode'], 'seller_sku' => $v['sku']];
            $low = $cur && $v['amount'] && !empty($o['update_price']) && !$locked && $this->tooLow($o, (float) $cur['price'], $v['amount']['price']);
            if ($low) {
                $this->low = $this->lowMessage((float) $cur['price'], $v['amount']['price']);
            }
            if ($v['amount'] && (!$cur || (!empty($o['update_price']) && !$locked && !$low))) {
                $row += ['price' => $v['amount']['price'], 'compare_price' => $v['amount']['compare']];
            }
            if (!$cur || (!empty($o['update_stock']) && $v['stock'] !== null)) {
                $row['stock'] = $v['stock'] ?? (int) $o['in_stock_qty'];
            }
            if ($cur) {
                $db->update('product_variants', $row, ['id' => $cur['id']]);
                $id = (int) $cur['id'];
            } else {
                $id = $db->insert('product_variants', $row + ['product_id' => $productId, 'sku' => 'S' . $vendorId . '-' . strtoupper(bin2hex(random_bytes(5))), 'image_id' => 0, 'active' => 1,
                    'price' => 0, 'compare_price' => 0, 'sort' => (int) $db->value('SELECT COUNT(*) FROM product_variants WHERE product_id = ?', [$productId])]);
                if ($v['images']) {
                    $this->images($productId, array_slice($v['images'], 0, 1), sha1($v['images'][0]));
                }
            }
            $seen[] = $id;
        }
        if (!$flat && $seen && !empty($o['update_stock'])) {
            $db->query('UPDATE product_variants SET stock = 0 WHERE product_id = ? AND id NOT IN (' . implode(',', $seen) . ')', [$productId]);   // dosyadan çıkarılan seçenek
        }
        $this->recompute($productId);
        return $id;
    }

    /** @return array<string, mixed>|null */
    private function findVariant(int $productId, array $v): ?array
    {
        $rows = $this->db()->all('SELECT * FROM product_variants WHERE product_id = ?', [$productId]);
        foreach (['barcode', 'sku'] as $k) {
            foreach ($rows as $row) {
                if ($v[$k] !== '' && $row[$k === 'sku' ? 'seller_sku' : 'barcode'] === $v[$k]) {
                    return $row;
                }
            }
        }
        foreach ($rows as $row) {
            if ($v['options'] && json_decode((string) $row['option_map'], true) == $v['options']
                && ($v['barcode'] === '' || $row['barcode'] === '') && ($v['sku'] === '' || $row['seller_sku'] === '')) {
                return $row;
            }
        }
        return null;
    }

    /** Fiyatı boş varyant ürün fiyatını kullanır; ürün fiyatı değişmeden önce o fiyat varyanta yazılır. */
    private function ownPrices(int $productId): void
    {
        $this->db()->query('UPDATE product_variants SET price = (SELECT price FROM products WHERE id = ?) WHERE product_id = ? AND price <= 0', [$productId, $productId]);
    }

    /** Seçenek listesi, toplam stok ve "en düşük fiyat" varyantlardan hesaplanır. */
    public function recompute(int $productId): void
    {
        $db = $this->db();
        $rows = $db->all('SELECT * FROM product_variants WHERE product_id = ? AND active = 1 ORDER BY sort, id', [$productId]);
        if (!$rows) {
            return;
        }
        $opts = [];
        foreach ($rows as $v) {
            foreach ((array) json_decode((string) $v['option_map'], true) as $k => $val) {
                $opts[(string) $k][(string) $val] = true;
            }
        }
        $db->delete('product_options', ['product_id' => $productId]);
        $i = 0;
        foreach ($opts as $k => $vals) {
            $db->insert('product_options', ['product_id' => $productId, 'name' => mb_substr((string) $k, 0, 80),
                'option_values' => json_encode(array_map('strval', array_keys($vals)), JSON_UNESCAPED_UNICODE), 'sort' => $i++]);
        }
        $data = ['stock' => array_sum(array_map(fn($v) => (int) $v['stock'], $rows)), 'updated_at' => $db->now()];
        $priced = array_filter($rows, fn($v) => (float) $v['price'] > 0);
        $inStock = array_filter($priced, fn($v) => (int) $v['stock'] > 0) ?: $priced;
        if ($inStock) {
            usort($inStock, fn($a, $b) => (float) $a['price'] <=> (float) $b['price']);
            $data += ['price' => $inStock[0]['price'], 'compare_price' => $inStock[0]['compare_price']];
        }
        $db->update('products', $data, ['id' => $productId]);
        $this->app->events()->dispatch('product.updated', ['id' => $productId]);
    }

    // ---------------------------------------------------------------- bağlantı kayıtları

    private function own(int $productId, int $vendorId): int
    {
        return $productId ? (int) $this->db()->value('SELECT id FROM products WHERE id = ? AND vendor_id = ?', [$productId, $vendorId]) : 0;
    }

    /** Satıcının aynı barkodlu ya da aynı stok kodlu ürünü: aynı ürün iki kez açılmaz. */
    private function findOwn(int $vendorId, array $r, string $group): int
    {
        $db = $this->db();
        $offers = array_merge([$r], $r['variants']);
        foreach ($offers as $v) {
            if ($v['barcode'] !== '') {
                $id = (int) ($db->value('SELECT id FROM products WHERE barcode = ? AND vendor_id = ? ORDER BY id LIMIT 1', [$v['barcode'], $vendorId])
                    ?: $db->value('SELECT p.id FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.barcode = ? AND p.vendor_id = ? ORDER BY p.id LIMIT 1', [$v['barcode'], $vendorId]));
                if ($id) {
                    return $id;
                }
            }
        }
        foreach (array_filter(array_merge([$group], array_column($offers, 'sku')), 'strlen') as $sku) {
            $id = (int) ($db->value('SELECT id FROM products WHERE vendor_id = ? AND (seller_sku = ? OR sku = ?) ORDER BY id LIMIT 1', [$vendorId, $sku, $sku])
                ?: $db->value('SELECT p.id FROM products p JOIN product_variants v ON v.product_id = p.id WHERE p.vendor_id = ? AND v.seller_sku = ? ORDER BY p.id LIMIT 1', [$vendorId, $sku]));
            if ($id) {
                return $id;
            }
        }
        return 0;
    }

    /** @return array<string, mixed>|null */
    private function link(array $s, string $ext): ?array
    {
        return $this->db()->first('SELECT * FROM import_links WHERE source_id = ? AND external_id = ?', [$s['id'], $ext]);
    }

    private function touch(array $s, string $ext, int $productId, string $hash, int $runId, int $variantId = 0): void
    {
        $db = $this->db();
        $row = ['product_id' => $productId, 'hash' => $hash, 'last_run_id' => $runId, 'variant_id' => $variantId, 'updated_at' => $db->now()];
        $l = $this->link($s, $ext);
        $l ? $db->update('import_links', $row, ['id' => $l['id']]) : $db->insert('import_links', $row + ['source_id' => $s['id'], 'external_id' => $ext]);
    }

    /** @param list<string> $urls */
    private function images(int $productId, array $urls, string $key = '', bool $replace = false): void
    {
        $this->app->queue()->push('importer.images', ['product_id' => $productId, 'urls' => array_slice($urls, 0, self::MAX_IMAGES), 'replace' => $replace], 0,
            'importer.images.' . $productId . ($key !== '' ? '.' . substr($key, 0, 12) : ''), 3);
    }

    public function missing(array $s, array $run): array
    {
        if (($s['options']['missing'] ?? 'none') !== 'stock0' || (int) $run['total'] === 0) {
            return [0, ''];
        }
        $db = $this->db();
        // yönetimin kapattığı bölümün ürünleri bilerek aktarılmadı: eksik sayılmaz
        // toplu silinenler (blocked) de eksik sayılmaz: ürünleri bilerek silindi
        $hidden = ' AND blocked = 0 AND product_id NOT IN (SELECT id FROM products WHERE source_hidden = 1)';
        $all = (int) $db->value('SELECT COUNT(*) FROM import_links WHERE source_id = ?' . $hidden, [$s['id']]);
        $gone = $db->all('SELECT id, product_id, variant_id FROM import_links WHERE source_id = ? AND last_run_id != ?' . $hidden, [$s['id'], $run['id']]);
        if (!$gone) {
            return [0, ''];
        }
        if (count($gone) > max(5, $all * 0.5) || (int) $run['errors'] > max(20, (int) $run['total'] * 0.3)) {
            return [0, count($gone) . ' ürün bu dosyada yok ama dosya eksik göründüğü için stokları kapatılmadı.'];
        }
        $n = 0;
        foreach ($gone as $l) {
            $pid = $this->own((int) $l['product_id'], (int) $s['vendor_id']);
            if (!$pid) {
                continue;
            }
            if ((int) $l['variant_id']) {
                $n += $db->query('UPDATE product_variants SET stock = 0 WHERE id = ? AND product_id = ? AND stock > 0', [$l['variant_id'], $pid])->rowCount();
                $this->recompute($pid);
            } else {
                $n += $db->query('UPDATE products SET stock = 0, updated_at = ? WHERE id = ? AND stock > 0', [$db->now(), $pid])->rowCount();
                $db->update('product_variants', ['stock' => 0], ['product_id' => $pid]);
                $this->app->events()->dispatch('product.updated', ['id' => $pid]);
            }
            $db->update('import_links', ['hash' => ''], ['id' => $l['id']]);
        }
        return [$n, ''];
    }
}
