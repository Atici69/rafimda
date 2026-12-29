<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\Http\Controller;
use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/** Müşterinin sipariş sayfasından satıcıya mesajı (gizli sipariş bağlantısıyla; yalnızca bu siparişin paketleri). */
final class CustomerMessageController extends Controller
{
    public function post(Request $r): Response
    {
        $o = $this->app->container->get('orders')->findByToken($r->param('token'));
        if (!$o) {
            throw new HttpException(404);
        }
        $vo = (int) $this->app->db()->value('SELECT id FROM vendor_orders WHERE id = ? AND order_id = ?', [(int) $r->param('id'), (int) $o['id']]);
        if (!$vo) {
            throw new HttpException(404);
        }
        $err = $this->app->container->get('vendor.messages')->post($vo, 'customer', $r->str('body'));
        return $this->redirect('/siparis/' . $o['track_token'] . '#mesajlar', $err ?? 'Mesajınız satıcıya iletildi. Yanıtı bu sayfada ve e-postanızda göreceksiniz.', $err ? 'error' : 'success');
    }
}
