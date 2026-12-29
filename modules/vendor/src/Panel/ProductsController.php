<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Catalog\Catalog;
use Sp\Modules\Media\MediaController;
use Sp\Modules\Media\MediaException;

/**
 * Satıcının kendi ürünleri. Satıcı yalnızca kendi ürününü görür ve değiştirir.
 * Yeni ürün, onay açıksa yönetici onaylayana kadar yayına girmez.
 */
final class ProductsController extends PanelController
{
    private function catalog(): Catalog
    {
        return $this->app->container->get('catalog');
    }

    /** @return array<string, mixed>|null yalnızca bu satıcının ürünü */
    private function own(int $id): ?array
    {
        $p = $this->catalog()->find($id);
        return $p && (int) $p['vendor_id'] === $this->vendorId() ? $p : null;
    }

    public function index(Request $r): Response
    {
        $where = ['p.vendor_id = ?'];
        $vars = [$this->vendorId()];
        $tab = $r->str('durum');
        $where[] = $tab === 'arsiv' ? 'p.vendor_archived = 1' : 'p.vendor_archived = 0';
        if ($tab === 'yayinda') {
            $where[] = 'p.active = 1';
        } elseif (in_array($tab, ['pending', 'rejected', 'draft', 'locked'], true)) {
            $where[] = 'p.approval_status = ?';
            $vars[] = $tab;
        } elseif ($tab === 'stoksuz') {
            $where[] = 'p.track_stock = 1 AND p.stock <= 0';
        }
        if (($q = trim($r->str('q'))) !== '') {
            $where[] = '(p.name LIKE ? OR p.seller_sku LIKE ? OR p.barcode = ?)';
            array_push($vars, "%$q%", "%$q%", $q);
        }
        $w = implode(' AND ', $where);
        $page = $this->paginate("SELECT COUNT(*) FROM products p WHERE $w",
            "SELECT p.*, (SELECT COUNT(*) FROM product_variants pv WHERE pv.product_id = p.id) AS variant_count, (SELECT m.path FROM product_images pi JOIN media m ON m.id = pi.media_id WHERE pi.product_id = p.id ORDER BY pi.sort, pi.id LIMIT 1) AS image
             FROM products p WHERE $w ORDER BY p.id DESC", $vars, $r->int('sayfa', 1), 30);
        $commission = $this->app->container->get('vendor.commission');
        foreach ($page['rows'] as &$row) {
            $row['commission_rate'] = $commission->rateFor($row);
        }
        unset($row);
        return $this->page('vendor::panel/products', 'Ürünler', $page + ['filters' => $r->query, 'tools' => (array) $this->app->events()->filter('vendor.panel.product_tools', [['label' => 'Kategori şablonuyla yükle', 'url' => '/satici-paneli/toplu-islemler']])]);
    }

    public function form(Request $r): Response
    {
        $p = null;
        if ($r->param('id') !== '') {
            $p = $this->own((int) $r->param('id'));
            if (!$p) {
                return $this->redirect('/satici-paneli/urunler', 'Ürün bulunamadı.', 'error');
            }
        }
        $old = (array) $this->app->session()->get('_old', []);
        $attrs = $this->app->container->get('catalog.attributes');
        $catId = (int) ($old['category_id'] ?? ($p['category_id'] ?? 0));
        $values = isset($old['attr']) ? array_map(fn($v) => array_values((array) $v), (array) $old['attr']) : ($p ? $attrs->valuesFor((int) $p['id']) : []);
        $this->app->session()->clearOld();
        return $this->page('vendor::panel/product-form', $p ? $p['name'] : 'Yeni ürün', [
            'p' => $p, 'categories' => $this->catalog()->categoryOptions(),
            'appeals' => $p && $p['approval_status'] === 'locked' ? $this->app->container->get('vendor.locks')->history((int) $p['id']) : [],
            'brand' => $p && $p['brand_id'] ? (string) $this->app->db()->value('SELECT name FROM brands WHERE id = ?', [$p['brand_id']]) : '',
            'old' => $old,
            'leaf' => array_map(fn($c) => !$c['children'], $this->catalog()->categories()),
            'attrFields' => $this->app->view()->render('catalog::attributes/fields', ['attrs' => $attrs->forCategory($catId), 'values' => $values]),
            'fixedOptions' => $p && self::fixedOptions($p),
            'variantAttrs' => array_values(array_filter($attrs->forCategory($catId), fn($a) => $a['variant'])),
            'commissionRate' => $p ? $this->app->container->get('vendor.commission')->rateFor($p) : null,
        ]);
    }

    public function save(Request $r): Response
    {
        $id = $r->param('id') !== '' ? (int) $r->param('id') : 0;
        $before = $id ? $this->own($id) : null;
        if ($id && !$before) {
            return $this->redirect('/satici-paneli/urunler', 'Ürün bulunamadı.', 'error');
        }
        if ($before && $before['approval_status'] === 'locked') {
            return $this->redirect('/satici-paneli/urunler/' . $id, 'Ürün Rafımda tarafından kilitlendi; düzenlenemez. Kilit açma talebi gönderebilirsiniz.', 'error');
        }
        $errors = $this->validate($r, ['name' => 'required|max:255', 'category_id' => 'required|int', 'price' => 'required|numeric', 'stock' => 'required|int'],
            ['name' => 'Ürün adı', 'category_id' => 'Kategori', 'price' => 'Satış fiyatı', 'stock' => 'Stok']);
        $price = self::decimal($r->input('price'));
        $compare = self::decimal($r->input('compare_price'));
        if (!$errors && $price <= 0) {
            $errors['price'] = 'Satış fiyatı sıfırdan büyük olmalı.';
        }
        $catId = (int) $r->input('category_id');
        if (!$errors && !isset($this->catalog()->categories()[$catId])) {
            $errors['category_id'] = 'Kategori seçin.';
        }
        if (!$errors && !$this->app->container->get('catalog.attributes')->isLeaf($catId)) {
            $errors['category_id'] = 'Ürünü en alt kategoriye ekleyin (alt kategorisi olmayan bir kategori seçin).';
        }
        // formda gösterilemeyen seçenekler (2'den çok seçenek, virgüllü değer): yapı korunur, yalnızca varyantın fiyatı, stoğu, barkodu değişir
        $fixed = $before && self::fixedOptions($before);
        [$options, $variants, $varErrors] = $fixed ? [$before['options'], self::mergeRows($before, (array) $r->input('variants', [])), []] : $this->variantInput($r);
        if ($varErrors) {
            $errors['variants'] = implode(' ', $varErrors);
        }
        $attrVals = [];
        if (!$errors) {
            [$attrVals, $attrErrors] = $this->app->container->get('catalog.attributes')->validate($catId, (array) ($r->post['attr'] ?? []), $options);
            if ($attrErrors) {
                $errors['attr'] = implode(' ', $attrErrors);
            }
        }
        $barcode = preg_replace('/\s+/', '', $r->str('barcode')) ?? '';
        if ($barcode !== '' && !preg_match('/^[0-9A-Za-z\-]{6,40}$/', $barcode)) {
            $errors['barcode'] = 'Barkod 6-40 karakter, harf ve rakam olmalı.';
        }
        $sellerSku = mb_substr(trim($r->str('seller_sku')), 0, 80);
        if (!$errors && $sellerSku !== '' && $this->app->db()->value('SELECT id FROM products WHERE vendor_id = ? AND seller_sku = ? AND id != ?', [$this->vendorId(), $sellerSku, $id])) {
            $errors['seller_sku'] = 'Bu stok kodu başka bir ürününüzde kullanılıyor.';
        }
        if (!$errors && !$id && !empty($this->vendor()['docs_expired'])) {
            $errors['docs'] = 'Süresi geçen belgeniz var; yeni ürün açmak için Mağaza bilgileri › Belgeler bölümünden güncel belgeyi yükleyin.';
        }
        if (!$errors) {
            $brandName = trim($r->str('brand'));
            $existingBrand = $brandName !== '' ? (int) $this->app->db()->value('SELECT id FROM brands WHERE slug = ?', [slugify($brandName)]) : 0;
            if ($why = $this->app->container->get('vendor.compliance')->checkProduct($this->vendorId(), $r->str('name'), (string) $r->input('description', '') . ' ' . $r->str('short_description'), $existingBrand, (int) $r->input('category_id'))) {
                $errors['compliance'] = $why;
            }
        }
        if ($errors) {
            $this->app->session()->keepOld($r->post);
            return $this->redirect($id ? "/satici-paneli/urunler/$id" : '/satici-paneli/urunler/yeni', implode(' ', $errors), 'error');
        }
        $vat = (int) $r->input('vat_rate', 20);
        $data = [
            'name' => mb_substr(trim($r->str('name')), 0, 255), 'barcode' => $barcode, 'category_id' => $catId, 'category_ids' => [$catId],
            'brand_id' => $this->brandId(trim($r->str('brand'))), 'model' => mb_substr(trim($r->str('model')), 0, 120),
            'short_description' => mb_substr(trim($r->str('short_description')), 0, 500), 'description' => (string) $r->input('description', ''),
            'price' => $price, 'compare_price' => $compare > $price ? $compare : 0, 'vat_rate' => in_array($vat, [0, 1, 10, 20], true) ? $vat : 20,
            'stock' => max(0, (int) $r->input('stock')), 'track_stock' => 1, 'item_condition' => isset(Catalog::CONDITIONS[$r->str('item_condition')]) ? $r->str('item_condition') : 'new',
            'warranty_months' => max(0, min(120, (int) $r->input('warranty_months', 24))), 'desi' => max(0, self::decimal($r->input('desi'))),
            'weight' => max(0, self::decimal($r->input('weight'))),
            'max_qty' => max(0, min(999, (int) $r->input('max_qty'))),
            'unit_amount' => max(0, min(100000, self::decimal($r->input('unit_amount')))), 'unit_type' => isset(Catalog::UNIT_TYPES[$r->str('unit_type')]) ? $r->str('unit_type') : '',
            'options' => $options, 'variants' => $variants,
        ];
        if ($before) {
            // varyantın üstü çizili fiyatı formda yok: korunur
            $was = array_column($before['variants'], 'compare_price', 'id');
            foreach ($data['variants'] as &$v) {
                $c = (float) ($was[$v['id'] ?? 0] ?? 0);
                $v['compare_price'] = $c > ((float) $v['price'] ?: $price) ? $c : 0;
            }
            unset($v);
        }
        $priced = array_filter(array_map(fn($v) => empty($v['active']) ? 0.0 : (float) $v['price'], $data['variants']));
        if ($priced && count($priced) === count(array_filter($data['variants'], fn($v) => !empty($v['active'])))) {
            $data['price'] = min($priced);       // her varyantın kendi fiyatı varsa listede en düşüğü görünür
        }
        $safety = ['origin' => mb_substr(trim($r->str('origin')), 0, 60), 'manufacturer' => mb_substr(trim($r->str('manufacturer')), 0, 255),
            'importer_info' => mb_substr(trim($r->str('importer_info')), 0, 255), 'safety_info' => mb_substr(trim((string) $r->input('safety_info', '')), 0, 3000)];
        $shipDays = max(0, min(30, (int) $r->input('ship_days', 0)));
        $needsApproval = setting('vendor.product_approval', '1') === '1' && !\Sp\Modules\Vendor\Vendors::autoApproves($this->app, $this->vendorId());
        $db = $this->app->db();
        if ($before) {
            // bir kez onaylanmış ürün satıcının tercihine göre satışta kalır; arşivdeki, tatildeki ve askıdaki ürün açılamaz
            $canSell = $before['approved_at'] && $before['approval_status'] !== 'rejected' && !$before['vendor_paused'] && !$before['vendor_archived'] && !$before['vacation_hidden'];
            $data['active'] = $canSell && $r->input('active') ? 1 : 0;
            $contentChanged = $this->contentChanged($before, $data, $attrVals);
            $this->catalog()->save($data, $id);
            $upd = ['seller_sku' => $sellerSku, 'ship_days' => $shipDays] + $safety;
            $msg = 'Ürün kaydedildi.';
            if (in_array($before['approval_status'], ['rejected', 'draft'], true)) {
                $live = !$needsApproval && $before['approval_status'] === 'draft';
                $upd += ['approval_status' => $live ? 'approved' : 'pending', 'reject_reason' => ''] + ($live ? ['active' => 1, 'approved_at' => $db->now()] : []);
                $msg = $live ? 'Ürün kaydedildi ve yayına alındı.' : ($before['approval_status'] === 'draft' ? 'Ürün tamamlandı ve onaya gönderildi.' : 'Ürün kaydedildi ve yeniden onaya gönderildi.');
            } elseif ($needsApproval && $before['approval_status'] === 'approved' && $contentChanged && setting('vendor.reapprove_on_edit', '1') === '1') {
                $upd += ['approval_status' => 'pending'];
                $msg = 'Ürün bilgileri değiştiği için düzenleme onaya gönderildi' . ($data['active'] ? '; ürün bu sırada satışta kalır.' : '.');
            }
            $db->update('products', $upd, ['id' => $id]);
        } else {
            $data['active'] = $needsApproval ? 0 : 1;
            $data['sku'] = 'S' . $this->vendorId() . '-' . strtoupper(bin2hex(random_bytes(4)));
            $id = $this->catalog()->save($data);
            $db->update('products', ['vendor_id' => $this->vendorId(), 'seller_sku' => $sellerSku, 'ship_days' => $shipDays, 'approval_status' => $needsApproval ? 'pending' : 'approved',
                'approved_at' => $needsApproval ? null : $db->now(), 'reject_reason' => ''] + $safety, ['id' => $id]);
            $msg = $needsApproval ? 'Ürün kaydedildi, onaydan sonra yayına girecek.' : 'Ürün yayına alındı.';
        }
        $this->app->container->get('catalog.attributes')->saveValues($id, $catId, $attrVals);
        $added = $this->storeImages($r, $id, $data['name']);
        if ($added && $before && $before['approval_status'] === 'approved' && $needsApproval && setting('vendor.reapprove_on_edit', '1') === '1'
            && !str_contains($msg, 'onaya')) {
            $db->update('products', ['approval_status' => 'pending'], ['id' => $id]);
            $msg = 'Yeni görsel eklendiği için düzenleme onaya gönderildi; ürün bu sırada satışta kalır.';
        }
        $this->app->session()->clearOld();
        if ($r->str('generate_variants') === '1') {
            $msg = $variants ? count($variants) . ' varyant hazır. Her birinin fiyatını ve stoğunu girip kaydedin.' : 'Varyant oluşturmak için seçenek adını ve değerlerini yazın.';
        }
        return $this->redirect("/satici-paneli/urunler/$id", $msg);
    }

    /** Listeden hızlı stok ve fiyat güncellemesi. */
    public function quick(Request $r): Response
    {
        $p = $this->own((int) $r->param('id'));
        if (!$p) {
            return $this->redirect('/satici-paneli/urunler', 'Ürün bulunamadı.', 'error');
        }
        if ($p['variants']) {
            return $this->redirect('/satici-paneli/urunler/' . $p['id'], 'Bu ürünün varyantları var; fiyat ve stoğu varyant satırlarından değiştirin.', 'error');
        }
        $price = self::decimal($r->input('price'));
        $data = ['stock' => max(0, (int) $r->input('stock'))];
        if ($price > 0) {
            $data['price'] = $price;
        }
        $this->catalog()->save($data, (int) $p['id']);
        return $this->back($r, '/satici-paneli/urunler');
    }

    /** Kategori değişince özellik alanları (HTML parçası). */
    public function attributeFields(Request $r): Response
    {
        $pid = $r->int('urun');
        $own = $pid ? $this->own($pid) : null;
        return Response::html($this->app->view()->render('catalog::attributes/fields', [
            'attrs' => $this->app->container->get('catalog.attributes')->forCategory((int) $r->param('id')),
            'values' => $own ? $this->app->container->get('catalog.attributes')->valuesFor((int) $own['id']) : [],
        ]));
    }

    public function deleteImage(Request $r): Response
    {
        $id = (int) $r->param('id');
        if ($this->own($id)) {
            $this->app->db()->delete('product_images', ['id' => (int) $r->param('image'), 'product_id' => $id]);
            $this->app->events()->dispatch('product.updated', ['id' => $id]);
        }
        return $this->redirect("/satici-paneli/urunler/$id", 'Görsel kaldırıldı.');
    }

    /** @return int eklenen görsel sayısı */
    private function storeImages(Request $r, int $productId, string $alt): int
    {
        $have = (int) $this->app->db()->value('SELECT COUNT(*) FROM product_images WHERE product_id = ?', [$productId]);
        $added = 0;
        foreach (MediaController::normalizeFiles($r->files['images'] ?? []) as $f) {
            if ($have + $added >= 10) {
                $this->app->session()->flash('Bir ürüne en fazla 10 görsel eklenebilir.', 'error');
                break;
            }
            try {
                $m = $this->app->container->get('media')->storeUpload($f, 0, $alt);
                $this->catalog()->attachImage($productId, (int) $m['id'], $alt);
                $added++;
            } catch (MediaException $e) {
                $this->app->session()->flash(($f['name'] ?? '') . ': ' . $e->getMessage(), 'error');
            }
        }
        if ($added) {
            $this->app->events()->dispatch('product.updated', ['id' => $productId]);
        }
        return $added;
    }

    /** Aktarımla gelen bazı seçenekler formdaki iki virgüllü alana sığmaz; form onları yeniden kurmaya kalkarsa varyantlar silinirdi. */
    private static function fixedOptions(array $p): bool
    {
        if (!$p['variants']) {
            return false;
        }
        $names = array_column($p['options'], 'name');
        if (count($names) > 2 || !$names) {
            return true;
        }
        foreach ($p['options'] as $o) {
            if (mb_strlen((string) $o['name']) > 40 || count($o['values']) > 30 || array_filter($o['values'], fn($v) => str_contains((string) $v, ',') || trim((string) $v) !== (string) $v)) {
                return true;
            }
        }
        foreach ($p['variants'] as $v) {
            if (count($v['options']) !== count($names)) {
                return true;
            }
        }
        return false;
    }

    /** @return list<array<string, mixed>> */
    private static function mergeRows(array $p, array $rows): array
    {
        $byId = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $byId[(int) ($row['id'] ?? 0)] = $row;
            }
        }
        return array_map(function ($v) use ($byId) {
            $in = $byId[(int) $v['id']] ?? null;
            $price = $in ? self::decimal($in['price'] ?? 0) : 0;
            return ['id' => (int) $v['id'], 'options' => $v['options'], 'barcode' => $in ? mb_substr((string) preg_replace('/[^0-9A-Za-z\-]/', '', (string) ($in['barcode'] ?? '')), 0, 40) : $v['barcode'],
                'price' => $price > 0 ? $price : (float) $v['price'], 'compare_price' => 0, 'stock' => $in ? max(0, (int) ($in['stock'] ?? 0)) : (int) $v['stock'],
                'active' => $in ? !empty($in['active']) : (bool) $v['active']];
        }, $p['variants']);
    }

    /**
     * Varyant seçenekleri (en çok 2: ör. Renk, Beden) ve varyant satırları. "Varyantları oluştur" bütün birleşimleri üretir, var olanları korur.
     * @return array{0: list<array{name: string, values: list<string>}>, 1: list<array<string, mixed>>, 2: list<string>}
     */
    private function variantInput(Request $r): array
    {
        $errors = [];
        $options = [];
        foreach (array_slice((array) $r->input('options', []), 0, 2) as $o) {
            $name = is_array($o) ? mb_substr(trim((string) ($o['name'] ?? '')), 0, 40) : '';
            $values = is_array($o) ? array_values(array_unique(array_filter(array_map(fn($v) => mb_substr(trim($v), 0, 60), explode(',', (string) ($o['values'] ?? ''))), 'strlen'))) : [];
            if ($name === '' && !$values) {
                continue;
            }
            if ($name === '' || !$values) {
                $errors[] = 'Varyant seçeneğinin adını ve değerlerini birlikte yazın.';
                continue;
            }
            if (count($values) > 30) {
                $errors[] = $name . ': en fazla 30 değer.';
                continue;
            }
            $options[] = ['name' => $name, 'values' => $values];
        }
        $variants = [];
        foreach ((array) $r->input('variants', []) as $v) {
            if (!is_array($v)) {
                continue;
            }
            $barcode = preg_replace('/\s+/', '', (string) ($v['barcode'] ?? '')) ?? '';
            if ($barcode !== '' && !preg_match('/^[0-9A-Za-z\-]{6,40}$/', $barcode)) {
                $errors[] = 'Varyant barkodu 6-40 karakter, harf ve rakam olmalı.';
            }
            $variants[] = ['id' => (int) ($v['id'] ?? 0), 'options' => (array) json_decode((string) ($v['options'] ?? '{}'), true), 'barcode' => $barcode,
                'price' => max(0, self::decimal($v['price'] ?? 0)), 'compare_price' => 0, 'stock' => max(0, (int) ($v['stock'] ?? 0)), 'active' => !empty($v['active'])];
        }
        if ($r->str('generate_variants') === '1' && $options) {
            $existing = [];
            foreach ($variants as $v) {
                $existing[json_encode($v['options'], JSON_UNESCAPED_UNICODE)] = $v;
            }
            $variants = [];
            foreach (Catalog::combinations($options) as $combo) {
                $variants[] = $existing[json_encode($combo, JSON_UNESCAPED_UNICODE)] ?? ['options' => $combo, 'barcode' => '', 'price' => 0, 'compare_price' => 0, 'stock' => 0, 'active' => true];
            }
            if (count($variants) > 100) {
                $errors[] = 'En fazla 100 varyant oluşturulabilir.';
            }
        }
        if (!$options) {
            $variants = [];
        }
        // yalnızca seçeneklerdeki değerlerle eşleşen satırlar kalır (seçenekten çıkarılan değerin varyantı silinir)
        $variants = array_values(array_filter($variants, function ($v) use ($options) {
            foreach ($options as $o) {
                if (!in_array((string) ($v['options'][$o['name']] ?? ''), $o['values'], true)) {
                    return false;
                }
            }
            return count($v['options']) === count($options);
        }));
        return [$options, $variants, array_values(array_unique($errors))];
    }

    /** Onaylı üründe içerik değişti mi (fiyat ve stok onaya gitmez). @param array<string, mixed> $before @param array<string, mixed> $data @param array<int, list<string>> $attrVals */
    private function contentChanged(array $before, array $data, array $attrVals): bool
    {
        foreach (['name', 'short_description', 'description', 'barcode', 'model'] as $k) {
            if (trim((string) ($before[$k] ?? '')) !== trim((string) ($data[$k] ?? ''))) {
                return true;
            }
        }
        if ((int) $before['category_id'] !== (int) $data['category_id'] || (int) $before['brand_id'] !== (int) $data['brand_id']) {
            return true;
        }
        $old = $this->app->container->get('catalog.attributes')->valuesFor((int) $before['id']);
        ksort($old);
        ksort($attrVals);
        return $old != $attrVals;
    }

    /** Arşive al / arşivden çıkar. */
    public function archive(Request $r): Response
    {
        $p = $this->own((int) $r->param('id'));
        if (!$p) {
            return $this->redirect('/satici-paneli/urunler', 'Ürün bulunamadı.', 'error');
        }
        $db = $this->app->db();
        $on = !$p['vendor_archived'];
        $db->update('products', ['vendor_archived' => $on ? 1 : 0] + ($on ? ['active' => 0] : []), ['id' => $p['id']]);
        $this->catalog()->flush();
        $this->app->events()->dispatch('product.updated', ['id' => (int) $p['id']]);
        return $this->redirect('/satici-paneli/urunler' . ($on ? '' : '?durum=arsiv'), $on ? 'Ürün arşive alındı ve satıştan kaldırıldı.' : 'Ürün arşivden çıkarıldı. Satışa açmak için ürün sayfasından "Satışta"yı işaretleyin.');
    }

    /** Kilitli ürün için kilit açma talebi (gerekçe ve isteğe bağlı belge). */
    public function appeal(Request $r): Response
    {
        $p = $this->own((int) $r->param('id'));
        if (!$p) {
            return $this->redirect('/satici-paneli/urunler', 'Ürün bulunamadı.', 'error');
        }
        $err = $this->app->container->get('vendor.locks')->appeal((int) $p['id'], $this->vendorId(), $r->str('message'), $r->files['file'] ?? null);
        return $this->redirect('/satici-paneli/urunler/' . $p['id'], $err ?? 'Talebiniz Rafımda\'ya gönderildi. Sonuç e-postayla bildirilir.', $err ? 'error' : 'success');
    }

    /** Hiç satılmamış ürünü sil; satılmış ürün arşive alınır (sipariş geçmişi bozulmasın). */
    public function delete(Request $r): Response
    {
        $p = $this->own((int) $r->param('id'));
        if (!$p) {
            return $this->redirect('/satici-paneli/urunler', 'Ürün bulunamadı.', 'error');
        }
        if ($this->app->db()->value('SELECT id FROM order_items WHERE product_id = ? LIMIT 1', [$p['id']])) {
            return $this->redirect('/satici-paneli/urunler/' . $p['id'], 'Siparişi olan ürün silinemez; arşive alabilirsiniz.', 'error');
        }
        $this->catalog()->delete((int) $p['id']);
        return $this->redirect('/satici-paneli/urunler', 'Ürün silindi.');
    }

    private function brandId(string $name): int
    {
        if ($name === '') {
            return 0;
        }
        $db = $this->app->db();
        $slug = slugify($name);
        $id = (int) $db->value('SELECT id FROM brands WHERE slug = ?', [$slug]);
        if (!$id) {
            // listede olmayan marka Rafımda onayına düşer; onaylanana kadar vitrinde marka olarak görünmez
            $id = (int) $this->app->container->get('vendor.brands')->request($name, $this->vendorId());
        }
        return $id;
    }
}
