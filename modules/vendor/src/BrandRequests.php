<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;
use Sp\Core\Support\Activity;

/** Satıcının yazdığı yeni marka: onay bekler; yönetim onaylar, var olan markayla birleştirir ya da reddeder (ürünlerden marka kalkar). */
final class BrandRequests
{
    public function __construct(private App $app)
    {
    }

    public static function needsApproval(): bool
    {
        return setting('vendor.brand_approval', '1') === '1';
    }

    public function request(string $name, int $vendorId): int
    {
        $db = $this->app->db();
        $approval = self::needsApproval() && $vendorId !== (int) $this->app->container->get('vendors')->platformId();
        $id = (int) $db->insert('brands', ['name' => mb_substr(trim($name), 0, 120), 'slug' => slugify($name), 'description' => '', 'active' => $approval ? 0 : 1,
            'requested_by' => $approval ? $vendorId : 0, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $this->app->events()->dispatch('brand.saved', ['id' => $id]);
        return $id;
    }

    /** @return list<array> bekleyen talepler, ürün sayısı ve talep eden mağazayla */
    public function pending(): array
    {
        return $this->app->db()->all('SELECT b.id, b.name, b.created_at, b.requested_by, v.name AS vendor_name, v.email AS vendor_email,
            (SELECT COUNT(*) FROM products p WHERE p.brand_id = b.id) AS product_count
            FROM brands b JOIN vendors v ON v.id = b.requested_by WHERE b.requested_by > 0 AND b.active = 0 ORDER BY b.id');
    }

    /** @param string $action approve | merge | reject @return string|null hata */
    public function decide(int $brandId, string $action, int $targetId, string $note, int $userId): ?string
    {
        $db = $this->app->db();
        $b = $db->first('SELECT b.*, v.email AS vendor_email FROM brands b JOIN vendors v ON v.id = b.requested_by WHERE b.id = ? AND b.requested_by > 0 AND b.active = 0', [$brandId]);
        if (!$b) {
            return 'Talep bulunamadı ya da sonuçlandı.';
        }
        if ($action === 'approve') {
            $db->update('brands', ['active' => 1, 'requested_by' => 0, 'updated_at' => $db->now()], ['id' => $brandId]);
            $msg = '"' . $b['name'] . '" markası onaylandı.';
        } elseif ($action === 'merge') {
            $target = $db->first('SELECT id, name FROM brands WHERE id = ? AND active = 1', [$targetId]);
            if (!$target || (int) $target['id'] === $brandId) {
                return 'Birleştirilecek onaylı markayı seçin.';
            }
            $db->update('products', ['brand_id' => $target['id']], ['brand_id' => $brandId]);
            $db->delete('brands', ['id' => $brandId]);
            $msg = '"' . $b['name'] . '" talebiniz var olan "' . $target['name'] . '" markasıyla birleştirildi; ürünleriniz bu markada görünür.';
        } elseif ($action === 'reject') {
            if (trim($note) === '') {
                return 'Ret gerekçesini yazın; satıcıya gönderilir.';
            }
            $db->update('products', ['brand_id' => 0], ['brand_id' => $brandId]);
            $db->delete('brands', ['id' => $brandId]);
            $msg = '"' . $b['name'] . '" marka talebiniz kabul edilmedi. Gerekçe: ' . trim($note) . ' Ürünleriniz markasız olarak satışta kalır.';
        } else {
            return 'Geçersiz işlem.';
        }
        $this->app->container->get('catalog')->flush();
        Activity::log('vendor.brand_request', 'brand', $brandId, ['action' => $action, 'by' => $userId]);
        $this->app->container->get('vendor.mail')->send((string) $b['vendor_email'], 'Marka talebiniz sonuçlandı: ' . $b['name'], 'brand-request-result', ['message' => $msg]);
        return null;
    }
}
