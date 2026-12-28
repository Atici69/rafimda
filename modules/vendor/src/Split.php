<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;

/**
 * Sipariş bölme: müşteri tek sepetle öder (Rafımda tahsil eder), sipariş satıcı başına alt siparişlere ayrılır.
 * Her alt siparişin kendi kargosu, takip numarası, komisyonu ve hakedişi vardır.
 * Ana siparişin durumu alt siparişlerden hesaplanır (hepsi kargoda → kargoda, hepsi teslim → teslim edildi).
 */
final class Split
{
    public const STATUSES = ['pending' => 'Ödeme bekleniyor', 'processing' => 'Hazırlanacak', 'shipped' => 'Kargoda', 'delivered' => 'Teslim edildi',
        'cancelled' => 'İptal edildi', 'refunded' => 'İade edildi'];
    private const FINAL = ['cancelled', 'refunded'];

    /** Ana sipariş durumunu biz değiştirirken geri yayılmayı engeller */
    private bool $syncing = false;

    public function __construct(private App $app)
    {
    }

    private function vendors(): Vendors
    {
        return $this->app->container->get('vendors');
    }

    /* ------------------------------------------------------------ kargo ücreti */

    /**
     * Bir satıcının paketi için müşteriden alınacak kargo ücreti. Rafımda'nın genel kargo ücreti ve ücretsiz kargo sınırı kullanılır;
     * satıcı kendi ücretsiz kargo sınırını girmişse o geçerlidir. Ağır gönderi kuralı paket başına uygulanır.
     * @param array<string, mixed>|null $vendor
     */
    public static function packageShipping(float $subtotal, float $desi, ?array $vendor): float
    {
        $fee = setting_float('store.shipping_fee');
        if ($fee <= 0 || $subtotal <= 0) {
            return 0.0;
        }
        $limit = $vendor && (float) $vendor['free_shipping_limit'] > 0 ? (float) $vendor['free_shipping_limit'] : setting_float('store.free_shipping_limit');
        if ($limit > 0 && $subtotal >= $limit) {
            return 0.0;
        }
        $heavyDesi = setting_float('shipping.heavy_desi');
        $heavyFee = setting_float('shipping.heavy_fee');
        if ($heavyDesi > 0 && $heavyFee > 0 && $desi > $heavyDesi) {
            $fee += $heavyFee;
        }
        return round($fee, 2);
    }

    /**
     * Sepet satırlarını satıcılara göre grupla.
     * @param list<array<string, mixed>> $items sepet satırları (product, qty, line)
     * @return array<int, array{vendor: array<string, mixed>|null, items: list<array<string, mixed>>, subtotal: float, desi: float, shipping: float, free_left: float}>
     */
    public function groupCart(array $items): array
    {
        $groups = [];
        $platform = $this->vendors()->platformId();
        foreach ($items as $i) {
            $vid = (int) ($i['product']['vendor_id'] ?? 0) ?: $platform;
            $groups[$vid] ??= ['vendor' => $this->vendors()->find($vid), 'items' => [], 'subtotal' => 0.0, 'desi' => 0.0, 'shipping' => 0.0, 'free_left' => 0.0];
            $groups[$vid]['items'][] = $i;
            $groups[$vid]['subtotal'] += (float) $i['line'];
            $groups[$vid]['desi'] += (float) ($i['product']['desi'] ?? 0) * (int) $i['qty'];
        }
        foreach ($groups as &$g) {
            $g['subtotal'] = round($g['subtotal'], 2);
            $g['shipping'] = self::packageShipping($g['subtotal'], $g['desi'], $g['vendor']);
            $limit = $g['vendor'] && (float) $g['vendor']['free_shipping_limit'] > 0 ? (float) $g['vendor']['free_shipping_limit'] : setting_float('store.free_shipping_limit');
            $g['free_left'] = $g['shipping'] > 0 && $limit > 0 ? round($limit - $g['subtotal'], 2) : 0.0;
        }
        unset($g);
        return $groups;
    }

    /* ------------------------------------------------------------ bölme */

    /** Siparişi satıcı başına alt siparişlere ayır (bir kez). @return int alt sipariş sayısı */
    public function split(int $orderId): int
    {
        $db = $this->app->db();
        if ((int) $db->value('SELECT COUNT(*) FROM vendor_orders WHERE order_id = ?', [$orderId]) > 0) {
            return 0;
        }
        $o = $this->app->container->get('orders')->find($orderId);
        if (!$o || !$o['items']) {
            return 0;
        }
        $platform = $this->vendors()->platformId();
        $commission = $this->app->container->get('vendor.commission');
        $groups = [];
        foreach ($o['items'] as $it) {
            $p = (int) $it['product_id'] ? $db->first('SELECT id, vendor_id, category_id, commission_rate, desi FROM products WHERE id = ?', [$it['product_id']]) : null;
            $vid = (int) ($p['vendor_id'] ?? 0) ?: $platform;
            $groups[$vid] ??= ['items' => [], 'subtotal' => 0.0, 'desi' => 0.0];
            $rate = $p ? $commission->rateFor($p + ['vendor_id' => $vid]) : 0.0;
            $groups[$vid]['items'][] = ['row' => $it, 'rate' => $rate, 'commission' => Commission::amount((float) $it['line_total'], $rate)];
            $groups[$vid]['subtotal'] += (float) $it['line_total'];
            $groups[$vid]['desi'] += (float) ($p['desi'] ?? 0) * (int) $it['qty'];
        }
        ksort($groups);
        // paket başına kargo; ana siparişte farklıysa (ör. ücretsiz kargo kuponu) ana siparişteki tutar oransal dağıtılır
        $ships = [];
        foreach ($groups as $vid => $g) {
            $ships[$vid] = self::packageShipping(round($g['subtotal'], 2), $g['desi'], $this->vendors()->find($vid));
        }
        $parentShip = round((float) $o['shipping_total'], 2);
        if (abs(array_sum($ships) - $parentShip) > 0.009) {
            $sum = array_sum($ships);
            $left = $parentShip;
            $keys = array_keys($ships);
            foreach ($keys as $n => $vid) {
                $ships[$vid] = $n === count($keys) - 1 ? round($left, 2) : ($sum > 0 ? round($parentShip * $ships[$vid] / $sum, 2) : round($parentShip / count($keys), 2));
                $left -= $ships[$vid];
            }
        }
        $paid = $o['payment_status'] === 'paid';
        $db->transaction(function () use ($db, $o, $groups, $ships, $platform, $paid) {
            $n = 0;
            foreach ($groups as $vid => $g) {
                $n++;
                $isPlatform = $vid === $platform;
                $comm = round(array_sum(array_column($g['items'], 'commission')), 2);
                if (!$isPlatform && Commission::onShipping() && $ships[$vid] > 0) {
                    $comm += Commission::amount($ships[$vid], Commission::defaultRate());
                }
                // Rafımda'nın anlaşmalı kargo bedeli: desi tablosundan (tablo yoksa paket başına sabit bedel)
                $desi = round($g['desi'], 2);
                $cargo = $isPlatform ? 0.0 : CargoRates::cost($desi);
                $items = round($g['subtotal'], 2);
                $voId = $db->insert('vendor_orders', [
                    'order_id' => $o['id'], 'vendor_id' => $vid, 'number' => $o['number'] . '-' . $n, 'status' => $paid ? 'processing' : 'pending',
                    'items_total' => $items, 'shipping_total' => $ships[$vid], 'commission_total' => $comm, 'cargo_cost' => $cargo, 'desi' => $desi,
                    'net_total' => round($items + $ships[$vid] - $comm - $cargo, 2), 'carrier' => '', 'tracking_number' => '', 'cargo_code' => '',
                    'vendor_note' => '', 'created_at' => $db->now(), 'updated_at' => $db->now(),
                ]);
                foreach ($g['items'] as $x) {
                    $db->update('order_items', ['vendor_id' => $vid, 'vendor_order_id' => $voId, 'commission_rate' => $x['rate'], 'commission_amount' => $x['commission']],
                        ['id' => $x['row']['id']]);
                }
            }
        });
        if (count($groups) > 1) {
            $this->app->container->get('orders')->history($orderId, (string) $o['status'], 'Sipariş ' . count($groups) . ' satıcıya bölündü; her satıcı kendi paketini ayrı kargolar.');
        }
        return count($groups);
    }

    /* ------------------------------------------------------------ okuma */

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $vo = $this->app->db()->first('SELECT vo.*, v.name AS vendor_name, v.slug AS vendor_slug, v.is_platform, v.email AS vendor_email FROM vendor_orders vo
            JOIN vendors v ON v.id = vo.vendor_id WHERE vo.id = ?', [$id]);
        if ($vo) {
            $vo['items'] = $this->app->db()->all('SELECT * FROM order_items WHERE vendor_order_id = ? ORDER BY id', [$id]);
            $vo['status_label'] = self::STATUSES[$vo['status']] ?? $vo['status'];
        }
        return $vo;
    }

    /** @return list<array<string, mixed>> */
    public function forOrder(int $orderId): array
    {
        $ids = array_column($this->app->db()->all('SELECT id FROM vendor_orders WHERE order_id = ? ORDER BY id', [$orderId]), 'id');
        return array_values(array_filter(array_map(fn($id) => $this->find((int) $id), $ids)));
    }

    /* ------------------------------------------------------------ durum */

    /** Ödeme alındı: bekleyen alt siparişler hazırlanacak olur, satıcılara e-posta gider. */
    public function onPaid(int $orderId): void
    {
        $db = $this->app->db();
        $this->split($orderId);
        foreach ($this->forOrder($orderId) as $vo) {
            if ($vo['status'] !== 'pending') {
                continue;
            }
            // son kargoya veriliş tarihi: paketteki ürünlerin en uzun kargoya veriliş süresi
            $vendor = $this->vendors()->find((int) $vo['vendor_id']);
            $days = 1;
            foreach ($vo['items'] as $it) {
                $pr = (int) $it['product_id'] ? $db->first('SELECT ship_days FROM products WHERE id = ?', [$it['product_id']]) : null;
                $days = max($days, Delivery::shipDays($pr ?? [], $vendor));
            }
            $db->update('vendor_orders', ['status' => 'processing', 'ship_by' => date('Y-m-d H:i:s', Delivery::shipBy($days, time())), 'updated_at' => $db->now()], ['id' => $vo['id']]);
            if (!$vo['is_platform'] && $vo['vendor_email'] !== '') {
                $this->app->container->get('vendor.mail')->send((string) $vo['vendor_email'], 'Yeni sipariş: ' . $vo['number'], 'new-order', ['vo' => $this->find((int) $vo['id'])]);
            }
        }
    }

    /**
     * Alt sipariş durumunu değiştir (satıcı panelinden ya da yönetimden).
     * @param array<string, mixed> $extra tracking_number, carrier, cargo_cost, note
     */
    public function setStatus(int $voId, string $status, array $extra = [], int $adminId = 0, bool $syncParent = true): ?string
    {
        $vo = $this->find($voId);
        if (!$vo || !isset(self::STATUSES[$status])) {
            return 'Geçersiz durum.';
        }
        if ($vo['status'] === $status) {
            return null;
        }
        $allowed = [
            'pending' => ['processing', 'cancelled'],
            'processing' => ['shipped', 'delivered', 'cancelled'],
            'shipped' => ['delivered', 'cancelled', 'refunded'],
            'delivered' => ['refunded'],
            'cancelled' => [], 'refunded' => [],
        ];
        if (!in_array($status, $allowed[$vo['status']] ?? [], true)) {
            return 'Bu paket "' . self::STATUSES[$vo['status']] . '" durumunda; "' . self::STATUSES[$status] . '" yapılamaz.';
        }
        $db = $this->app->db();
        $upd = ['status' => $status, 'updated_at' => $db->now()];
        if (array_key_exists('cargo_cost', $extra) && !in_array($vo['status'], ['delivered', 'refunded'], true) && !$vo['is_platform']) {
            $upd['cargo_cost'] = max(0.0, round((float) $extra['cargo_cost'], 2));
            $upd['net_total'] = round((float) $vo['items_total'] + (float) $vo['shipping_total'] - (float) $vo['commission_total'] - $upd['cargo_cost'], 2);
        }
        if ($status === 'shipped' || ($status === 'delivered' && !$vo['shipped_at'])) {
            $tracking = mb_substr(trim((string) ($extra['tracking_number'] ?? $vo['tracking_number'])), 0, 80);
            if ($status === 'shipped' && $tracking === '') {
                return 'Kargo takip numarasını girin.';
            }
            $upd['tracking_number'] = $tracking;
            $upd['carrier'] = mb_substr((string) (($extra['carrier'] ?? '') ?: ($vo['carrier'] ?: setting('vendor.cargo_carrier'))), 0, 40);
            $upd['cargo_code'] = $vo['is_platform'] ? '' : mb_substr(self::cargoCode((string) $upd['carrier']), 0, 80);
            $upd['shipped_at'] = $db->now();
        }
        if ($status === 'delivered') {
            $upd['delivered_at'] = $db->now();
            $upd['payout_available_at'] = date('Y-m-d H:i:s', time() + Ledger::holdDays() * 86400);
        }
        if (in_array($status, self::FINAL, true)) {
            $upd['cancelled_at'] = $db->now();
            $upd['cancelled_by'] = in_array($extra['by'] ?? '', ['customer', 'seller', 'admin', 'system'], true) ? $extra['by'] : 'admin';
        }
        $db->update('vendor_orders', $upd, ['id' => $voId]);
        $vo = $this->find($voId);
        $ledger = $this->app->container->get('vendor.ledger');
        if ($status === 'delivered') {
            $ledger->credit($vo);
        }
        if ($status === 'refunded' || ($status === 'cancelled' && $vo['delivered_at'])) {
            $ledger->reverse($vo, $adminId);
        }
        $note = trim((string) ($extra['note'] ?? ''));
        $this->app->events()->dispatch('vendor.order_status', ['id' => $voId, 'order_id' => (int) $vo['order_id'], 'vendor_id' => (int) $vo['vendor_id'], 'to' => $status]);
        if ($syncParent) {
            $this->afterChange($vo, $status, $note, $adminId);
        }
        return null;
    }

    /** Rafımda'nın kargo firması anlaşma kodu (satıcı gönderiyi bu kodla verir). */
    public static function cargoCode(string $carrier): string
    {
        $code = $carrier !== '' ? setting('vendor.cargo_code.' . $carrier) : '';
        return $code !== '' ? $code : setting('vendor.cargo_code');
    }

    /** Alt sipariş değişince ana siparişi güncelle, müşteriye bilgi ver, iptal edilen paketin stoğunu geri ekle. @param array<string, mixed> $vo */
    private function afterChange(array $vo, string $status, string $note, int $adminId): void
    {
        $orders = $this->app->container->get('orders');
        $orderId = (int) $vo['order_id'];
        $o = $orders->find($orderId);
        if (!$o) {
            return;
        }
        $subs = $this->forOrder($orderId);
        $multi = count($subs) > 1;
        $active = array_values(array_filter($subs, fn($s) => !in_array($s['status'], self::FINAL, true)));
        $target = null;
        $extra = [];
        if (!$active) {
            $target = array_filter($subs, fn($s) => $s['status'] === 'refunded') ? 'refunded' : 'cancelled';
        } elseif (!array_filter($active, fn($s) => $s['status'] !== 'delivered')) {
            $target = 'delivered';
        } elseif (!array_filter($active, fn($s) => !in_array($s['status'], ['shipped', 'delivered'], true))) {
            $target = 'shipped';
        }
        if (count($active) === 1 && in_array($target, ['shipped', 'delivered'], true)) {
            $extra = ['carrier' => (string) $active[0]['carrier'], 'tracking_number' => (string) $active[0]['tracking_number']];
        }
        // paket iptali (sipariş tamamen iptal değilse): stok geri eklenir, iade tutarı yönetime not düşülür
        if ($status === 'cancelled' && $target !== 'cancelled' && !$vo['delivered_at']) {
            $this->restockPackage($vo);
            // ödenmiş siparişte paketin (daha önce tek tek iade edilmemiş kalemleri + paket kargosu) tutarı müşteriye iade edilir
            $db = $this->app->db();
            $amount = (float) $vo['shipping_total'];
            foreach ($vo['items'] as $i) {
                if (!$db->value('SELECT id FROM refunds WHERE ref = ?', ['cancel:item:' . $i['id']])) {
                    $amount += \Sp\Modules\Shop\Refunds::itemShare($this->app, (int) $i['id'], (int) $i['qty']);
                }
            }
            $rf = $this->app->container->has('refunds')
                ? $this->app->container->get('refunds')->refund($orderId, $amount, 'Paket iptali ' . $vo['number'], 'cancel', 'package:' . $vo['id'], $adminId) : null;
            $orders->history($orderId, (string) $o['status'], sprintf('%s paketi (%s) iptal edildi%s.%s', $vo['number'], $vo['vendor_name'], $note !== '' ? ': ' . $note : '',
                $rf ? ' ' . money((float) $rf['amount']) . ' iade ' . ($rf['status'] === 'done' ? 'edildi.' : 'başlatıldı.') : ''), true, $adminId);
        }
        $label = $multi ? sprintf('%s paketi (%s)', $vo['number'], $vo['vendor_name']) : 'Paketiniz';
        if ($target !== null && $target !== $o['status'] && !($target === 'shipped' && in_array($o['status'], ['delivered', 'completed'], true))) {
            $this->syncing = true;
            try {
                $msg = match ($target) {
                    'shipped' => $multi ? 'Bütün paketler kargoya verildi.' : 'Kargoya verildi' . ($vo['tracking_number'] !== '' ? ' (takip no: ' . $vo['tracking_number'] . ')' : '') . '.',
                    'delivered' => $multi ? 'Bütün paketler teslim edildi.' : 'Teslim edildi.',
                    default => $note,
                };
                $orders->setStatus($orderId, $target, $msg, true, $adminId, $extra);
            } finally {
                $this->syncing = false;
            }
        } elseif ($status === 'shipped' && $multi) {
            // tek paket kargoya verildi, diğerleri hazırlanıyor: müşteriye ayrı bilgi
            $msg = sprintf('%s kargoya verildi%s.', $label, $vo['tracking_number'] !== '' ? ' (takip no: ' . $vo['tracking_number'] . ')' : '');
            $orders->history($orderId, (string) $o['status'], $msg, true, $adminId);
            $orders->notifyStatus($orders->find($orderId), 'shipped', $msg);
        }
    }

    /** @param array<string, mixed> $vo */
    private function restockPackage(array $vo): void
    {
        $catalog = $this->app->container->get('catalog');
        $db = $this->app->db();
        foreach ($vo['items'] as $i) {
            if ((int) ($i['vendor_restocked'] ?? 0) === 1) {
                continue;
            }
            if ((int) $i['product_id'] && $db->value('SELECT id FROM products WHERE id = ?', [$i['product_id']])) {
                $catalog->adjustStock((int) $i['product_id'], (int) $i['qty'], ((int) $i['variant_id']) ?: null, 'Paket iptali ' . $vo['number']);
                $db->query('UPDATE products SET sold_count = CASE WHEN sold_count >= ? THEN sold_count - ? ELSE 0 END WHERE id = ?', [$i['qty'], $i['qty'], $i['product_id']]);
            }
            $db->update('order_items', ['vendor_restocked' => 1], ['id' => $i['id']]);
        }
    }

    /**
     * Ana sipariş yönetimden değişince alt siparişlere yay (iptal, iade, kargo, teslim).
     * @param array<string, mixed> $p order.status_changed yükü
     */
    public function cascade(array $p): void
    {
        if ($this->syncing) {
            return;
        }
        $to = (string) $p['to'];
        $orderId = (int) $p['id'];
        $o = $this->app->container->get('orders')->find($orderId);
        foreach ($this->forOrder($orderId) as $vo) {
            $s = $vo['status'];
            $target = match ($to) {
                'cancelled' => in_array($s, ['pending', 'processing', 'shipped'], true) ? 'cancelled' : ($s === 'delivered' ? 'refunded' : null),
                'refunded' => in_array($s, self::FINAL, true) ? null : ($s === 'delivered' || $s === 'shipped' ? 'refunded' : 'cancelled'),
                'shipped' => $s === 'processing' ? 'shipped' : null,
                'delivered', 'completed' => in_array($s, ['processing', 'shipped'], true) ? 'delivered' : null,
                'processing' => $s === 'pending' ? 'processing' : null,
                default => null,
            };
            if ($target !== null) {
                $extra = $target === 'shipped' || $target === 'delivered'
                    ? ['tracking_number' => $vo['tracking_number'] ?: (string) ($o['tracking_number'] ?? ''), 'carrier' => $vo['carrier'] ?: (string) ($o['carrier'] ?? '')] : [];
                if ($target === 'shipped' && ($extra['tracking_number'] ?? '') === '') {
                    $extra['tracking_number'] = '-';
                }
                $this->setStatus((int) $vo['id'], $target, $extra, 0, false);
            }
        }
    }
}
