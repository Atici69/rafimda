<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;

/**
 * Yönetim için risk uyarıları (otomatik işlem yapılmaz, yalnızca uyarı): satıcı ürününde ani fiyat düşüşü ve
 * yeni açılan mağazada çok hızlı satış artışı. Sınırlar Ayarlar › Pazaryeri bölümünden değişir.
 */
final class RiskAlerts
{
    public function __construct(private App $app)
    {
    }

    public static function priceDropPercent(): float
    {
        return max(0.0, (float) (parse_number(setting('vendor.alert_price_drop', '50')) ?? 50));
    }

    public static function newSellerSales(): float
    {
        return max(0.0, (float) (parse_number(setting('vendor.alert_new_seller_sales', '50000')) ?? 50000));
    }

    public function raise(int $vendorId, int $productId, string $kind, string $message): void
    {
        $db = $this->app->db();
        if ($db->value("SELECT id FROM vendor_alerts WHERE vendor_id = ? AND product_id = ? AND kind = ? AND status = 'open'", [$vendorId, $productId, $kind])) {
            return;
        }
        $db->insert('vendor_alerts', ['vendor_id' => $vendorId, 'product_id' => $productId, 'kind' => $kind, 'message' => mb_substr($message, 0, 255), 'status' => 'open',
            'closed_by' => 0, 'closed_at' => null, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
    }

    /** product.price_changed */
    public function onPriceChanged(array $p): void
    {
        $pct = self::priceDropPercent();
        if ($pct <= 0 || $p['old'] <= 0 || $p['new'] >= $p['old'] * (1 - $pct / 100)) {
            return;
        }
        $row = $this->app->db()->first('SELECT p.name, p.vendor_id, v.is_platform FROM products p JOIN vendors v ON v.id = p.vendor_id WHERE p.id = ?', [$p['id']]);
        if (!$row || $row['is_platform']) {
            return;
        }
        $drop = (int) round((1 - $p['new'] / $p['old']) * 100);
        $this->raise((int) $row['vendor_id'], (int) $p['id'], 'price_drop', '"' . $row['name'] . '" fiyatı %' . $drop . ' düştü: ' . money($p['old']) . ' → ' . money($p['new']));
    }

    /** Günlük: son 30 günde onaylanan mağazalardan son 7 günde sınırı aşan satış yapanlar. @return int yeni uyarı */
    public function scanGrowth(): int
    {
        $limit = self::newSellerSales();
        if ($limit <= 0) {
            return 0;
        }
        $db = $this->app->db();
        $n = 0;
        foreach ($db->all("SELECT v.id, v.name, COALESCE(SUM(vo.items_total), 0) AS sales FROM vendors v JOIN vendor_orders vo ON vo.vendor_id = v.id
            WHERE v.is_platform = 0 AND v.status = 'approved' AND v.approved_at >= ? AND vo.status NOT IN ('pending', 'cancelled') AND vo.created_at >= ?
            GROUP BY v.id, v.name", [date('Y-m-d H:i:s', time() - 30 * 86400), date('Y-m-d H:i:s', time() - 7 * 86400)]) as $v) {
            if ((float) $v['sales'] >= $limit && !$db->value("SELECT id FROM vendor_alerts WHERE vendor_id = ? AND kind = 'fast_growth' AND status = 'open'", [$v['id']])) {
                $this->raise((int) $v['id'], 0, 'fast_growth', 'Yeni mağaza son 7 günde ' . money((float) $v['sales']) . ' satış yaptı');
                $n++;
            }
        }
        return $n;
    }

    public function close(int $id, int $userId): void
    {
        $db = $this->app->db();
        $db->update('vendor_alerts', ['status' => 'closed', 'closed_by' => $userId, 'closed_at' => $db->now(), 'updated_at' => $db->now()], ['id' => $id]);
    }
}
