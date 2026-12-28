<?php
declare(strict_types=1);

namespace Sp\Modules\Feeds;

use Sp\Core\App;
use Sp\Modules\Catalog\Catalog;

/**
 * Rafımda'dan satıcının kendi sitesine ürün çıkışı. Satıcı, sitesine gizli bir bağlantı girer; site ürünleri, fiyatı ve stoğu oradan çeker.
 * Yalnızca o satıcının yayındaki ürünleri yer alır. Dosya diskte hazırlanır ve en fazla 15 dakika eski olur.
 */
final class OutFeed
{
    public const FORMATS = ['xml' => 'XML (çoğu site yazılımı)', 'google' => 'Google Merchant XML', 'xlsx' => 'Excel (.xlsx)', 'csv' => 'CSV'];
    public const MAX_FEEDS = 10;
    /** Excel/CSV sütunları; aynı dosya Rafımda'ya geri yüklenebilir */
    public const COLUMNS = ['Barkod', 'Stok kodu', 'Model kodu', 'Ürün adı', 'Marka', 'Kategori', 'Satış fiyatı (KDV dahil)', 'Piyasa fiyatı', 'KDV oranı', 'Stok', 'Renk', 'Beden', 'Boyut',
        'Seçenek', 'Desi', 'Görsel 1', 'Görsel 2', 'Görsel 3', 'Görsel 4', 'Görsel 5', 'Kısa açıklama', 'Açıklama'];
    private const TTL = 900;

    public function __construct(private App $app)
    {
    }

    // ---------------------------------------------------------------- bağlantılar

    /** @return list<array<string, mixed>> */
    public function feeds(int $vendorId): array
    {
        return $this->app->db()->all('SELECT * FROM vendor_feeds WHERE vendor_id = ? ORDER BY id', [$vendorId]);
    }

    /** @param array<string, mixed> $in */
    public function save(int $vendorId, array $in, int $id = 0): int
    {
        $db = $this->app->db();
        $row = ['name' => mb_substr(trim((string) ($in['name'] ?? '')) ?: 'Kendi sitem', 0, 120), 'only_stock' => empty($in['only_stock']) ? 0 : 1,
            'format' => isset(self::FORMATS[$in['format'] ?? '']) ? $in['format'] : 'xml', 'percent' => max(-90, min(500, (float) (parse_number((string) ($in['percent'] ?? '0')) ?? 0))),
            'updated_at' => $db->now()];
        if ($id) {
            $db->update('vendor_feeds', $row, ['id' => $id, 'vendor_id' => $vendorId]);
            $this->forget($id);
            return $id;
        }
        if (count($this->feeds($vendorId)) >= self::MAX_FEEDS) {
            throw new \RuntimeException('En fazla ' . self::MAX_FEEDS . ' bağlantı oluşturabilirsiniz.');
        }
        return $db->insert('vendor_feeds', $row + ['vendor_id' => $vendorId, 'token' => bin2hex(random_bytes(20)), 'active' => 1, 'hits' => 0, 'created_at' => $db->now()]);
    }

    /** Bağlantı başkasının eline geçtiyse yenilenir; eskisi hemen kapanır. */
    public function renew(int $vendorId, int $id): void
    {
        $this->app->db()->update('vendor_feeds', ['token' => bin2hex(random_bytes(20))], ['id' => $id, 'vendor_id' => $vendorId]);
    }

    public function delete(int $vendorId, int $id): void
    {
        if ($this->app->db()->delete('vendor_feeds', ['id' => $id, 'vendor_id' => $vendorId])) {
            $this->forget($id);
        }
    }

    public static function url(array $feed): string
    {
        return url('/satici-feed/' . $feed['token'] . '.' . self::ext($feed['format']));
    }

    public static function ext(string $format): string
    {
        return $format === 'google' ? 'xml' : $format;
    }

    public static function mime(string $format): string
    {
        return match ($format) {
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'csv' => 'text/csv; charset=utf-8',
            default => 'application/xml; charset=utf-8',
        };
    }

    private function dir(): string
    {
        $dir = (string) ($this->app->container->get('config')->get('paths.cache') ?: $this->app->path('storage/cache')) . '/feeds';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir;
    }

    private function forget(int $id): void
    {
        foreach (glob($this->dir() . "/feed-$id.*") ?: [] as $f) {
            @unlink($f);
        }
    }

    /** Gizli adresle gelen istek. @return array{0: array<string, mixed>, 1: string}|null [bağlantı, dosya yolu] */
    public function open(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{40}$/', $token)) {
            return null;
        }
        $db = $this->app->db();
        $f = $db->first("SELECT f.* FROM vendor_feeds f JOIN vendors v ON v.id = f.vendor_id WHERE f.token = ? AND f.active = 1 AND v.status = 'approved'", [$token]);
        if (!$f) {
            return null;
        }
        $path = $this->dir() . '/feed-' . $f['id'] . '.' . self::ext($f['format']);
        clearstatcache(true, $path);
        if (!is_file($path) || filemtime($path) < time() - self::TTL) {
            $tmp = $path . '.' . bin2hex(random_bytes(4));
            $this->build((int) $f['vendor_id'], (string) $f['format'], $tmp, (float) $f['percent'], (bool) $f['only_stock']);
            rename($tmp, $path);
        }
        $db->query('UPDATE vendor_feeds SET hits = hits + 1, last_hit_at = ? WHERE id = ?', [$db->now(), $f['id']]);
        return [$f, $path];
    }

    // ---------------------------------------------------------------- dosya üretimi

    public function count(int $vendorId): int
    {
        return (int) $this->app->db()->value('SELECT COUNT(*) FROM products WHERE vendor_id = ? AND active = 1', [$vendorId]);
    }

    /** @return \Generator<int, array<string, mixed>> */
    private function products(int $vendorId, float $percent, bool $onlyStock, bool $all): \Generator
    {
        $db = $this->app->db();
        $catalog = $this->app->container->get('catalog');
        $media = $this->app->container->get('media');
        $paths = [];
        $last = 0;
        $price = fn(float $v) => $percent == 0.0 ? round($v, 2) : round($v * (1 + $percent / 100), 2);
        while (true) {
            $rows = $db->all('SELECT p.*, b.name AS brand_name FROM products p LEFT JOIN brands b ON b.id = p.brand_id WHERE p.vendor_id = ? AND p.id > ?' . ($all ? '' : ' AND p.active = 1')
                . ($onlyStock ? ' AND p.stock > 0' : '') . ' ORDER BY p.id LIMIT 300', [$vendorId, $last]);
            if (!$rows) {
                return;
            }
            $ids = implode(',', array_map(fn($p) => (int) $p['id'], $rows));
            $images = $variants = [];
            foreach ($db->all("SELECT pi.product_id, m.path FROM product_images pi JOIN media m ON m.id = pi.media_id WHERE pi.product_id IN ($ids) ORDER BY pi.sort, pi.id") as $i) {
                $images[(int) $i['product_id']][] = $media->url($i['path']);
            }
            foreach ($db->all("SELECT * FROM product_variants WHERE product_id IN ($ids) AND active = 1 ORDER BY sort, id") as $v) {
                $variants[(int) $v['product_id']][] = ['id' => (int) $v['id'], 'sku' => $v['seller_sku'] ?: $v['sku'], 'barcode' => $v['barcode'], 'stock' => max(0, (int) $v['stock']),
                    'price' => $price((float) $v['price'] > 0 ? (float) $v['price'] : -1), 'compare' => $price((float) $v['compare_price']), 'options' => (array) json_decode((string) $v['option_map'], true)];
            }
            foreach ($rows as $p) {
                $last = $id = (int) $p['id'];
                $cid = (int) $p['category_id'];
                $paths[$cid] ??= $cid ? implode(' > ', array_column($catalog->categoryPath($cid), 'name')) : '';
                $main = $price((float) $p['price']);
                yield ['id' => $id, 'sku' => $p['seller_sku'] ?: $p['sku'], 'barcode' => $p['barcode'], 'name' => $p['name'], 'brand' => (string) $p['brand_name'], 'category' => $paths[$cid],
                    'price' => $main, 'compare' => (float) $p['compare_price'] > (float) $p['price'] ? $price((float) $p['compare_price']) : 0.0, 'vat' => (int) $p['vat_rate'], 'stock' => max(0, (int) $p['stock']),
                    'desi' => (float) $p['desi'], 'weight' => (float) $p['weight'], 'short' => $p['short_description'], 'description' => $p['description'], 'url' => Catalog::productUrl($p),
                    'specs' => (array) json_decode((string) $p['specs'], true), 'images' => array_slice($images[$id] ?? [], 0, 10),
                    'variants' => array_map(fn($v) => ['price' => $v['price'] > 0 ? $v['price'] : $main] + $v, $variants[$id] ?? [])];
            }
        }
    }

    /** @param bool $all yayında olmayanlar da (satıcının kendi listesi) */
    public function build(int $vendorId, string $format, string $path, float $percent = 0, bool $onlyStock = false, bool $all = false): void
    {
        $items = $this->products($vendorId, $percent, $onlyStock, $all);
        match ($format) {
            'xlsx' => $this->xlsx($items, $path),
            'csv' => $this->csv($items, $path),
            'google' => $this->google($items, $path),
            default => $this->xml($items, $path),
        };
    }

    /** XML'de yasak denetim karakterleri atılır, özel karakterler kaçırılır. */
    public static function xmlText(string $s): string
    {
        return htmlspecialchars(self::clean($s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function clean(string $s): string
    {
        $s = mb_check_encoding($s, 'UTF-8') ? $s : mb_scrub($s, 'UTF-8');
        return (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s);
    }

    private static function num(float $v): string
    {
        return number_format($v, 2, '.', '');
    }

    private function writer(string $path): \XMLWriter
    {
        $w = new \XMLWriter();
        $w->openUri($path);
        $w->setIndent(true);
        $w->startDocument('1.0', 'UTF-8');
        return $w;
    }

    private static function el(\XMLWriter $w, string $name, string|int|float $v): void
    {
        $w->writeElement($name, is_float($v) ? self::num($v) : self::clean((string) $v));
    }

    private static function cdata(\XMLWriter $w, string $name, string $v): void
    {
        $w->startElement($name);
        $w->writeRaw('<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', self::clean($v)) . ']]>');
        $w->endElement();
    }

    private function xml(\Generator $items, string $path): void
    {
        $w = $this->writer($path);
        $w->startElement('products');
        foreach ($items as $n => $p) {
            $w->startElement('product');
            self::el($w, 'id', $p['id']);
            self::el($w, 'stock_code', $p['sku']);
            self::el($w, 'barcode', $p['barcode']);
            self::cdata($w, 'name', $p['name']);
            self::cdata($w, 'brand', $p['brand']);
            self::cdata($w, 'category', $p['category']);
            self::el($w, 'price', $p['price']);
            self::el($w, 'list_price', max($p['compare'], $p['price']));
            self::el($w, 'currency', 'TRY');
            self::el($w, 'vat_included', 'true');
            self::el($w, 'vat_rate', $p['vat']);
            self::el($w, 'stock', $p['stock']);
            self::el($w, 'desi', $p['desi']);
            self::el($w, 'weight', $p['weight']);
            self::cdata($w, 'short_description', $p['short']);
            self::cdata($w, 'description', $p['description']);
            $w->startElement('images');
            foreach ($p['images'] as $u) {
                self::el($w, 'image', $u);
            }
            $w->endElement();
            $w->startElement('attributes');
            foreach ($p['specs'] as $sp) {
                $w->startElement('attribute');
                $w->writeAttribute('name', self::clean((string) ($sp['k'] ?? '')));
                $w->text(self::clean((string) ($sp['v'] ?? '')));
                $w->endElement();
            }
            $w->endElement();
            if ($p['variants']) {
                $w->startElement('variants');
                foreach ($p['variants'] as $v) {
                    $w->startElement('variant');
                    self::el($w, 'id', $v['id']);
                    self::el($w, 'stock_code', $v['sku']);
                    self::el($w, 'barcode', $v['barcode']);
                    self::el($w, 'price', $v['price']);
                    self::el($w, 'list_price', max($v['compare'], $v['price']));
                    self::el($w, 'stock', $v['stock']);
                    $w->startElement('options');
                    foreach ($v['options'] as $k => $val) {
                        $w->startElement('option');
                        $w->writeAttribute('name', self::clean((string) $k));
                        $w->text(self::clean((string) $val));
                        $w->endElement();
                    }
                    $w->endElement();
                    $w->endElement();
                }
                $w->endElement();
            }
            $w->endElement();
            if ($n % 200 === 0) {
                $w->flush();
            }
        }
        $w->endElement();
        $w->endDocument();
        $w->flush();
    }

    private function google(\Generator $items, string $path): void
    {
        $w = $this->writer($path);
        $w->startElement('rss');
        $w->writeAttribute('version', '2.0');
        $w->writeAttribute('xmlns:g', 'http://base.google.com/ns/1.0');
        $w->startElement('channel');
        self::el($w, 'title', setting('site.name', 'Rafımda'));
        self::el($w, 'link', url('/'));
        self::el($w, 'description', 'Ürünler');
        foreach ($items as $p) {
            foreach ($p['variants'] ?: [null] as $v) {
                $o = $v ?? $p;
                $w->startElement('item');
                self::el($w, 'g:id', $o['sku'] ?: (string) $o['id']);
                if ($v) {
                    self::el($w, 'g:item_group_id', $p['sku']);
                }
                self::el($w, 'g:title', $p['name'] . ($v ? ' ' . implode(' ', $v['options']) : ''));
                self::cdata($w, 'g:description', strip_tags((string) preg_replace('/<(br|\/p|\/li)[^>]*>/i', ' ', $p['description'] ?: ($p['short'] ?: $p['name']))));
                self::el($w, 'g:link', $p['url']);
                foreach ($p['images'] as $i => $u) {
                    self::el($w, $i === 0 ? 'g:image_link' : 'g:additional_image_link', $u);
                }
                self::el($w, 'g:availability', $o['stock'] > 0 ? 'in_stock' : 'out_of_stock');
                self::el($w, 'g:quantity', $o['stock']);
                $sale = $o['compare'] > $o['price'];
                self::el($w, 'g:price', self::num($sale ? $o['compare'] : $o['price']) . ' TRY');
                if ($sale) {
                    self::el($w, 'g:sale_price', self::num($o['price']) . ' TRY');
                }
                self::el($w, 'g:brand', $p['brand']);
                self::el($w, 'g:gtin', $o['barcode']);
                self::el($w, 'g:condition', 'new');
                self::el($w, 'g:product_type', $p['category']);
                foreach ($v['options'] ?? [] as $k => $val) {
                    if ($k === 'Renk') {
                        self::el($w, 'g:color', $val);
                    } elseif (in_array($k, ['Beden', 'Boyut', 'Numara'], true)) {
                        self::el($w, 'g:size', $val);
                    }
                }
                $w->endElement();
            }
            $w->flush();
        }
        $w->endElement();
        $w->endElement();
        $w->endDocument();
        $w->flush();
    }

    /** @return \Generator<int, list<string|int|float>> her varyant ayrı satır */
    private function rows(\Generator $items): \Generator
    {
        foreach ($items as $p) {
            foreach ($p['variants'] ?: [null] as $v) {
                $o = $v ?? $p;
                $opt = $v['options'] ?? [];
                $other = array_diff_key($opt, array_flip(['Renk', 'Beden', 'Boyut']));
                yield [(string) $o['barcode'], (string) $o['sku'], $v ? (string) $p['sku'] : '', (string) $p['name'], $p['brand'], $p['category'], $o['price'], $o['compare'] > $o['price'] ? $o['compare'] : '', $p['vat'],
                    $o['stock'], $opt['Renk'] ?? '', $opt['Beden'] ?? '', $opt['Boyut'] ?? '', implode(' / ', $other), $p['desi'] > 0 ? $p['desi'] : '', $p['images'][0] ?? '', $p['images'][1] ?? '',
                    $p['images'][2] ?? '', $p['images'][3] ?? '', $p['images'][4] ?? '', (string) $p['short'], (string) $p['description']];
            }
        }
    }

    private function xlsx(\Generator $items, string $path): void
    {
        $x = new XlsxWriter($path);
        $x->sheet('Ürünler', self::COLUMNS);
        foreach ($this->rows($items) as $row) {
            $x->row($row);
        }
        $x->save();
    }

    private function csv(\Generator $items, string $path): void
    {
        $fh = fopen($path, 'wb');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, self::COLUMNS, ';', '"', '');
        foreach ($this->rows($items) as $row) {
            fputcsv($fh, array_map(fn($c) => is_float($c) ? number_format($c, 2, ',', '') : (string) preg_replace('/^([=+\-@])/', "'$1", (string) $c), $row), ';', '"', '');
        }
        fclose($fh);
    }

    /** Boş şablon: ilk sayfa doldurulur, ikinci sayfa örnektir (aktarımda yalnızca ilk sayfa okunur). */
    public function template(string $path): void
    {
        $x = new XlsxWriter($path);
        $x->sheet('Ürünler', self::COLUMNS);
        $x->sheet('Örnek', self::COLUMNS);
        foreach ([['Siyah', 'M', '8690000000011', 'TS-1-S-M', 12], ['Siyah', 'L', '8690000000028', 'TS-1-S-L', 8]] as [$c, $b, $bar, $sku, $st]) {
            $x->row([$bar, $sku, 'TS-1', 'Pamuklu Basic Tişört', 'Örnek Marka', 'Kadın > Giyim > Tişört', 249.90, 349.90, 10, $st, $c, $b, '', '', 1, 'https://www.siteniz.com/tisort-1.jpg', 'https://www.siteniz.com/tisort-2.jpg',
                '', '', '', 'Yumuşak pamuklu kumaş', 'Yüzde yüz pamuklu, normal kalıp tişört.']);
        }
        $x->row(['8690000000035', 'TRM-500', '', 'Çelik Termos 500 ml', 'Örnek Marka', 'Termos', 399.90, '', 20, 25, '', '', '', '', 1, 'https://www.siteniz.com/termos.jpg', '', '', '', '', '', 'Sıcağı 12 saat, soğuğu 24 saat korur.']);
        $x->save();
    }
}
