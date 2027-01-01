<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;

/**
 * Satıcının kendi ürünleri için ziyaretçi analizi (Ziyaretçi analizi modülünün kayıtlarından).
 * Yalnızca toplu sayılar: ziyaretçinin kimliği, il / ilçesi, tek tek ziyaretleri ya da başka satıcının ürünleri gösterilmez.
 */
final class VendorAnalytics
{
    public function __construct(private App $app)
    {
    }

    /** Ziyaretçi analizi kurulu mu (tablolar var mı) */
    public function available(): bool
    {
        $db = $this->app->db();
        return $db->tableExists('visitor_events') && $db->tableExists('visitor_sessions');
    }

    /**
     * @return array{from: string, to: string, available: bool, totals: array<string, int|float>, daily: list<array<string, mixed>>,
     *     channels: list<array<string, mixed>>, sources: list<array<string, mixed>>, devices: list<array<string, mixed>>, products: list<array<string, mixed>>}
     */
    public function report(int $vendorId, string $from, string $to): array
    {
        [$f, $t, $a, $b] = Reports::range($from, $to);
        $out = ['from' => $f, 'to' => $t, 'available' => $this->available(), 'totals' => self::emptyTotals(), 'daily' => [], 'channels' => [], 'sources' => [],
            'devices' => [], 'products' => []];
        $days = [];
        for ($d = strtotime($f); $d <= strtotime($t); $d += 86400) {
            $days[date('Y-m-d', $d)] = ['day' => date('Y-m-d', $d), 'views' => 0, 'viewers' => 0, 'cart' => 0];
        }
        if (!$out['available']) {
            $out['daily'] = array_values($days);
            return $out;
        }
        $db = $this->app->db();
        $own = 'e.product_id IN (SELECT id FROM products WHERE vendor_id = ?)';
        $p = [$a, $b, $vendorId];
        $tot = $db->first("SELECT
                SUM(CASE WHEN e.type = 'view_item' THEN 1 ELSE 0 END) AS views,
                COUNT(DISTINCT CASE WHEN e.type = 'view_item' THEN e.session_id END) AS viewers,
                COUNT(DISTINCT CASE WHEN e.type = 'add_to_cart' THEN e.session_id END) AS carters,
                SUM(CASE WHEN e.type = 'add_to_cart' THEN e.qty ELSE 0 END) AS cart_qty,
                SUM(CASE WHEN e.type = 'favorite_add' THEN 1 ELSE 0 END) AS favorites
            FROM visitor_events e WHERE e.created_at >= ? AND e.created_at < ? AND $own", $p) ?? [];
        $live = Reports::LIVE;
        $orders = $db->first("SELECT COUNT(*) AS n, COALESCE(SUM(items_total), 0) AS amount FROM vendor_orders WHERE vendor_id = ? AND status IN $live AND created_at >= ? AND created_at < ?",
            [$vendorId, $a, $b]) ?? [];
        // Ürününe bakıp aynı ziyarette bu satıcıdan sipariş veren ziyaretler
        $converted = (int) $db->value("SELECT COUNT(DISTINCT s.id) FROM visitor_sessions s
            JOIN vendor_orders vo ON vo.order_id = s.order_id AND vo.vendor_id = ? AND vo.status IN $live
            WHERE s.order_id > 0 AND s.id IN (SELECT e.session_id FROM visitor_events e WHERE e.type = 'view_item' AND e.created_at >= ? AND e.created_at < ? AND $own)",
            [$vendorId, $a, $b, $vendorId]);
        $viewers = (int) ($tot['viewers'] ?? 0);
        $carters = (int) ($tot['carters'] ?? 0);
        $out['totals'] = [
            'views' => (int) ($tot['views'] ?? 0), 'viewers' => $viewers, 'carters' => $carters, 'cart_qty' => (int) ($tot['cart_qty'] ?? 0),
            'favorites' => (int) ($tot['favorites'] ?? 0), 'orders' => (int) ($orders['n'] ?? 0), 'order_amount' => round((float) ($orders['amount'] ?? 0), 2),
            'converted' => $converted,
            'cart_rate' => self::rate($carters, $viewers), 'conversion' => self::rate($converted, $viewers),
        ];
        foreach ($db->all("SELECT substr(e.created_at, 1, 10) AS day, SUM(CASE WHEN e.type = 'view_item' THEN 1 ELSE 0 END) AS views,
                COUNT(DISTINCT CASE WHEN e.type = 'view_item' THEN e.session_id END) AS viewers,
                COUNT(DISTINCT CASE WHEN e.type = 'add_to_cart' THEN e.session_id END) AS cart
            FROM visitor_events e WHERE e.created_at >= ? AND e.created_at < ? AND $own GROUP BY substr(e.created_at, 1, 10)", $p) as $r) {
            if (isset($days[$r['day']])) {
                $days[$r['day']] = ['day' => $r['day'], 'views' => (int) $r['views'], 'viewers' => (int) $r['viewers'], 'cart' => (int) $r['cart']];
            }
        }
        $out['daily'] = array_values($days);
        // Trafik kaynağı: ürününe bakan ziyaretlerin nereden geldiği
        $viewed = "s.id IN (SELECT e.session_id FROM visitor_events e WHERE e.type = 'view_item' AND e.created_at >= ? AND e.created_at < ? AND $own)";
        $group = function (string $col, int $limit) use ($db, $viewed, $p, $vendorId, $live): array {
            $rows = $db->all("SELECT s.$col AS label, COUNT(*) AS sessions,
                    SUM(CASE WHEN EXISTS (SELECT 1 FROM vendor_orders vo WHERE vo.order_id = s.order_id AND vo.vendor_id = ? AND vo.status IN $live) THEN 1 ELSE 0 END) AS ordered
                FROM visitor_sessions s WHERE $viewed GROUP BY s.$col ORDER BY sessions DESC LIMIT $limit", array_merge([$vendorId], $p));
            return array_map(fn($r) => ['label' => (string) $r['label'], 'sessions' => (int) $r['sessions'], 'ordered' => (int) $r['ordered'],
                'conversion' => self::rate((int) $r['ordered'], (int) $r['sessions'])], $rows);
        };
        $out['channels'] = array_map(fn($r) => $r + ['name' => \Sp\Modules\Analytics\Classifier::mediumLabel($r['label'])], $group('medium', 12));
        $out['sources'] = $group('source', 15);
        $out['devices'] = $group('device', 5);
        $out['products'] = $this->products($vendorId, $a, $b);
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function products(int $vendorId, string $a, string $b): array
    {
        $db = $this->app->db();
        $rows = $db->all("SELECT p.id AS product_id, p.name, p.slug, p.stock,
                SUM(CASE WHEN e.type = 'view_item' THEN 1 ELSE 0 END) AS views,
                COUNT(DISTINCT CASE WHEN e.type = 'view_item' THEN e.session_id END) AS viewers,
                COUNT(DISTINCT CASE WHEN e.type = 'add_to_cart' THEN e.session_id END) AS carters,
                SUM(CASE WHEN e.type = 'add_to_cart' THEN e.qty ELSE 0 END) AS cart_qty,
                SUM(CASE WHEN e.type = 'favorite_add' THEN 1 ELSE 0 END) AS favorites
            FROM visitor_events e JOIN products p ON p.id = e.product_id AND p.vendor_id = ?
            WHERE e.created_at >= ? AND e.created_at < ? GROUP BY p.id, p.name, p.slug, p.stock", [$vendorId, $a, $b]);
        $sold = [];
        if ($db->tableExists('order_items')) {
            $live = Reports::LIVE;
            foreach ($db->all("SELECT oi.product_id, SUM(oi.qty) AS qty FROM vendor_orders vo JOIN order_items oi ON oi.order_id = vo.order_id
                    JOIN products p ON p.id = oi.product_id AND p.vendor_id = vo.vendor_id
                    WHERE vo.vendor_id = ? AND vo.status IN $live AND vo.created_at >= ? AND vo.created_at < ? GROUP BY oi.product_id", [$vendorId, $a, $b]) as $x) {
                $sold[(int) $x['product_id']] = (int) $x['qty'];
            }
        }
        foreach ($rows as &$r) {
            foreach (['views', 'viewers', 'carters', 'cart_qty', 'favorites', 'stock'] as $k) {
                $r[$k] = (int) $r[$k];
            }
            $r['sold'] = $sold[(int) $r['product_id']] ?? 0;
            $r['cart_rate'] = self::rate($r['carters'], $r['viewers']);
        }
        unset($r);
        usort($rows, fn($x, $y) => [$y['views'], $y['carters']] <=> [$x['views'], $x['carters']]);
        return array_slice($rows, 0, 200);
    }

    /** @return array<string, int|float> */
    private static function emptyTotals(): array
    {
        return ['views' => 0, 'viewers' => 0, 'carters' => 0, 'cart_qty' => 0, 'favorites' => 0, 'orders' => 0, 'order_amount' => 0.0, 'converted' => 0,
            'cart_rate' => 0.0, 'conversion' => 0.0];
    }

    private static function rate(int $part, int $whole): float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : 0.0;
    }
}
