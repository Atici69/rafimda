<?php
declare(strict_types=1);

namespace Sp\Modules\Profit;

use Sp\Core\App;

/**
 * Kâr hesabı (KDV hariç):
 *   net satış   = sipariş toplamı (indirim ve puan düşülmüş) − satış KDV'si
 *   maliyet     = Σ adet × sipariş anındaki alış fiyatı (KDV hariç girilir; yoksa ürünün güncel maliyeti)
 *   giderler    = ödeme komisyonu (yönteme göre % + sabit) + kargo gideri (firmaya göre) + paketleme + 'profit.order_costs' kancası
 *   net kâr     = net satış − maliyet − giderler
 * Ödenmemiş, iptal ve iade edilmiş siparişler hesaba girmez.
 * Pazaryeri: satıcı ürünlerinin satışı Rafımda'nın cirosu sayılmaz (tahsilatta görünür); Rafımda'nın geliri satıcıdan kesilen komisyondur,
 * satıcı ürününün maliyeti ve kargosu satıcınındır. Ödeme kuruluşu kesintisi bütün tahsilat üzerinden Rafımda'ya düşer.
 */
final class Profit
{
    public function __construct(private App $app)
    {
    }

    /** Varsayılan oranlar (panel boşsa): [yüzde, işlem başı TL] */
    public const PAY_DEFAULTS = ['iyzico' => [2.99, 0.25], 'paytr' => [2.49, 0.0]];

    /**
     * Yöntem/firma bazında gider ayarları. Tutarlar Türkçe yazılabilir ("2,99", "1.250,50").
     * Her ödeme yöntemi (iyzico, PayTR, banka sanal POS'ları) için profit.pay.KOD.percent / .fixed okunur.
     * @return array<string, float>
     */
    public static function rates(?App $app = null): array
    {
        $codes = array_keys(self::PAY_DEFAULTS);
        $app ??= App::get();
        if ($app->container->has('payments')) {
            $codes = array_values(array_unique(array_merge($codes, array_keys($app->container->get('payments')->all()))));
        }
        $out = [];
        foreach ($codes as $code) {
            [$pct, $fix] = self::PAY_DEFAULTS[$code] ?? [0.0, 0.0];
            $out['pay_percent_' . $code] = setting_float("profit.pay.$code.percent", $pct);
            $out['pay_fixed_' . $code] = setting_float("profit.pay.$code.fixed", $fix);
        }
        $out['shipping_cost'] = setting_float('profit.shipping_cost');
        $out['packaging_cost'] = setting_float('profit.packaging_cost');
        return $out;
    }

    /**
     * @return list<array<string, mixed>> sipariş satırları
     */
    public function orders(string $from, string $to): array
    {
        $db = $this->app->db();
        $orders = $db->all("SELECT * FROM orders WHERE payment_status = 'paid' AND status NOT IN ('cancelled', 'refunded') AND paid_at >= ? AND paid_at <= ? ORDER BY paid_at",
            [$from . ' 00:00:00', $to . ' 23:59:59']);
        if (!$orders) {
            return [];
        }
        $ids = implode(',', array_map(fn($o) => (int) $o['id'], $orders));
        $items = [];
        foreach ($db->all("SELECT oi.*, p.cost AS current_cost, p.brand_id, p.category_id FROM order_items oi LEFT JOIN products p ON p.id = oi.product_id WHERE oi.order_id IN ($ids)") as $i) {
            $items[(int) $i['order_id']][] = $i;
        }
        $rates = self::rates($this->app);
        // pazaryeri: satıcı paketleri (Rafımda'nın kendi mağazası hariç). Satıcının satışı Rafımda'nın cirosu değildir; Rafımda'ya komisyonu kalır.
        $packages = [];
        if ($db->tableExists('vendor_orders') && $db->tableExists('vendors')) {
            foreach ($db->all("SELECT vo.order_id, vo.vendor_id, vo.items_total, vo.shipping_total, vo.commission_total FROM vendor_orders vo JOIN vendors v ON v.id = vo.vendor_id
                WHERE v.is_platform = 0 AND vo.order_id IN ($ids) AND vo.status NOT IN ('cancelled', 'refunded')") as $vo) {
                $packages[(int) $vo['order_id']][(int) $vo['vendor_id']] = $vo;
            }
        }
        $out = [];
        foreach ($orders as $o) {
            $out[] = $this->order($o, $items[(int) $o['id']] ?? [], $rates, $packages[(int) $o['id']] ?? []);
        }
        return $out;
    }

    /** @return array<string, mixed> */
    public function order(array $o, array $items, array $rates, array $packages = []): array
    {
        $gross = 0.0;
        foreach ($items as $i) {
            $gross += (float) $i['line_total'];
        }
        $discount = (float) $o['discount_total'] + (int) ($o['points_used'] ?? 0);
        $ratio = $gross > 0 ? max(0.0, ($gross - $discount) / $gross) : 1.0;
        $lines = [];
        $net = 0.0;
        $vat = 0.0;
        $cost = 0.0;
        $missingCost = 0;
        $sellerSales = 0.0;   // satıcıların satışı (KDV dahil, kargo dahil)
        $sellerNet = 0.0;
        $commissionIncome = 0.0;   // satıcılardan kesilen Rafımda komisyonu
        $sellerShip = 0.0;
        foreach ($packages as $pk) {
            $sellerSales += (float) $pk['items_total'] + (float) $pk['shipping_total'];
            $commissionIncome += (float) $pk['commission_total'];
            $sellerShip += (float) $pk['shipping_total'];
        }
        foreach ($items as $i) {
            $total = (float) $i['line_total'] * $ratio;
            $lineNet = $total / (1 + max(0, (int) $i['vat_rate']) / 100);
            if (isset($packages[(int) ($i['vendor_id'] ?? 0)])) {   // satıcı ürünü: maliyeti satıcının, Rafımda'ya komisyonu kalır
                $comm = (float) ($i['commission_amount'] ?? 0);
                $sellerNet += $lineNet;
                $lines[] = ['product_id' => (int) $i['product_id'], 'name' => (string) $i['name'], 'brand_id' => (int) ($i['brand_id'] ?? 0), 'category_id' => (int) ($i['category_id'] ?? 0),
                    'qty' => (int) $i['qty'], 'net' => $lineNet, 'cost' => 0.0, 'has_cost' => true, 'seller' => true, 'commission' => $comm];
                continue;
            }
            $unitCost = (float) ($i['unit_cost'] ?? 0) > 0 ? (float) $i['unit_cost'] : (float) ($i['current_cost'] ?? 0);
            if ($unitCost <= 0) {
                $missingCost++;
            }
            $lineCost = $unitCost * (int) $i['qty'];
            $net += $lineNet;
            $vat += $total - $lineNet;
            $cost += $lineCost;
            $lines[] = ['product_id' => (int) $i['product_id'], 'name' => (string) $i['name'], 'brand_id' => (int) ($i['brand_id'] ?? 0), 'category_id' => (int) ($i['category_id'] ?? 0),
                'qty' => (int) $i['qty'], 'net' => $lineNet, 'cost' => $lineCost, 'has_cost' => $unitCost > 0, 'seller' => false, 'commission' => 0.0];
        }
        $ownShip = max(0.0, (float) $o['shipping_total'] - $sellerShip);
        $shipNet = $ownShip / 1.2;
        $net += $shipNet + (float) ($o['fee_total'] ?? 0) / 1.2 + $commissionIncome;
        $vat += $ownShip - $shipNet;
        $method = (string) $o['payment_method'];
        $commission = (float) $o['grand_total'] * ($rates['pay_percent_' . $method] ?? 0) / 100 + ($rates['pay_fixed_' . $method] ?? 0);
        $carrier = (string) $o['carrier'];
        $ownItems = array_filter($lines, fn($l) => !$l['seller']);
        // satıcı paketinin kargosu satıcının bakiyesinden düşülür; Rafımda'nın kargo gideri yalnızca kendi ürünü varsa
        $shipCost = !$ownItems ? 0.0 : ($carrier !== '' ? setting_float('profit.shipping_cost.' . $carrier, $rates['shipping_cost']) : $rates['shipping_cost']);
        $extra = (array) $this->app->events()->filter('profit.order_costs', [], ['order' => $o]);   // ör. pazaryeri komisyonu: ['label' => tutar]
        $other = array_sum(array_map('floatval', $extra)) + ($ownItems ? $rates['packaging_cost'] : 0.0);
        $profit = $net - $cost - $commission - $shipCost - $other;
        // ürün satırlarına giderleri ciroya oranla dağıt (ürün/marka/kategori raporu için)
        $itemsNet = array_sum(array_column($lines, 'net'));
        foreach ($lines as &$l) {
            $share = $itemsNet > 0 ? $l['net'] / $itemsNet : 0;
            $base = $l['seller'] ? $l['commission'] : $l['net'] - $l['cost'];
            $l['profit'] = $base - ($commission + $shipCost + $other - $shipNet) * $share;
        }
        unset($l);
        return [
            'id' => (int) $o['id'], 'number' => (string) $o['number'], 'date' => substr((string) $o['paid_at'], 0, 10), 'customer' => (string) $o['customer_name'],
            'gross' => round((float) $o['grand_total'], 2), 'seller_sales' => round($sellerSales, 2), 'seller_net' => round($sellerNet, 2), 'commission_income' => round($commissionIncome, 2),
            'net' => round($net, 2), 'vat' => round($vat, 2), 'cost' => round($cost, 2),
            'commission' => round($commission, 2), 'shipping_cost' => round($shipCost, 2), 'other' => round($other, 2), 'profit' => round($profit, 2),
            'margin' => $net > 0 ? round($profit / $net * 100, 1) : 0.0, 'missing_cost' => $missingCost, 'lines' => $lines, 'method' => $method,
        ];
    }

    /** @return array<string, mixed> özet, günlere/aylara ve ürün/marka/kategoriye göre */
    public function report(string $from, string $to, string $group = 'day'): array
    {
        $rows = $this->orders($from, $to);
        $sum = fn(array $list, string $k) => round(array_sum(array_column($list, $k)), 2);
        $totals = ['orders' => count($rows)];
        foreach (['gross', 'seller_sales', 'seller_net', 'commission_income', 'net', 'vat', 'cost', 'commission', 'shipping_cost', 'other', 'profit'] as $k) {
            $totals[$k] = $sum($rows, $k);
        }
        $totals['margin'] = $totals['net'] > 0 ? round($totals['profit'] / $totals['net'] * 100, 1) : 0.0;
        $totals['missing_cost'] = array_sum(array_column($rows, 'missing_cost'));
        $periods = [];
        foreach ($rows as $r) {
            $k = $group === 'month' ? substr($r['date'], 0, 7) : $r['date'];
            $periods[$k] ??= ['period' => $k, 'orders' => 0, 'gross' => 0.0, 'net' => 0.0, 'cost' => 0.0, 'profit' => 0.0, 'commission_income' => 0.0];
            $periods[$k]['orders']++;
            foreach (['gross', 'net', 'cost', 'profit', 'commission_income'] as $f) {
                $periods[$k][$f] = round($periods[$k][$f] + $r[$f], 2);
            }
        }
        ksort($periods);
        $db = $this->app->db();
        $brandNames = array_column($db->all('SELECT id, name FROM brands'), 'name', 'id');
        $catNames = array_column($db->all('SELECT id, name FROM categories'), 'name', 'id');
        $by = ['product' => [], 'brand' => [], 'category' => []];
        foreach ($rows as $r) {
            foreach ($r['lines'] as $l) {
                foreach (['product' => [$l['product_id'], $l['name']], 'brand' => [$l['brand_id'], $brandNames[$l['brand_id']] ?? 'Markasız'],
                    'category' => [$l['category_id'], $catNames[$l['category_id']] ?? 'Kategorisiz']] as $dim => [$key, $label]) {
                    $by[$dim][$key] ??= ['label' => $label, 'qty' => 0, 'net' => 0.0, 'cost' => 0.0, 'profit' => 0.0, 'no_cost' => false, 'seller' => false];
                    $by[$dim][$key]['seller'] = $by[$dim][$key]['seller'] || $l['seller'];
                    $by[$dim][$key]['qty'] += $l['qty'];
                    $by[$dim][$key]['net'] += $l['net'];
                    $by[$dim][$key]['cost'] += $l['cost'];
                    $by[$dim][$key]['profit'] += $l['profit'];
                    $by[$dim][$key]['no_cost'] = $by[$dim][$key]['no_cost'] || !$l['has_cost'];
                }
            }
        }
        foreach ($by as $dim => $list) {
            uasort($list, fn($a, $b) => $b['profit'] <=> $a['profit']);
            $by[$dim] = array_map(fn($x) => array_merge($x, ['net' => round($x['net'], 2), 'cost' => round($x['cost'], 2), 'profit' => round($x['profit'], 2),
                'margin' => $x['net'] > 0 ? round($x['profit'] / $x['net'] * 100, 1) : 0.0]), $list);
        }
        return ['totals' => $totals, 'periods' => array_values($periods), 'by' => $by, 'orders' => $rows];
    }
}
