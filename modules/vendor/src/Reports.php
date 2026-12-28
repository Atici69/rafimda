<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;

/**
 * Pazaryeri raporları: satıcı performansı (iptal, gecikme, iade, puan), pazaryeri cirosu ve komisyon geliri
 * (satıcı ve kategori kırılımı) ve satıcının kendi satış raporu (gün, ürün, kategori, marka).
 * Tarih aralığı paketin oluşturulma tarihine göredir; ödemesi alınmamış (pending) paketler sayılmaz.
 */
final class Reports
{
    public const LIVE = "('processing','shipped','delivered')";
    public const RETURNED = "('approved','received','refunded')";

    public function __construct(private App $app)
    {
    }

    /** @return array{0: string, 1: string, 2: string, 3: string} [başlangıç tarihi, bitiş tarihi, SQL başlangıç, SQL bitiş (hariç)] */
    public static function range(string $from, string $to, int $defaultDays = 30): array
    {
        $to = Finance::date($to) ?? date('Y-m-d');
        $from = Finance::date($from) ?? date('Y-m-d', strtotime($to) - ($defaultDays - 1) * 86400);
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        if (strtotime($to) - strtotime($from) > 366 * 86400) {
            $from = date('Y-m-d', strtotime($to) - 366 * 86400);
        }
        return [$from, $to, $from . ' 00:00:00', date('Y-m-d', strtotime($to) + 86400) . ' 00:00:00'];
    }

    /* ------------------------------------------------------------ pazaryeri geliri */

    /** Pazaryeri toplamları, satıcı ve kategori (kök) kırılımı. */
    public function marketplace(string $from, string $to): array
    {
        [$f, $t, $a, $b] = self::range($from, $to);
        $db = $this->app->db();
        $live = self::LIVE;
        $tot = $db->first("SELECT COUNT(*) AS packages, COALESCE(SUM(items_total), 0) AS gmv, COALESCE(SUM(shipping_total), 0) AS shipping,
            COALESCE(SUM(commission_total), 0) AS commission, COALESCE(SUM(cargo_cost), 0) AS cargo, COALESCE(SUM(net_total), 0) AS net
            FROM vendor_orders WHERE status IN $live AND created_at >= ? AND created_at < ?", [$a, $b]) ?? [];
        $cancel = $db->first("SELECT COUNT(*) AS n, COALESCE(SUM(items_total), 0) AS amount FROM vendor_orders WHERE status IN ('cancelled','refunded') AND created_at >= ? AND created_at < ?", [$a, $b]) ?? [];
        $returned = $this->returnedAmount($a, $b);
        $orders = (int) $db->value("SELECT COUNT(DISTINCT order_id) FROM vendor_orders WHERE status IN $live AND created_at >= ? AND created_at < ?", [$a, $b]);
        $sellers = $db->all("SELECT v.id, v.name, v.is_platform, COUNT(*) AS packages, SUM(vo.items_total) AS gmv, SUM(vo.commission_total) AS commission,
            SUM(vo.cargo_cost) AS cargo, SUM(vo.net_total) AS net FROM vendor_orders vo JOIN vendors v ON v.id = vo.vendor_id
            WHERE vo.status IN $live AND vo.created_at >= ? AND vo.created_at < ? GROUP BY v.id, v.name, v.is_platform ORDER BY gmv DESC", [$a, $b]);
        $roots = $this->rootMap();
        $cats = [];
        foreach ($db->all("SELECT p.category_id, SUM(oi.qty) AS qty, SUM(oi.line_total) AS gmv, SUM(oi.commission_amount) AS commission
            FROM order_items oi JOIN vendor_orders vo ON vo.id = oi.vendor_order_id LEFT JOIN products p ON p.id = oi.product_id
            WHERE vo.status IN $live AND oi.cancelled = 0 AND vo.created_at >= ? AND vo.created_at < ? GROUP BY p.category_id", [$a, $b]) as $r) {
            $root = $roots[(int) $r['category_id']] ?? ['id' => 0, 'name' => 'Kategorisiz'];
            $k = $root['id'];
            $cats[$k] ??= ['id' => $k, 'name' => $root['name'], 'qty' => 0, 'gmv' => 0.0, 'commission' => 0.0];
            $cats[$k]['qty'] += (int) $r['qty'];
            $cats[$k]['gmv'] += (float) $r['gmv'];
            $cats[$k]['commission'] += (float) $r['commission'];
        }
        usort($cats, fn($x, $y) => $y['gmv'] <=> $x['gmv']);
        $gmv = (float) ($tot['gmv'] ?? 0);
        return ['from' => $f, 'to' => $t, 'orders' => $orders,
            'totals' => array_map('floatval', $tot) + ['cancelled' => (int) ($cancel['n'] ?? 0), 'cancelled_amount' => (float) ($cancel['amount'] ?? 0), 'returned' => $returned,
                'take_rate' => $gmv > 0 ? round(100 * (float) $tot['commission'] / $gmv, 2) : 0.0, 'aov' => $orders ? round($gmv / $orders, 2) : 0.0],
            'sellers' => $sellers, 'categories' => array_values($cats)];
    }

    private function returnedAmount(string $a, string $b, int $vendorId = 0): float
    {
        $returned = self::RETURNED;
        $sql = "SELECT COALESCE(SUM(oi.unit_price * rr.qty), 0) FROM return_requests rr JOIN order_items oi ON oi.id = rr.order_item_id
            WHERE rr.type = 'return' AND rr.status IN $returned AND rr.created_at >= ? AND rr.created_at < ?";
        return (float) $this->app->db()->value($sql . ($vendorId ? ' AND oi.vendor_id = ?' : ''), $vendorId ? [$a, $b, $vendorId] : [$a, $b]);
    }

    /** @return array<int, array{id: int, name: string}> kategori id => kök kategori */
    private function rootMap(): array
    {
        $all = [];
        foreach ($this->app->db()->all('SELECT id, parent_id, name FROM categories') as $c) {
            $all[(int) $c['id']] = $c;
        }
        $map = [];
        foreach ($all as $id => $c) {
            $cur = $c;
            for ($i = 0; $i < 8 && (int) $cur['parent_id'] && isset($all[(int) $cur['parent_id']]); $i++) {
                $cur = $all[(int) $cur['parent_id']];
            }
            $map[$id] = ['id' => (int) $cur['id'], 'name' => (string) $cur['name']];
        }
        return $map;
    }

    /* ------------------------------------------------------------ satıcı performansı */

    /** Satıcı başına paket, zamanında kargo, geç kargo, satıcı iptali, iade oranı, ortalama kargolama süresi, puan. */
    public function performance(string $from, string $to, int $vendorId = 0): array
    {
        [$f, $t, $a, $b] = self::range($from, $to);
        $db = $this->app->db();
        $now = $db->now();
        $vars = [$a, $b];
        $only = '';
        if ($vendorId) {
            $only = ' AND vo.vendor_id = ?';
            $vars[] = $vendorId;
        }
        $rows = [];
        foreach ($db->all("SELECT vo.vendor_id, vo.status, vo.ship_by, vo.shipped_at, vo.cancelled_by, vo.late_excused, vo.created_at FROM vendor_orders vo
            WHERE vo.status <> 'pending' AND vo.created_at >= ? AND vo.created_at < ?$only", $vars) as $o) {
            $v = (int) $o['vendor_id'];
            $r = &$rows[$v];
            $r ??= ['packages' => 0, 'shipped' => 0, 'on_time' => 0, 'late' => 0, 'due' => 0, 'seller_cancel' => 0, 'ship_hours' => 0.0];
            $r['packages']++;
            if ($o['cancelled_by'] === 'seller') {
                $r['seller_cancel']++;
            }
            if ($o['shipped_at']) {
                $r['shipped']++;
                $r['ship_hours'] += max(0, strtotime((string) $o['shipped_at']) - strtotime((string) $o['created_at'])) / 3600;
            }
            $skip = !$o['ship_by'] || !empty($o['late_excused']) || (in_array($o['status'], ['cancelled', 'refunded'], true) && $o['cancelled_by'] !== 'seller' && !$o['shipped_at']);
            if (!$skip) {
                if ($o['shipped_at']) {
                    $r['due']++;
                    $o['shipped_at'] <= $o['ship_by'] ? $r['on_time']++ : $r['late']++;
                } elseif ($o['ship_by'] < $now) {
                    $r['due']++;
                    $r['late']++;
                }
            }
            unset($r);
        }
        $live = self::LIVE;
        $returned = self::RETURNED;
        $sold = [];
        foreach ($db->all("SELECT oi.vendor_id, SUM(oi.qty) AS qty FROM order_items oi JOIN vendor_orders vo ON vo.id = oi.vendor_order_id
            WHERE vo.status IN $live AND oi.cancelled = 0 AND vo.created_at >= ? AND vo.created_at < ?" . ($vendorId ? ' AND oi.vendor_id = ?' : '') . ' GROUP BY oi.vendor_id', $vars) as $s) {
            $sold[(int) $s['vendor_id']] = (int) $s['qty'];
        }
        $ret = [];
        foreach ($db->all("SELECT oi.vendor_id, SUM(rr.qty) AS qty FROM return_requests rr JOIN order_items oi ON oi.id = rr.order_item_id
            WHERE rr.type = 'return' AND rr.status IN $returned AND rr.created_at >= ? AND rr.created_at < ?" . ($vendorId ? ' AND oi.vendor_id = ?' : '') . ' GROUP BY oi.vendor_id', $vars) as $s) {
            $ret[(int) $s['vendor_id']] = (int) $s['qty'];
        }
        $complaints = [];
        if ($db->tableExists('complaints')) {
            foreach ($db->all("SELECT vendor_id, COUNT(*) AS n FROM complaints WHERE status <> 'rejected' AND created_at >= ? AND created_at < ?" . ($vendorId ? ' AND vendor_id = ?' : '') . ' GROUP BY vendor_id', $vars) as $c) {
                $complaints[(int) $c['vendor_id']] = (int) $c['n'];
            }
        }
        $ids = array_unique(array_merge(array_keys($rows), array_keys($ret)));
        $vendors = [];
        if ($ids) {
            $marks = implode(',', array_fill(0, count($ids), '?'));
            foreach ($db->all("SELECT id, name, score, status, is_platform FROM vendors WHERE id IN ($marks)", array_values($ids)) as $v) {
                $vendors[(int) $v['id']] = $v;
            }
        }
        $out = [];
        foreach ($ids as $id) {
            $r = $rows[$id] ?? ['packages' => 0, 'shipped' => 0, 'on_time' => 0, 'late' => 0, 'due' => 0, 'seller_cancel' => 0, 'ship_hours' => 0.0];
            $v = $vendors[$id] ?? ['name' => '#' . $id, 'score' => null, 'status' => '', 'is_platform' => 0];
            $qty = $sold[$id] ?? 0;
            $out[] = ['id' => $id, 'name' => $v['name'], 'status' => $v['status'], 'is_platform' => (int) $v['is_platform'], 'score' => $v['score'] !== null ? (float) $v['score'] : null,
                'packages' => $r['packages'], 'late' => $r['late'],
                'on_time_rate' => $r['due'] ? round(100 * $r['on_time'] / $r['due'], 1) : null,
                'seller_cancel' => $r['seller_cancel'], 'cancel_rate' => $r['packages'] ? round(100 * $r['seller_cancel'] / $r['packages'], 1) : 0.0,
                'sold_qty' => $qty, 'returned_qty' => $ret[$id] ?? 0, 'return_rate' => $qty ? round(100 * ($ret[$id] ?? 0) / $qty, 1) : 0.0,
                'avg_ship_hours' => $r['shipped'] ? round($r['ship_hours'] / $r['shipped'], 1) : null,
                'complaints' => $complaints[$id] ?? 0,
                'risk' => ($r['due'] >= 5 && $r['late'] / $r['due'] > 0.1) || ($r['packages'] >= 5 && $r['seller_cancel'] / $r['packages'] > 0.05) || ($qty >= 10 && ($ret[$id] ?? 0) / $qty > 0.15)];
        }
        usort($out, fn($x, $y) => [$y['risk'], $y['packages']] <=> [$x['risk'], $x['packages']]);
        return ['from' => $f, 'to' => $t, 'rows' => $out];
    }

    /* ------------------------------------------------------------ satıcının kendi satış raporu */

    public function seller(int $vendorId, string $from, string $to): array
    {
        [$f, $t, $a, $b] = self::range($from, $to);
        $db = $this->app->db();
        $live = self::LIVE;
        $tot = $db->first("SELECT COUNT(*) AS packages, COALESCE(SUM(items_total), 0) AS gmv, COALESCE(SUM(commission_total), 0) AS commission,
            COALESCE(SUM(cargo_cost), 0) AS cargo, COALESCE(SUM(net_total), 0) AS net FROM vendor_orders WHERE vendor_id = ? AND status IN $live AND created_at >= ? AND created_at < ?", [$vendorId, $a, $b]) ?? [];
        $days = [];
        for ($d = strtotime($f); $d <= strtotime($t); $d += 86400) {
            $days[date('Y-m-d', $d)] = ['day' => date('Y-m-d', $d), 'packages' => 0, 'gmv' => 0.0, 'net' => 0.0];
        }
        foreach ($db->all("SELECT created_at, items_total, net_total FROM vendor_orders WHERE vendor_id = ? AND status IN $live AND created_at >= ? AND created_at < ?", [$vendorId, $a, $b]) as $o) {
            $k = substr((string) $o['created_at'], 0, 10);
            if (isset($days[$k])) {
                $days[$k]['packages']++;
                $days[$k]['gmv'] += (float) $o['items_total'];
                $days[$k]['net'] += (float) $o['net_total'];
            }
        }
        $items = "FROM order_items oi JOIN vendor_orders vo ON vo.id = oi.vendor_order_id LEFT JOIN products p ON p.id = oi.product_id LEFT JOIN brands b ON b.id = p.brand_id
            WHERE oi.vendor_id = ? AND vo.status IN $live AND oi.cancelled = 0 AND vo.created_at >= ? AND vo.created_at < ?";
        $vars = [$vendorId, $a, $b];
        $products = $db->all("SELECT oi.product_id, MAX(oi.name) AS name, SUM(oi.qty) AS qty, SUM(oi.line_total) AS gmv, MAX(p.stock) AS stock $items
            GROUP BY oi.product_id ORDER BY qty DESC, gmv DESC LIMIT 50", $vars);
        $brands = $db->all("SELECT COALESCE(b.name, '-') AS name, SUM(oi.qty) AS qty, SUM(oi.line_total) AS gmv $items GROUP BY b.name ORDER BY gmv DESC", $vars);
        $roots = $this->rootMap();
        $cats = [];
        foreach ($db->all("SELECT p.category_id, SUM(oi.qty) AS qty, SUM(oi.line_total) AS gmv $items GROUP BY p.category_id", $vars) as $r) {
            $root = $roots[(int) $r['category_id']] ?? ['id' => 0, 'name' => 'Kategorisiz'];
            $cats[$root['id']] ??= ['name' => $root['name'], 'qty' => 0, 'gmv' => 0.0];
            $cats[$root['id']]['qty'] += (int) $r['qty'];
            $cats[$root['id']]['gmv'] += (float) $r['gmv'];
        }
        usort($cats, fn($x, $y) => $y['gmv'] <=> $x['gmv']);
        $perf = $this->performance($f, $t, $vendorId)['rows'][0] ?? null;
        return ['from' => $f, 'to' => $t, 'totals' => array_map('floatval', $tot) + ['returned' => $this->returnedAmount($a, $b, $vendorId)],
            'days' => array_values($days), 'products' => $products, 'brands' => $brands, 'categories' => array_values($cats), 'performance' => $perf];
    }

    /* ------------------------------------------------------------ Excel */

    public function marketplaceSheet(array $m): array
    {
        $rows = [['Toplam', '', (int) $m['totals']['packages'], $m['totals']['gmv'], $m['totals']['commission'], $m['totals']['cargo'], $m['totals']['net']], ['', '', '', '', '', '', '']];
        foreach ($m['sellers'] as $s) {
            $rows[] = ['Satıcı', $s['name'], (int) $s['packages'], (float) $s['gmv'], (float) $s['commission'], (float) $s['cargo'], (float) $s['net']];
        }
        foreach ($m['categories'] as $c) {
            $rows[] = ['Kategori', $c['name'], (int) $c['qty'], (float) $c['gmv'], (float) $c['commission'], '', ''];
        }
        return Sheet::build(['Kırılım', 'Ad', 'Paket / adet', 'Ciro (TL)', 'Komisyon (TL)', 'Kargo kesintisi (TL)', 'Satıcı hakedişi (TL)'], $rows, 'Pazaryeri ' . $m['from'] . ' ' . $m['to']);
    }

    public function performanceSheet(array $p): array
    {
        $rows = [];
        foreach ($p['rows'] as $r) {
            $rows[] = [$r['name'], $r['packages'], $r['on_time_rate'] ?? '', $r['late'], $r['seller_cancel'], $r['cancel_rate'], $r['sold_qty'], $r['returned_qty'], $r['return_rate'],
                $r['avg_ship_hours'] ?? '', $r['complaints'], $r['score'] ?? '', $r['risk'] ? 'Evet' : ''];
        }
        return Sheet::build(['Satıcı', 'Paket', 'Zamanında kargo %', 'Geç kargo', 'Satıcı iptali', 'İptal %', 'Satılan adet', 'İade adet', 'İade %', 'Ort. kargolama (saat)', 'Şikâyet', 'Puan', 'Dikkat'], $rows, 'Performans');
    }

    public function sellerSheet(array $s): array
    {
        $rows = [];
        foreach ($s['days'] as $d) {
            $rows[] = ['Gün', $d['day'], $d['packages'], $d['gmv'], $d['net']];
        }
        foreach ($s['products'] as $p) {
            $rows[] = ['Ürün', $p['name'], (int) $p['qty'], (float) $p['gmv'], ''];
        }
        foreach ($s['categories'] as $c) {
            $rows[] = ['Kategori', $c['name'], (int) $c['qty'], (float) $c['gmv'], ''];
        }
        foreach ($s['brands'] as $b) {
            $rows[] = ['Marka', $b['name'], (int) $b['qty'], (float) $b['gmv'], ''];
        }
        return Sheet::build(['Kırılım', 'Ad / gün', 'Paket / adet', 'Satış (TL)', 'Hakediş (TL)'], $rows, 'Satış raporu');
    }
}
