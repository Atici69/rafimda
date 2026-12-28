<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Vendor\Split;

/** Satıcının alt siparişleri (paketleri): hazırla, kargoya ver, teslim edildi, iptal. */
final class OrdersController extends PanelController
{
    public function index(Request $r): Response
    {
        $where = ['vo.vendor_id = ?', "vo.status != 'pending'"];
        $vars = [$this->vendorId()];
        if (($s = $r->str('durum')) !== '' && isset(Split::STATUSES[$s]) && $s !== 'pending') {
            $where[] = 'vo.status = ?';
            $vars[] = $s;
        }
        if ($r->str('fatura') === 'eksik') {
            $where[] = "vo.status IN ('shipped','delivered') AND vo.invoice_path = '' AND vo.invoice_url = ''";
        }
        if (($q = trim($r->str('q'))) !== '') {
            $where[] = '(vo.number LIKE ? OR o.customer_name LIKE ?)';
            array_push($vars, "%$q%", "%$q%");
        }
        $w = implode(' AND ', $where);
        $page = $this->paginate("SELECT COUNT(*) FROM vendor_orders vo JOIN orders o ON o.id = vo.order_id WHERE $w",
            "SELECT vo.*, o.customer_name, o.created_at AS ordered_at, o.shipping_address FROM vendor_orders vo JOIN orders o ON o.id = vo.order_id WHERE $w ORDER BY vo.id DESC",
            $vars, $r->int('sayfa', 1), 30);
        $counts = [];
        foreach ($this->app->db()->all("SELECT status, COUNT(*) AS n FROM vendor_orders WHERE vendor_id = ? AND status != 'pending' GROUP BY status", [$this->vendorId()]) as $row) {
            $counts[$row['status']] = (int) $row['n'];
        }
        $missing = count($this->app->container->get('vendor.finance')->missingInvoices($this->vendorId()));
        return $this->page('vendor::panel/orders', 'Siparişler', $page + ['counts' => $counts, 'filters' => $r->query, 'missingInvoices' => $missing]);
    }

    /** @return array<string, mixed>|null */
    private function own(int $id): ?array
    {
        $vo = $this->app->container->get('vendor.split')->find($id);
        return $vo && (int) $vo['vendor_id'] === $this->vendorId() && $vo['status'] !== 'pending' ? $vo : null;
    }

    public function show(Request $r): Response
    {
        $vo = $this->own((int) $r->param('id'));
        if (!$vo) {
            return $this->redirect('/satici-paneli/siparisler', 'Sipariş bulunamadı.', 'error');
        }
        $o = $this->app->db()->first('SELECT id, number, customer_name, phone, shipping_address, billing_address, customer_note, created_at FROM orders WHERE id = ?', [$vo['order_id']]);
        $carrier = setting('vendor.cargo_carrier');
        return $this->page('vendor::panel/order', 'Sipariş ' . $vo['number'], [
            'vo' => $vo, 'o' => $o, 'ship' => json_decode((string) $o['shipping_address'], true) ?: [], 'bill' => json_decode((string) $o['billing_address'], true) ?: [],
            'carrier' => $carrier, 'carrierLabel' => (string) $this->app->events()->filter('shop.carrier_label', $carrier, ['code' => $carrier]),
            'cargoCode' => Split::cargoCode($carrier),
        ]);
    }

    public function update(Request $r): Response
    {
        $id = (int) $r->param('id');
        $vo = $this->own($id);
        if (!$vo) {
            return $this->redirect('/satici-paneli/siparisler', 'Sipariş bulunamadı.', 'error');
        }
        $action = $r->str('action');
        $status = match ($action) {
            'ship' => 'shipped', 'deliver' => 'delivered', 'cancel' => 'cancelled', default => '',
        };
        if ($status === '') {
            return $this->redirect("/satici-paneli/siparisler/$id", 'Geçersiz işlem.', 'error');
        }
        if ($status === 'cancelled' && $vo['status'] !== 'processing') {
            return $this->redirect("/satici-paneli/siparisler/$id", 'Kargoya verilen paketi iptal edemezsiniz; Rafımda destek ile iletişime geçin.', 'error');
        }
        if ($status === 'cancelled' && trim($r->str('note')) === '') {
            return $this->redirect("/satici-paneli/siparisler/$id", 'İptal sebebini yazın; müşteriye ve Rafımda\'ya bildirilir.', 'error');
        }
        $err = $this->app->container->get('vendor.split')->setStatus($id, $status, ['tracking_number' => $r->str('tracking_number'), 'note' => $r->str('note'), 'by' => 'seller']);
        if ($err) {
            return $this->redirect("/satici-paneli/siparisler/$id", $err, 'error');
        }
        $msg = ['shipped' => 'Paket kargoya verildi, müşteriye bildirildi.', 'delivered' => 'Paket teslim edildi olarak işaretlendi.', 'cancelled' => 'Paket iptal edildi.'][$status];
        return $this->redirect("/satici-paneli/siparisler/$id", $msg);
    }

    /** Paketteki bazı ürünleri iptal et (stok yok, fiyat hatası…); müşteriye bildirilir, ödenmiş tutar iade edilir. */
    public function cancelItems(Request $r): Response
    {
        $id = (int) $r->param('id');
        $vo = $this->own($id);
        if (!$vo) {
            return $this->redirect('/satici-paneli/siparisler', 'Sipariş bulunamadı.', 'error');
        }
        $reason = $r->str('reason');
        if (!in_array($reason, \Sp\Modules\Vendor\Cancellations::SELLER_REASONS, true)) {
            return $this->redirect("/satici-paneli/siparisler/$id", 'İptal sebebini seçin.', 'error');
        }
        $err = $this->app->container->get('vendor.cancel')->cancelItems((int) $vo['order_id'], array_map('intval', (array) $r->input('items', [])), $reason, 'seller',
            $this->vendorId(), (int) $this->auth()->user()['id']);
        return $this->redirect("/satici-paneli/siparisler/$id", $err ?? 'Seçilen ürünler iptal edildi; müşteriye bildirildi ve ödediği tutar iade edilecek.', $err ? 'error' : 'success');
    }

    /** Pakete müşteri faturası ekleme (PDF ya da e-arşiv bağlantısı). */
    public function invoice(Request $r): Response
    {
        $id = (int) $r->param('id');
        if (!$this->own($id)) {
            return $this->redirect('/satici-paneli/siparisler', 'Sipariş bulunamadı.', 'error');
        }
        $err = $this->app->container->get('vendor.finance')->attachInvoice($this->vendorId(), $id, $r->files['invoice'] ?? null, $r->str('invoice_url'), $r->str('invoice_number'));
        return $this->redirect("/satici-paneli/siparisler/$id", $err ?? 'Fatura pakete eklendi; müşteri sipariş sayfasından indirebilir.', $err ? 'error' : 'success');
    }
}
