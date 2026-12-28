<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;

/** Vitrin sorguları: aynı ürünü satan diğer satıcılar, mağaza puanı. */
final class StoreQuery
{
    public function __construct(private App $app)
    {
    }

    /**
     * Aynı barkodlu ürünü satan diğer onaylı satıcılar (her satıcının kendi ürün sayfası vardır), ucuzdan pahalıya.
     * @param array<string, mixed> $p @return list<array<string, mixed>>
     */
    public function otherSellers(array $p, int $limit = 5): array
    {
        $barcode = trim((string) ($p['barcode'] ?? ''));
        if ($barcode === '') {
            return [];
        }
        return $this->app->db()->all("SELECT p.id, p.name, p.slug, p.price, p.stock, p.track_stock, p.allow_backorder, v.name AS vendor_name, v.slug AS vendor_slug
            FROM products p JOIN vendors v ON v.id = p.vendor_id
            WHERE p.barcode = ? AND p.id != ? AND p.vendor_id != ? AND p.active = 1 AND v.status = 'approved'
            ORDER BY p.price, p.id LIMIT " . max(1, $limit), [$barcode, (int) $p['id'], (int) ($p['vendor_id'] ?? 0)]);
    }

    /** Satıcının ürün yorumlarından ortalama puan. @return array{avg: float, count: int} */
    /** Mağaza puanı: müşterilerin satıcı değerlendirmeleri (yayındakiler). */
    public function rating(int $vendorId): array
    {
        return $this->app->container->get('vendor.reviews')->summary($vendorId);
    }
}
