<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Vendor\Buybox;
use Sp\Modules\Vendor\Vendors;

/**
 * Var olan ürüne teklif: satıcı barkodu yazar, Rafımda'da bu barkodla satılan ürünü bulur, yalnızca fiyat ve stok girer.
 * Ad, açıklama, kategori, özellikler ve fotoğraflar var olan üründen alınır; ürün aynı sayfada satıcının teklifi olarak çıkar.
 */
final class OfferController extends PanelController
{
    public function find(Request $r): Response
    {
        $barcode = trim($r->str('barkod'));
        $source = $barcode !== '' ? $this->source($barcode) : null;
        $mine = $source ? (int) $this->app->db()->value('SELECT id FROM products WHERE barcode = ? AND vendor_id = ? LIMIT 1', [(string) $source['barcode'], $this->vendorId()]) : 0;
        return $this->page('vendor::panel/offer', 'Var olan ürüne teklif ver', ['barcode' => $barcode, 'source' => $source, 'mine' => $mine,
            'image' => $source ? $this->firstImage((int) $source['id']) : '']);
    }

    public function create(Request $r): Response
    {
        $db = $this->app->db();
        $src = $db->first('SELECT * FROM products WHERE id = ?', [$r->int('source_id')]);
        if (!$src || Buybox::key((string) $src['barcode']) === '' || !$this->visible($src)) {
            return $this->redirect('/satici-paneli/urunler/teklif', 'Ürün bulunamadı.', 'error');
        }
        if ($db->value('SELECT id FROM products WHERE barcode = ? AND vendor_id = ?', [(string) $src['barcode'], $this->vendorId()])) {
            return $this->redirect('/satici-paneli/urunler/teklif?barkod=' . rawurlencode((string) $src['barcode']), 'Bu ürüne zaten teklifiniz var; fiyat ve stoğu ürünlerim sayfasından değiştirin.', 'error');
        }
        $price = (float) str_replace(',', '.', $r->str('price'));
        $stock = max(0, $r->int('stock'));
        if ($price <= 0) {
            return $this->redirect('/satici-paneli/urunler/teklif?barkod=' . rawurlencode((string) $src['barcode']), 'Fiyat girin.', 'error');
        }
        $needs = setting('vendor.product_approval', '1') === '1' && !Vendors::autoApproves($this->app, $this->vendorId());
        $cats = array_map('intval', array_column($db->all('SELECT category_id FROM product_categories WHERE product_id = ?', [(int) $src['id']]), 'category_id')) ?: [(int) $src['category_id']];
        $id = $db->transaction(function () use ($db, $src, $price, $stock, $needs, $cats) {
            $id = $this->app->container->get('catalog')->save([
                'name' => $src['name'], 'sku' => 'S' . $this->vendorId() . '-' . strtoupper(bin2hex(random_bytes(4))), 'barcode' => $src['barcode'], 'description' => $src['description'],
                'short_description' => $src['short_description'], 'specs' => $src['specs'], 'price' => $price, 'compare_price' => 0, 'vat_rate' => $src['vat_rate'], 'stock' => $stock,
                'track_stock' => 1, 'active' => $needs ? 0 : 1, 'item_condition' => 'new', 'brand_id' => (int) $src['brand_id'], 'category_id' => (int) $src['category_id'],
                'category_ids' => $cats, 'model' => $src['model'], 'desi' => $src['desi'], 'weight' => $src['weight'],
            ]);
            $db->update('products', ['vendor_id' => $this->vendorId(), 'approval_status' => $needs ? 'pending' : 'approved', 'approved_at' => $needs ? null : $db->now(), 'reject_reason' => ''], ['id' => $id]);
            foreach ($db->all('SELECT media_id, alt, sort FROM product_images WHERE product_id = ? ORDER BY sort, id', [(int) $src['id']]) as $img) {
                $db->insert('product_images', ['product_id' => $id, 'media_id' => (int) $img['media_id'], 'alt' => (string) $img['alt'], 'sort' => (int) $img['sort']]);
            }
            if ($db->tableExists('product_attribute_values')) {
                foreach ($db->all('SELECT attribute_id, value, value_slug FROM product_attribute_values WHERE product_id = ?', [(int) $src['id']]) as $av) {
                    $db->insert('product_attribute_values', ['product_id' => $id] + $av);
                }
            }
            return $id;
        });
        $this->app->container->get('catalog')->flush();
        $this->app->container->get('vendor.buybox')->refresh($id);
        return $this->redirect('/satici-paneli/urunler/' . $id, $needs ? 'Teklifiniz kaydedildi, onaydan sonra ürün sayfasında görünecek.' : 'Teklifiniz ürün sayfasında yayında.');
    }

    /** @return array<string, mixed>|null bu barkodla vitrinde görünen öne çıkan ürün */
    private function source(string $barcode): ?array
    {
        $db = $this->app->db();
        $id = (int) $db->value("SELECT p.id FROM products p JOIN vendors v ON v.id = p.vendor_id WHERE p.barcode = ? AND p.active = 1 AND v.status = 'approved'
            AND (p.approval_status = 'approved' OR p.approved_at IS NOT NULL) ORDER BY p.buybox DESC, p.id LIMIT 1", [$barcode]);
        return $id ? $db->first('SELECT * FROM products WHERE id = ?', [$id]) : null;
    }

    private function visible(array $p): bool
    {
        return (int) $p['active'] === 1 && ($p['approval_status'] === 'approved' || $p['approved_at'] !== null);
    }

    private function firstImage(int $productId): string
    {
        $path = $this->app->db()->value('SELECT m.path FROM product_images pi JOIN media m ON m.id = pi.media_id WHERE pi.product_id = ? ORDER BY pi.sort, pi.id LIMIT 1', [$productId]);
        return $path ? $this->app->container->get('media')->url((string) $path, 'thumb') : '';
    }
}
