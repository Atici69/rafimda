<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;
use Sp\Modules\Catalog\Catalog;
use Sp\Modules\Importer\Reader\CsvSource;
use Sp\Modules\Importer\Reader\XlsxSource;

/**
 * Satıcının Excel ile toplu işlemleri: kategoriye özel ürün şablonu ve yüklemesi (aynı "Model kodu" satırları tek ürünün varyantları olur),
 * fiyat-stok listesini indirip güncelleme. Her yükleme vendor_imports tablosuna satır satır sonuçla kaydedilir.
 */
final class BulkImport
{
    public const MAX_ROWS = 1000;
    public const BASE = ['Model kodu', 'Ürün adı', 'Satıcı stok kodu', 'Barkod', 'Marka', 'Satış fiyatı', 'Üstü çizili fiyat', 'KDV (%)', 'Stok', 'Desi',
        'Kargoya veriliş (gün)', 'Kısa açıklama', 'Açıklama', 'Görsel 1', 'Görsel 2', 'Görsel 3', 'Görsel 4', 'Görsel 5', 'Menşei', 'Üretici', 'İthalatçı'];
    public const PRICE_HEADER = ['Ürün no', 'Varyant no', 'Satıcı stok kodu', 'Barkod', 'Ürün adı', 'Varyant', 'Satış fiyatı', 'Stok'];

    public function __construct(private App $app)
    {
    }

    /** @return array{header: list<string>, attrs: list<array<string, mixed>>, sample: list<string>} */
    public function template(int $categoryId): array
    {
        $attrs = $this->app->container->get('catalog.attributes')->forCategory($categoryId);
        $header = self::BASE;
        foreach ($attrs as $a) {
            $header[] = self::attrHeader($a);
        }
        $sample = ['TSHIRT-01', 'Pamuklu tişört', 'TS01-S-SYH', '8690000000017', 'Markanız', '249,90', '', '20', '10', '1', '2', '', 'Ürün açıklaması', 'https://…/gorsel.jpg'];
        return ['header' => $header, 'attrs' => $attrs, 'sample' => $sample];
    }

    /** @param array<string, mixed> $a */
    private static function attrHeader(array $a): string
    {
        return $a['name'] . ($a['unit'] !== '' ? ' (' . $a['unit'] . ')' : '') . ($a['variant'] ? ' [varyant]' : '') . ($a['required'] ? ' *' : '');
    }

    /** @return iterable<int, array<string, string>> */
    private function read(string $path, string $name): iterable
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $src = $ext === 'xlsx' ? new XlsxSource($path) : ($ext === 'csv' ? new CsvSource($path) : null);
        if (!$src) {
            throw new \RuntimeException('Dosya .xlsx ya da .csv olmalı.');
        }
        return $src->items(0, self::MAX_ROWS + 1);
    }

    private static function num(string $v): float
    {
        return (float) (parse_number(trim($v)) ?? 0);
    }

    /**
     * Ürün yükle. @return array{id: int, total: int, created: int, updated: int, failed: int, errors: list<array{row: int, message: string}>}
     */
    public function importProducts(int $vendorId, int $userId, int $categoryId, string $path, string $name): array
    {
        $attrsSvc = $this->app->container->get('catalog.attributes');
        $catalog = $this->app->container->get('catalog');
        $db = $this->app->db();
        $errors = [];
        $created = $updated = $total = 0;
        if (!isset($catalog->categories()[$categoryId]) || !$attrsSvc->isLeaf($categoryId)) {
            return $this->log($vendorId, $userId, 'products', $name, 0, 0, 0, [['row' => 0, 'message' => 'En alt kategorilerden birini seçin.']]);
        }
        try {
            $rows = iterator_to_array($this->read($path, $name), false);
        } catch (\Throwable $e) {
            return $this->log($vendorId, $userId, 'products', $name, 0, 0, 0, [['row' => 0, 'message' => $e->getMessage()]]);
        }
        if (count($rows) > self::MAX_ROWS) {
            return $this->log($vendorId, $userId, 'products', $name, count($rows), 0, 0, [['row' => 0, 'message' => 'Bir dosyada en fazla ' . self::MAX_ROWS . ' satır olabilir.']]);
        }
        $attrs = $attrsSvc->forCategory($categoryId);
        // satırları ürünlere grupla: Model kodu aynı olanlar tek ürün; model kodu boşsa her satır ayrı ürün
        $groups = [];
        foreach ($rows as $i => $row) {
            $row = array_map(fn($v) => trim((string) $v), $row);
            if (!array_filter($row, 'strlen')) {
                continue;
            }
            $total++;
            $key = ($row['Model kodu'] ?? '') !== '' ? 'm:' . mb_strtolower($row['Model kodu']) : 'r:' . $i;
            $groups[$key][] = ['n' => $i + 2, 'r' => $row];
        }
        $needsApproval = setting('vendor.product_approval', '1') === '1' && !\Sp\Modules\Vendor\Vendors::autoApproves($this->app, $vendorId);
        foreach ($groups as $g) {
            $first = $g[0]['r'];
            $rowNo = $g[0]['n'];
            try {
                $res = $this->saveGroup($vendorId, $categoryId, $g, $attrs, $needsApproval);
                if ($res['error'] !== '') {
                    $errors[] = ['row' => $rowNo, 'message' => ($first['Ürün adı'] ?? '') . ': ' . $res['error']];
                    continue;
                }
                $res['created'] ? $created++ : $updated++;
                foreach ($res['warnings'] as $w) {
                    $errors[] = ['row' => $rowNo, 'message' => ($first['Ürün adı'] ?? '') . ': ' . $w . ' (ürün kaydedildi)'];
                }
            } catch (\Throwable $e) {
                $errors[] = ['row' => $rowNo, 'message' => ($first['Ürün adı'] ?? '') . ': kaydedilemedi.'];
            }
        }
        $catalog->flush();
        $failed = count(array_filter($errors, fn($e) => !str_ends_with($e['message'], '(ürün kaydedildi)')));
        return $this->log($vendorId, $userId, 'products', $name, $total, $created, $updated, $errors, $failed);
    }

    /**
     * @param list<array{n: int, r: array<string, string>}> $g @param list<array<string, mixed>> $attrs
     * @return array{created: bool, error: string, warnings: list<string>}
     */
    private function saveGroup(int $vendorId, int $categoryId, array $g, array $attrs, bool $needsApproval): array
    {
        $db = $this->app->db();
        $catalog = $this->app->container->get('catalog');
        $first = $g[0]['r'];
        $col = fn(array $a) => self::attrHeader($a);
        $get = function (array $row, array $a) use ($col) {
            foreach ([$col($a), $a['name'], $a['name'] . ' *'] as $h) {
                if (isset($row[$h]) && $row[$h] !== '') {
                    return $row[$h];
                }
            }
            return '';
        };
        $nameV = mb_substr($first['Ürün adı'] ?? '', 0, 255);
        $price = self::num($first['Satış fiyatı'] ?? '');
        if ($nameV === '') {
            return ['created' => false, 'error' => 'Ürün adı boş.', 'warnings' => []];
        }
        if ($price <= 0) {
            return ['created' => false, 'error' => 'Satış fiyatı sıfırdan büyük olmalı.', 'warnings' => []];
        }
        // varyant seçenekleri: varyant özelliklerinden satırlar arasında değeri olanlar
        $options = [];
        if (count($g) > 1) {
            foreach ($attrs as $a) {
                if (!$a['variant']) {
                    continue;
                }
                $vals = array_values(array_unique(array_filter(array_map(fn($x) => $get($x['r'], $a), $g), 'strlen')));
                if ($vals) {
                    $options[] = ['name' => $a['name'], 'values' => $vals];
                }
            }
            if (!$options) {
                return ['created' => false, 'error' => 'Aynı model kodlu satırların varyant sütunları (ör. Renk, Beden) dolu olmalı.', 'warnings' => []];
            }
            $options = array_slice($options, 0, 2);
        }
        // özellik değerleri: varyant olmayanlar ilk satırdan; çoklu seçimde virgülle
        $input = [];
        foreach ($attrs as $a) {
            $v = $get($first, $a);
            $input[(int) $a['id']] = $a['type'] === 'multiselect' ? array_map('trim', explode(',', $v)) : $v;
        }
        [$attrVals, $attrErrors] = $this->app->container->get('catalog.attributes')->validate($categoryId, $input, $options);
        if ($attrErrors) {
            return ['created' => false, 'error' => implode(' ', $attrErrors), 'warnings' => []];
        }
        $variants = [];
        $seen = [];
        if ($options) {
            foreach ($g as $x) {
                $map = [];
                foreach ($options as $o) {
                    $a = current(array_filter($attrs, fn($a) => $a['name'] === $o['name']));
                    $map[$o['name']] = $get($x['r'], $a);
                }
                if (in_array('', $map, true)) {
                    return ['created' => false, 'error' => 'Satır ' . $x['n'] . ': varyant değeri boş.', 'warnings' => []];
                }
                $k = json_encode($map, JSON_UNESCAPED_UNICODE);
                if (isset($seen[$k])) {
                    return ['created' => false, 'error' => 'Satır ' . $x['n'] . ': aynı varyant iki kez yazılmış.', 'warnings' => []];
                }
                $seen[$k] = true;
                $vp = self::num($x['r']['Satış fiyatı'] ?? '');
                $variants[] = ['options' => $map, 'barcode' => preg_replace('/\s+/', '', $x['r']['Barkod'] ?? '') ?? '', 'price' => abs($vp - $price) < 0.005 ? 0 : max(0, $vp),
                    'compare_price' => 0, 'stock' => max(0, (int) self::num($x['r']['Stok'] ?? '0')), 'active' => true];
            }
        }
        $sellerSku = mb_substr($first['Satıcı stok kodu'] ?? '', 0, 80);
        $model = mb_substr($first['Model kodu'] ?? '', 0, 120);
        $existing = null;
        if ($model !== '') {
            $existing = $db->first('SELECT * FROM products WHERE vendor_id = ? AND model = ?', [$vendorId, $model]);
        }
        if (!$existing && $sellerSku !== '') {
            $existing = $db->first('SELECT * FROM products WHERE vendor_id = ? AND seller_sku = ?', [$vendorId, $sellerSku]);
        }
        if ($existing && $existing['approval_status'] === 'locked') {
            return ['created' => false, 'error' => 'Ürün Rafımda tarafından kilitlendi; toplu yüklemeyle değiştirilemez.', 'warnings' => []];
        }
        $compare = self::num($first['Üstü çizili fiyat'] ?? '');
        $vat = (int) self::num($first['KDV (%)'] ?? '20');
        $data = [
            'name' => $nameV, 'barcode' => $options ? '' : (preg_replace('/\s+/', '', $first['Barkod'] ?? '') ?? ''), 'category_id' => $categoryId, 'category_ids' => [$categoryId],
            'brand_id' => $this->brandId($first['Marka'] ?? '', $vendorId), 'model' => $model, 'short_description' => mb_substr($first['Kısa açıklama'] ?? '', 0, 500),
            'description' => nl2br(e($first['Açıklama'] ?? '')), 'price' => $price, 'compare_price' => $compare > $price ? $compare : 0,
            'vat_rate' => in_array($vat, [0, 1, 10, 20], true) ? $vat : 20, 'stock' => max(0, (int) self::num($first['Stok'] ?? '0')), 'track_stock' => 1,
            'desi' => max(0, self::num($first['Desi'] ?? '0')), 'options' => $options, 'variants' => $variants,
        ];
        if ($data['barcode'] !== '' && !preg_match('/^[0-9A-Za-z\-]{6,40}$/', $data['barcode'])) {
            return ['created' => false, 'error' => 'Barkod 6-40 karakter, harf ve rakam olmalı.', 'warnings' => []];
        }
        if ($why = $this->app->container->get('vendor.compliance')->checkProduct($vendorId, $nameV, ($first['Açıklama'] ?? '') . ' ' . ($first['Kısa açıklama'] ?? ''), (int) $data['brand_id'], $categoryId)) {
            return ['created' => false, 'error' => $why, 'warnings' => []];
        }
        if (!$existing && (bool) $db->value('SELECT docs_expired FROM vendors WHERE id = ?', [$vendorId])) {
            return ['created' => false, 'error' => 'Süresi geçen belgeniz var; yeni ürün açılamaz (mevcut ürünler güncellenir).', 'warnings' => []];
        }
        $extra = ['seller_sku' => $sellerSku, 'ship_days' => max(0, min(30, (int) self::num($first['Kargoya veriliş (gün)'] ?? '0'))),
            'origin' => mb_substr($first['Menşei'] ?? '', 0, 60), 'manufacturer' => mb_substr($first['Üretici'] ?? '', 0, 255), 'importer_info' => mb_substr($first['İthalatçı'] ?? '', 0, 255)];
        $created = !$existing;
        if ($existing) {
            // var olan varyantlar seçeneklerine göre eşleşir (id korunur)
            $old = $catalog->find((int) $existing['id']);
            foreach ($data['variants'] as &$v) {
                foreach ($old['variants'] ?? [] as $ov) {
                    if ($ov['options'] == $v['options']) {
                        $v['id'] = (int) $ov['id'];
                    }
                }
            }
            unset($v);
            $data['active'] = (int) $existing['active'];
            $catalog->save($data, (int) $existing['id']);
            $id = (int) $existing['id'];
            if ($existing['approval_status'] === 'rejected' || ($needsApproval && $existing['approval_status'] === 'approved' && setting('vendor.reapprove_on_edit', '1') === '1'
                && ($existing['name'] !== $data['name'] || (int) $existing['category_id'] !== $categoryId))) {
                $extra['approval_status'] = 'pending';
                $extra['reject_reason'] = '';
            }
        } else {
            $data['active'] = $needsApproval ? 0 : 1;
            $data['sku'] = 'S' . $vendorId . '-' . strtoupper(bin2hex(random_bytes(4)));
            $id = $catalog->save($data);
            $extra += ['vendor_id' => $vendorId, 'approval_status' => $needsApproval ? 'pending' : 'approved', 'approved_at' => $needsApproval ? null : $db->now(), 'reject_reason' => ''];
        }
        $db->update('products', $extra, ['id' => $id]);
        $this->app->container->get('catalog.attributes')->saveValues($id, $categoryId, $attrVals);
        $warnings = [];
        if ($created || !$db->value('SELECT id FROM product_images WHERE product_id = ? LIMIT 1', [$id])) {
            foreach (['Görsel 1', 'Görsel 2', 'Görsel 3', 'Görsel 4', 'Görsel 5'] as $h) {
                $url = $first[$h] ?? '';
                if ($url === '') {
                    continue;
                }
                try {
                    $m = $this->app->container->get('media')->storeFromUrl($url, $nameV);
                    $catalog->attachImage($id, (int) $m['id'], $nameV);
                } catch (\Throwable $e) {
                    $warnings[] = $h . ' indirilemedi';
                }
            }
        }
        return ['created' => $created, 'error' => '', 'warnings' => $warnings];
    }

    private function brandId(string $name, int $vendorId): int
    {
        $name = trim($name);
        if ($name === '') {
            return 0;
        }
        $db = $this->app->db();
        $slug = slugify($name);
        $id = (int) $db->value('SELECT id FROM brands WHERE slug = ?', [$slug]);
        if (!$id) {
            // listede olmayan marka Rafımda onayına düşer; onaylanana kadar vitrinde marka olarak görünmez
            $id = (int) $this->app->container->get('vendor.brands')->request($name, $vendorId);
        }
        return $id;
    }

    /** @return list<list<scalar>> satıcının fiyat-stok listesi */
    public function priceRows(int $vendorId): array
    {
        $db = $this->app->db();
        $out = [];
        foreach ($db->all('SELECT id, seller_sku, barcode, name, price, stock FROM products WHERE vendor_id = ? AND vendor_archived = 0 ORDER BY id', [$vendorId]) as $p) {
            $vars = $db->all('SELECT id, barcode, title, price, stock FROM product_variants WHERE product_id = ? ORDER BY sort, id', [$p['id']]);
            if (!$vars) {
                $out[] = [(int) $p['id'], '', (string) $p['seller_sku'], (string) $p['barcode'], (string) $p['name'], '', (float) $p['price'], (int) $p['stock']];
            }
            foreach ($vars as $v) {
                $out[] = [(int) $p['id'], (int) $v['id'], (string) $p['seller_sku'], (string) $v['barcode'], (string) $p['name'], (string) $v['title'],
                    (float) $v['price'] > 0 ? (float) $v['price'] : (float) $p['price'], (int) $v['stock']];
            }
        }
        return $out;
    }

    /** Fiyat-stok listesini uygula. @return array{id: int, total: int, created: int, updated: int, failed: int, errors: list<array{row: int, message: string}>} */
    public function importPrices(int $vendorId, int $userId, string $path, string $name): array
    {
        $db = $this->app->db();
        $catalog = $this->app->container->get('catalog');
        try {
            $rows = iterator_to_array($this->read($path, $name), false);
        } catch (\Throwable $e) {
            return $this->log($vendorId, $userId, 'prices', $name, 0, 0, 0, [['row' => 0, 'message' => $e->getMessage()]]);
        }
        $errors = [];
        $total = $updated = 0;
        foreach (array_slice($rows, 0, self::MAX_ROWS * 5) as $i => $row) {
            $n = $i + 2;
            $pid = (int) self::num((string) ($row['Ürün no'] ?? ''));
            if (!$pid) {
                continue;
            }
            $total++;
            $p = $db->first('SELECT id, price FROM products WHERE id = ? AND vendor_id = ?', [$pid, $vendorId]);
            if (!$p) {
                $errors[] = ['row' => $n, 'message' => 'Ürün no ' . $pid . ' size ait değil.'];
                continue;
            }
            $price = self::num((string) ($row['Satış fiyatı'] ?? ''));
            $stockRaw = trim((string) ($row['Stok'] ?? ''));
            if ($price <= 0 || $stockRaw === '' || !is_numeric(str_replace(',', '.', $stockRaw))) {
                $errors[] = ['row' => $n, 'message' => 'Fiyat sıfırdan büyük, stok sayı olmalı.'];
                continue;
            }
            $stock = max(0, (int) self::num($stockRaw));
            $vid = (int) self::num((string) ($row['Varyant no'] ?? ''));
            if ($vid) {
                if (!$db->value('SELECT id FROM product_variants WHERE id = ? AND product_id = ?', [$vid, $pid])) {
                    $errors[] = ['row' => $n, 'message' => 'Varyant no ' . $vid . ' bu ürüne ait değil.'];
                    continue;
                }
                $db->update('product_variants', ['price' => abs($price - (float) $p['price']) < 0.005 ? 0 : $price, 'stock' => $stock], ['id' => $vid]);
                $db->query('UPDATE products SET stock = (SELECT COALESCE(SUM(stock), 0) FROM product_variants WHERE product_id = ? AND active = 1), updated_at = ? WHERE id = ?',
                    [$pid, $db->now(), $pid]);
                $this->app->events()->dispatch('product.updated', ['id' => $pid]);
            } else {
                $catalog->save(['price' => $price, 'stock' => $stock], $pid);
            }
            $updated++;
        }
        $catalog->flush();
        return $this->log($vendorId, $userId, 'prices', $name, $total, 0, $updated, $errors);
    }

    /**
     * @param list<array{row: int, message: string}> $errors
     * @return array{id: int, total: int, created: int, updated: int, failed: int, errors: list<array{row: int, message: string}>}
     */
    private function log(int $vendorId, int $userId, string $kind, string $name, int $total, int $created, int $updated, array $errors, ?int $failed = null): array
    {
        $db = $this->app->db();
        $failed ??= count($errors);
        $id = (int) $db->insert('vendor_imports', ['vendor_id' => $vendorId, 'kind' => $kind, 'file_name' => mb_substr($name, 0, 190), 'total' => $total, 'created' => $created,
            'updated' => $updated, 'failed' => $failed, 'errors' => json_encode(array_slice($errors, 0, 500), JSON_UNESCAPED_UNICODE), 'user_id' => $userId, 'created_at' => $db->now()]);
        return ['id' => $id, 'total' => $total, 'created' => $created, 'updated' => $updated, 'failed' => $failed, 'errors' => $errors];
    }
}
