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
    /**
     * Mağaza listesi: onaylı, yayında ürünü olan satıcılar. Öne çıkanlar (yöneticinin seçtikleri) önce, sonra puana ve ürün sayısına göre.
     * @return list<array<string, mixed>>
     */
    public function stores(int $limit = 12, bool $featuredOnly = false, string $q = ''): array
    {
        $vars = [];
        $where = "v.status = 'approved' AND v.is_platform = 0";
        if ($featuredOnly) {
            $where .= ' AND v.featured = 1';
        }
        if (($q = trim($q)) !== '') {
            $where .= ' AND LOWER(v.name) LIKE ?';
            $vars[] = '%' . str_replace(['%', '_', '\\'], '', tr_lower($q)) . '%';
        }
        return $this->app->db()->all("SELECT v.id, v.name, v.slug, v.score, v.follower_count, v.featured, m.path AS logo,
            (SELECT COUNT(*) FROM products p WHERE p.vendor_id = v.id AND p.active = 1) AS product_count
            FROM vendors v LEFT JOIN media m ON m.id = v.logo_id WHERE $where
            AND EXISTS (SELECT 1 FROM products p WHERE p.vendor_id = v.id AND p.active = 1)
            ORDER BY v.featured DESC, COALESCE(v.score, 0) DESC, product_count DESC, v.id LIMIT " . max(1, $limit), $vars);
    }

    public function otherSellers(array $p, int $limit = 5): array
    {
        $barcode = trim((string) ($p['barcode'] ?? ''));
        if ($barcode === '') {
            return [];
        }
        return $this->app->db()->all("SELECT p.id, p.name, p.slug, p.price, p.stock, p.track_stock, p.allow_backorder, p.ship_days, v.name AS vendor_name, v.slug AS vendor_slug,
            v.score AS vendor_score, v.ship_days AS vendor_ship_days, v.is_platform AS vendor_platform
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
