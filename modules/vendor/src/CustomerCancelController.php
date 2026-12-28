<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\Http\Controller;
use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/** Müşterinin sipariş sayfasından kargoya verilmemiş ürünlerini iptal etmesi (gizli sipariş bağlantısıyla). */
final class CustomerCancelController extends Controller
{
    public function cancel(Request $r): Response
    {
        $o = $this->app->container->get('orders')->findByToken($r->param('token'));
        if (!$o) {
            throw new HttpException(404);
        }
        $back = '/siparis/' . $o['track_token'];
        $reason = $r->str('reason');
        if (!in_array($reason, Cancellations::CUSTOMER_REASONS, true)) {
            return $this->redirect($back, 'İptal sebebini seçin.', 'error');
        }
        $ids = array_map('intval', (array) $r->input('items', []));
        $err = $this->app->container->get('vendor.cancel')->cancelItems((int) $o['id'], $ids, $reason, 'customer');
        if ($err) {
            return $this->redirect($back, $err, 'error');
        }
        $paid = in_array($o['payment_status'], ['paid', 'partially_refunded'], true);
        return $this->redirect($back, 'İptal edildi.' . ($paid ? ' Ödediğiniz tutar kartınıza iade edilecek; bankanıza göre yansıması birkaç iş günü sürebilir.' : ''));
    }
}
