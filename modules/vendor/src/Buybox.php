<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;

/**
 * Tek ürün sayfasında çok satıcı. Aynı barkodlu ürünler bir teklif grubudur: listede ve aramada grubun tek kartı (öne çıkan teklif,
 * "Buybox") görünür, ürün sayfasında bütün satıcıların teklifleri yan yana çıkar.
 *
 * Öne çıkan teklif kuralı (Ayarlar › Pazaryeri):
 *   price     en düşük fiyat kazanır
 *   balanced  fiyata satıcı puanı ve kargoya verme süresi eklenir (varsayılan): etkin fiyat = fiyat × (1 + ceza / 100),
 *             ceza = (10 − satıcı puanı) × puan ağırlığı + (kargoya verme günü − 1) × hız ağırlığı. Puanı olmayan yeni satıcı 7 sayılır.
 * Stokta olmayan teklif kazanamaz (hepsi tükendiyse en uygunu sayfada kalır). Eşitlikte önce eklenen teklif kazanır.
 */
final class Buybox
{
    public const RULES = ['balanced' => 'Fiyat, satıcı puanı ve kargo hızı birlikte (önerilen)', 'price' => 'Yalnızca en düşük fiyat'];
    private const NEW_SELLER_SCORE = 7.0;

    public function __construct(private App $app)
    {
    }

    /** Grubun anahtarı: barkod (boşluksuz, büyük harf). Boş: grupsuz. */
    public static function key(?string $barcode): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', (string) $barcode));
    }

    /**
     * Gruptaki satılabilir teklifler, en uygundan başlayarak (ürün sayfasındaki tablo bu sırayla gösterilir).
     * @return list<array<string, mixed>>
     */
    public function offers(int $productId): array
    {
        $db = $this->app->db();
        $barcode = (string) $db->value('SELECT barcode FROM products WHERE id = ?', [$productId]);
        if (self::key($barcode) === '') {
            return [];
        }
        $rows = $db->all("SELECT p.id, p.name, p.slug, p.price, p.compare_price, p.stock, p.track_stock, p.allow_backorder, p.ship_days, p.vendor_id,
                v.name AS vendor_name, v.slug AS vendor_slug, v.score AS vendor_score, v.ship_days AS vendor_ship_days, v.is_platform AS vendor_platform
            FROM products p JOIN vendors v ON v.id = p.vendor_id
            WHERE p.barcode = ? AND p.active = 1 AND v.status = 'approved' AND ((p.approval_status = 'approved' OR p.approved_at IS NOT NULL) AND p.approval_status <> 'locked')",
            [$barcode]);
        foreach ($rows as &$r) {
            $r['effective'] = $this->effective($r);
            $r['in_stock'] = \Sp\Modules\Catalog\Catalog::inStock($r);
        }
        unset($r);
        usort($rows, fn($a, $b) => [$b['in_stock'] ? 1 : 0, $a['effective'], (int) $a['id']] <=> [$a['in_stock'] ? 1 : 0, $b['effective'], (int) $b['id']]);
        return $rows;
    }

    /** Grubun öne çıkan teklifi (ürün grupsuzsa kendisi). */
    public function winner(int $productId): int
    {
        $offers = $this->offers($productId);
        return $offers ? (int) $offers[0]['id'] : $productId;
    }

    /** Bir ürünün grubunu yeniden hesaplar: kazanana 1, diğerlerine 0. Grupsuz ürün 1 kalır. */
    public function refresh(int $productId): void
    {
        $db = $this->app->db();
        $barcode = (string) $db->value('SELECT barcode FROM products WHERE id = ?', [$productId]);
        if (self::key($barcode) === '') {
            $db->update('products', ['buybox' => 1], ['id' => $productId]);
            return;
        }
        $win = $this->winner($productId);
        $db->query('UPDATE products SET buybox = CASE WHEN id = ? THEN 1 ELSE 0 END WHERE barcode = ?', [$win, $barcode]);
        // vitrinde görünmeyen (pasif, onaysız) üye kazanamaz; grupta satılabilir teklif yoksa kendi kartı kalsın
        if (!$db->value('SELECT id FROM products WHERE barcode = ? AND buybox = 1 AND active = 1', [$barcode])) {
            $db->query('UPDATE products SET buybox = 1 WHERE barcode = ?', [$barcode]);
        }
    }

    /** Bütün gruplar (zamanlanmış görev; fiyat ve stok toplu değişince). @return int yeniden seçilen grup sayısı */
    public function refreshAll(): int
    {
        $db = $this->app->db();
        $db->query("UPDATE products SET buybox = 1 WHERE barcode = '' OR barcode IS NULL");
        $n = 0;
        foreach ($db->all("SELECT MIN(id) AS id FROM products WHERE barcode <> '' AND barcode IS NOT NULL GROUP BY barcode") as $g) {
            $this->refresh((int) $g['id']);
            $n++;
        }
        return $n;
    }

    /** @param array<string, mixed> $r */
    private function effective(array $r): float
    {
        $price = \Sp\Modules\Catalog\Catalog::price($r);
        if (setting('vendor.buybox_rule', 'balanced') === 'price') {
            return round($price, 2);
        }
        $score = $r['vendor_score'] === null || $r['vendor_score'] === '' ? self::NEW_SELLER_SCORE : (float) $r['vendor_score'];
        if (!empty($r['vendor_platform'])) {
            $score = max($score, 9.0);
        }
        $days = (int) ($r['ship_days'] ?? 0) > 0 ? (int) $r['ship_days'] : max(1, (int) ($r['vendor_ship_days'] ?: 2));
        $penalty = (10 - max(0.0, min(10.0, $score))) * (float) setting('vendor.buybox_score_weight', '1') + ($days - 1) * (float) setting('vendor.buybox_speed_weight', '1');
        return round($price * (1 + max(0.0, $penalty) / 100), 2);
    }
}
