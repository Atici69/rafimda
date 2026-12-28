<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;

/**
 * Satıcı paketinin gönderisi Rafımda'nın kargo anlaşmasıyla: tek tıkla gönderi ve barkodlu etiket, takip numarası pakete yazılır.
 * Kargo firması teslim ettiğinde paket "teslim edildi" olur; teslim edilemeyip satıcıya geri döndüğünde satıcı ve müşteriye haber verilir,
 * satıcı paketi geri aldığını onaylayınca paket iptal edilir, stok geri eklenir ve müşteriye para iadesi başlar.
 */
final class PackageShipping
{
    public function __construct(private App $app)
    {
    }

    public function available(): bool
    {
        if (!$this->app->container->has('shipments')) {
            return false;
        }
        $sh = $this->app->container->get('shipments');
        $c = $sh->defaultCarrier();
        return $c !== '' && $sh->active($c);
    }

    /** @return string|null hata */
    public function create(int $voId, int $vendorId): ?string
    {
        if (!$this->available()) {
            return 'Rafımda\'nın kargo firması bağlantısı henüz açık değil; takip numarasını elle girebilirsiniz.';
        }
        $split = $this->app->container->get('vendor.split');
        $vo = $split->find($voId);
        if (!$vo || (int) $vo['vendor_id'] !== $vendorId || $vo['status'] !== 'processing') {
            return 'Yalnızca hazırlanan paket için gönderi oluşturulur.';
        }
        $o = $this->app->container->get('orders')->find((int) $vo['order_id']);
        $v = $this->app->container->get('vendors')->find($vendorId);
        $items = array_values(array_filter($o['items'], fn($i) => (int) ($i['vendor_order_id'] ?? 0) === $voId && empty($i['cancelled'])));
        $sh = $this->app->container->get('shipments');
        // Rafımda'nın kendi paketi mağaza ayarlarındaki gönderen adresiyle çıkar
        $sender = $vo['is_platform'] ? [] : ['name' => (string) ($v['legal_name'] ?: $v['name']), 'phone' => (string) $v['phone'], 'address' => (string) $v['address'],
            'district' => (string) $v['district'], 'city' => (string) $v['city']];
        $res = $sh->createForPackage($voId, ['order' => $o, 'number' => (string) $vo['number'], 'items' => $items, 'sender' => $sender]);
        if ($res['error']) {
            return $res['error'];
        }
        return $split->setStatus($voId, 'shipped', ['tracking_number' => (string) $res['shipment']['tracking_number'], 'carrier' => (string) $res['shipment']['carrier'], 'by' => 'seller']);
    }

    public function shipment(int $voId): ?array
    {
        return $this->app->db()->tableExists('shipments')
            ? $this->app->db()->first("SELECT * FROM shipments WHERE vendor_order_id = ? AND status NOT IN ('failed', 'cancelled') ORDER BY id DESC LIMIT 1", [$voId]) : null;
    }

    /** Kargo firmasından gelen durum (shipment.package_status). */
    public function onStatus(array $p): void
    {
        $split = $this->app->container->get('vendor.split');
        $vo = $split->find((int) $p['vendor_order_id']);
        if (!$vo) {
            return;
        }
        if ($p['status'] === 'delivered' && $vo['status'] === 'shipped') {
            $split->setStatus((int) $vo['id'], 'delivered', ['note' => 'Kargo firması teslim edildi bildirdi.', 'by' => 'system']);
            return;
        }
        if ($p['status'] === 'returned' && $vo['status'] === 'shipped' && !$vo['undelivered_at']) {
            $db = $this->app->db();
            $db->update('vendor_orders', ['undelivered_at' => $db->now(), 'updated_at' => $db->now()], ['id' => $vo['id']]);
            $v = $this->app->container->get('vendors')->find((int) $vo['vendor_id']);
            $mail = $this->app->container->get('vendor.mail');
            $mail->send((string) $v['email'], 'Paket teslim edilemedi: ' . $vo['number'], 'undelivered-seller', ['vo' => $vo, 'event' => (string) $p['event']]);
            $o = $this->app->db()->first('SELECT email, customer_name FROM orders WHERE id = ?', [$vo['order_id']]);
            if ($o) {
                $mail->send((string) $o['email'], 'Paketiniz teslim edilemedi: ' . $vo['number'], 'undelivered-customer', ['vo' => $vo, 'o' => $o]);
            }
            if ($this->app->container->has('shop.order_sms')) {
                $this->app->container->get('shop.order_sms')->send((int) $vo['order_id'], 'undelivered', ['package' => (string) $vo['number']]);
            }
        }
    }

    /** Satıcı geri dönen paketi teslim aldı: paket iptal, stok geri, müşteriye para iadesi. */
    public function confirmReturn(int $voId, int $vendorId): ?string
    {
        $split = $this->app->container->get('vendor.split');
        $vo = $split->find($voId);
        if (!$vo || (int) $vo['vendor_id'] !== $vendorId) {
            return 'Paket bulunamadı.';
        }
        if (!$vo['undelivered_at'] || $vo['status'] !== 'shipped') {
            return 'Bu paket için teslim edilemedi bildirimi yok.';
        }
        $db = $this->app->db();
        $db->update('vendor_orders', ['return_received_at' => $db->now()], ['id' => $voId]);
        return $split->setStatus($voId, 'cancelled', ['by' => 'system', 'note' => 'Teslim edilemedi, paket satıcıya geri döndü.']);
    }
}
