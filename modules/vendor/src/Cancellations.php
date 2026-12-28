<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;
use Sp\Modules\Shop\Refunds;

/**
 * Kalem bazında iptal: müşteri (kargoya verilmemiş ürünlerini) ya da satıcı (stok yok, fiyat hatası…) iptal eder.
 * Paketin bütün kalemleri iptal edilirse paket iptal olur; kısmi iptalde paket tutarları yeniden hesaplanır, stok geri eklenir
 * ve ödenmiş siparişte kalemin tutarı müşteriye kendiliğinden iade edilir.
 */
final class Cancellations
{
    public const CUSTOMER_REASONS = ['Vazgeçtim', 'Yanlış ürün seçtim', 'Daha uygun fiyat buldum', 'Teslimat süresi uzun', 'Diğer'];
    public const SELLER_REASONS = ['Stokta kalmadı', 'Fiyat hatası', 'Ürün kusurlu çıktı', 'Tedarik sorunu', 'Diğer'];

    public function __construct(private App $app)
    {
    }

    /** Müşterinin kargoya verilmemiş ve iptal edilmemiş kalemleri. @return list<array<string, mixed>> */
    public function cancellable(int $orderId): array
    {
        return $this->app->db()->all("SELECT oi.* FROM order_items oi JOIN vendor_orders vo ON vo.id = oi.vendor_order_id
            WHERE oi.order_id = ? AND oi.cancelled = 0 AND vo.status IN ('pending','processing') ORDER BY oi.id", [$orderId]);
    }

    /**
     * @param list<int> $itemIds @param string $by customer | seller | admin
     * @param int $vendorId satıcı iptalinde yalnızca kendi kalemleri
     * @return string|null hata
     */
    public function cancelItems(int $orderId, array $itemIds, string $reason, string $by, int $vendorId = 0, int $userId = 0): ?string
    {
        $db = $this->app->db();
        $split = $this->app->container->get('vendor.split');
        $reason = mb_substr(trim($reason), 0, 120);
        if ($reason === '') {
            return 'İptal sebebini seçin.';
        }
        $items = [];
        foreach (array_unique(array_map('intval', $itemIds)) as $iid) {
            $it = $db->first("SELECT oi.*, vo.status AS vo_status FROM order_items oi JOIN vendor_orders vo ON vo.id = oi.vendor_order_id
                WHERE oi.id = ? AND oi.order_id = ?", [$iid, $orderId]);
            if (!$it || (int) $it['cancelled'] === 1 || ($vendorId && (int) $it['vendor_id'] !== $vendorId)) {
                continue;
            }
            if (!in_array($it['vo_status'], ['pending', 'processing'], true)) {
                return $it['name'] . ' kargoya verildiği için iptal edilemez; teslim aldıktan sonra iade isteyebilirsiniz.';
            }
            $items[(int) $it['vendor_order_id']][] = $it;
        }
        if (!$items) {
            return 'İptal edilecek ürün seçin.';
        }
        $orders = $this->app->container->get('orders');
        $o = $orders->find($orderId);
        $who = ['customer' => 'Müşteri', 'seller' => 'Satıcı', 'admin' => 'Rafımda'][$by] ?? 'Rafımda';
        foreach ($items as $voId => $list) {
            $vo = $split->find($voId);
            $open = array_values(array_filter($vo['items'], fn($i) => (int) $i['cancelled'] === 0));
            $ids = array_map(fn($i) => (int) $i['id'], $list);
            foreach ($list as $it) {
                $db->update('order_items', ['cancelled' => 1, 'cancel_reason' => $who . ': ' . $reason, 'cancelled_by' => $by], ['id' => $it['id']]);
            }
            if (count($open) === count($ids)) {
                // paketin tamamı: paket iptali (stok, para iadesi ve ana sipariş Split::afterChange'de)
                $split->setStatus($voId, 'cancelled', ['note' => $who . ' iptal etti: ' . $reason, 'by' => $by], $userId);
                continue;
            }
            $this->partial($vo, $list, $who, $reason, $userId);
        }
        if ($by !== 'seller') {
            foreach (array_keys($items) as $voId) {
                $vo = $split->find($voId);
                if (!$vo['is_platform']) {
                    $this->app->container->get('vendor.mail')->send((string) $vo['vendor_email'], 'Müşteri ürün iptal etti: ' . $vo['number'], 'items-cancelled',
                        ['vo' => $vo, 'names' => array_column($items[$voId], 'name'), 'reason' => $reason]);
                }
            }
        }
        return null;
    }

    /** @param array<string, mixed> $vo @param list<array<string, mixed>> $list */
    private function partial(array $vo, array $list, string $who, string $reason, int $userId): void
    {
        $db = $this->app->db();
        $catalog = $this->app->container->get('catalog');
        $refunds = $this->app->container->get('refunds');
        $orders = $this->app->container->get('orders');
        $items = 0.0;
        $comm = 0.0;
        $refundTotal = 0.0;
        foreach ($list as $it) {
            if ((int) $it['vendor_restocked'] !== 1 && (int) $it['product_id'] && $db->value('SELECT id FROM products WHERE id = ?', [$it['product_id']])) {
                $catalog->adjustStock((int) $it['product_id'], (int) $it['qty'], ((int) $it['variant_id']) ?: null, 'Kalem iptali ' . $vo['number']);
                $db->query('UPDATE products SET sold_count = CASE WHEN sold_count >= ? THEN sold_count - ? ELSE 0 END WHERE id = ?', [$it['qty'], $it['qty'], $it['product_id']]);
            }
            $db->update('order_items', ['vendor_restocked' => 1], ['id' => $it['id']]);
            $items += (float) $it['line_total'];
            $comm += (float) $it['commission_amount'];
            $rf = $refunds->refund((int) $vo['order_id'], Refunds::itemShare($this->app, (int) $it['id'], (int) $it['qty']), 'İptal: ' . $it['name'], 'cancel', 'cancel:item:' . $it['id'], $userId);
            $refundTotal += (float) ($rf['amount'] ?? 0);
        }
        $newItems = round((float) $vo['items_total'] - $items, 2);
        $newComm = round(max(0.0, (float) $vo['commission_total'] - $comm), 2);
        $db->update('vendor_orders', ['items_total' => $newItems, 'commission_total' => $newComm,
            'net_total' => round($newItems + (float) $vo['shipping_total'] - $newComm - (float) $vo['cargo_cost'], 2), 'updated_at' => $db->now()], ['id' => $vo['id']]);
        $o = $orders->find((int) $vo['order_id']);
        $orders->history((int) $o['id'], (string) $o['status'], sprintf('%s iptal etti (%s): %s.%s', $who, $reason, implode(', ', array_column($list, 'name')),
            $refundTotal > 0 ? ' ' . money($refundTotal) . ' iade başlatıldı.' : ''), true, $userId);
    }
}
