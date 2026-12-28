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
        if ($tab === 'yayinda') {
            $where[] = 'p.active = 1';
        } elseif (in_array($tab, ['pending', 'rejected', 'draft'], true)) {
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
        return $this->page('vendor::panel/products', 'Ürünler', $page + ['filters' => $r->query, 'tools' => (array) $this->app->events()->filter('vendor.panel.product_tools', [])]);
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
            'brand' => $p && $p['brand_id'] ? (string) $this->app->db()->value('SELECT name FROM brands WHERE id = ?', [$p['brand_id']]) : '',
            'old' => $old,
            'leaf' => array_map(fn($c) => !$c['children'], $this->catalog()->categories()),
            'attrFields' => $this->app->view()->render('catalog::attributes/fields', ['attrs' => $attrs->forCategory($catId), 'values' => $values]),
        ]);
    }

    public function save(Request $r): Response
    {
        $id = $r->param('id') !== '' ? (int) $r->param('id') : 0;
        $before = $id ? $this->own($id) : null;
        if ($id && !$before) {
            return $this->redirect('/satici-paneli/urunler', 'Ürün bulunamadı.', 'error');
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
        $attrVals = [];
        if (!$errors) {
            [$attrVals, $attrErrors] = $this->app->container->get('catalog.attributes')->validate($catId, (array) ($r->post['attr'] ?? []));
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
        ];
        $shipDays = max(0, min(30, (int) $r->input('ship_days', 0)));
        $needsApproval = setting('vendor.product_approval', '1') === '1';
        $db = $this->app->db();
        if ($before) {
            // yayındaki ürün kaydedilince yayında kalır; satıcı yalnızca onaylı ürünü açıp kapatabilir
            $data['active'] = $before['approval_status'] === 'approved' && !$before['vendor_paused'] && $r->input('active') ? 1 : 0;
            // varyantlı üründe fiyat ve stok varyant satırlarından gelir
            if ($before['variants']) {
                unset($data['price'], $data['compare_price'], $data['stock']);
            }
            $resend = in_array($before['approval_status'], ['rejected', 'draft'], true);
            $this->catalog()->save($data, $id);
            $this->saveVariants($before, (array) ($r->post['variants'] ?? []));
            $db->update('products', ['seller_sku' => $sellerSku, 'ship_days' => $shipDays] + ($resend ? ['approval_status' => $needsApproval ? 'pending' : 'approved', 'reject_reason' => '', 'active' => $needsApproval ? 0 : 1] : []), ['id' => $id]);
            $msg = $resend ? ($needsApproval ? 'Ürün kaydedildi ve onaya gönderildi.' : 'Ürün kaydedildi ve yayına alındı.') : 'Ürün kaydedildi.';
        } else {
            $data['active'] = $needsApproval ? 0 : 1;
            $data['sku'] = 'S' . $this->vendorId() . '-' . strtoupper(bin2hex(random_bytes(4)));
            $id = $this->catalog()->save($data);
            $db->update('products', ['vendor_id' => $this->vendorId(), 'seller_sku' => $sellerSku, 'ship_days' => $shipDays, 'approval_status' => $needsApproval ? 'pending' : 'approved', 'reject_reason' => ''], ['id' => $id]);
            $msg = $needsApproval ? 'Ürün kaydedildi, onaydan sonra yayına girecek.' : 'Ürün yayına alındı.';
        }
        $this->app->container->get('catalog.attributes')->saveValues($id, $catId, $attrVals);
        $this->storeImages($r, $id, $data['name']);
        $this->app->session()->clearOld();
        return $this->redirect("/satici-paneli/urunler/$id", $msg);
    }

    /** Varyant satırlarındaki fiyat ve stok; ürünün listede görünen fiyatı en düşük varyant fiyatı, stoğu toplamdır. */
    private function saveVariants(array $p, array $rows): void
    {
        if (!$p['variants'] || !$rows) {
            return;
        }
        $db = $this->app->db();
        foreach ($p['variants'] as $v) {
            $in = (array) ($rows[$v['id']] ?? []);
            $price = self::decimal($in['price'] ?? '');
            $row = isset($in['stock']) ? ['stock' => max(0, (int) $in['stock'])] : [];
            if ($price > 0) {
                $row['price'] = $price;
                if ((float) $v['compare_price'] <= $price) {
                    $row['compare_price'] = 0;
                }
            }
            if ($row) {
                $db->update('product_variants', $row, ['id' => $v['id'], 'product_id' => $p['id']]);
            }
        }
        $db->query('UPDATE products SET stock = (SELECT COALESCE(SUM(stock), 0) FROM product_variants WHERE product_id = ? AND active = 1) WHERE id = ?', [$p['id'], $p['id']]);
        $min = $db->first('SELECT price, compare_price FROM product_variants WHERE product_id = ? AND active = 1 AND price > 0 ORDER BY price LIMIT 1', [$p['id']]);
        if ($min) {
            $db->update('products', ['price' => $min['price'], 'compare_price' => $min['compare_price']], ['id' => $p['id']]);
        }
        $this->app->events()->dispatch('product.updated', ['id' => (int) $p['id']]);
    }

    /** Listeden hızlı stok ve fiyat güncellemesi. */
    public function quick(Request $r): Response
    {
        $p = $this->own((int) $r->param('id'));
        if (!$p) {
            return $this->redirect('/satici-paneli/urunler', 'Ürün bulunamadı.', 'error');
        }
        if ($p['variants']) {
            return $this->redirect('/satici-paneli/urunler/' . $p['id'], 'Bu ürünün seçenekleri var; fiyat ve stoğu seçenek satırlarından değiştirin.', 'error');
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

    private function storeImages(Request $r, int $productId, string $alt): void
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
            $id = $db->insert('brands', ['name' => mb_substr($name, 0, 120), 'slug' => $slug, 'description' => '', 'active' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
            $this->app->events()->dispatch('brand.saved', ['id' => $id]);
        }
        return $id;
    }
}
