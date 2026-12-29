<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\Http\Controller;
use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/** Müşterinin, satıcının reddettiği iade talebine Rafımda'ya itirazı (gizli sipariş bağlantısıyla). */
final class CustomerDisputeController extends Controller
{
    public function open(Request $r): Response
    {
        $o = $this->app->container->get('orders')->findByToken($r->param('token'));
        if (!$o) {
            throw new HttpException(404);
        }
        $err = $this->app->container->get('vendor.disputes')->open((int) $o['id'], (int) $r->param('id'), $r->str('reason'));
        return $this->redirect('/siparis/' . $o['track_token'], $err ?? 'İtirazınız alındı. Rafımda satıcının açıklamasını da alıp karar verecek ve size e-postayla bildirecek.', $err ? 'error' : 'success');
    }
}
