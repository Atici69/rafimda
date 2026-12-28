<?php
declare(strict_types=1);

namespace Sp\Modules\Shop\Admin;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Shop\Refunds;
use Sp\Modules\System\AdminController;

/** Yönetim: müşteriye para iadeleri (otomatik olanlar ve elle yapılacaklar). */
final class RefundsController extends AdminController
{
    public function index(Request $r): Response
    {
        $s = $r->str('durum', 'pending');
        $w = isset(Refunds::STATUSES[$s]) ? 'rf.status = ?' : '1 = 1';
        $page = $this->paginate("SELECT COUNT(*) FROM refunds rf WHERE $w", "SELECT rf.*, o.number, o.customer_name, o.payment_method FROM refunds rf JOIN orders o ON o.id = rf.order_id
            WHERE $w ORDER BY rf.id DESC", isset(Refunds::STATUSES[$s]) ? [$s] : [], $r->int('sayfa', 1), 30);
        return $this->page('shop::admin/refunds', 'Para iadeleri', $page + ['current' => $s]);
    }

    public function done(Request $r): Response
    {
        $err = $this->app->container->get('refunds')->markDone((int) $r->param('id'), $this->app->auth()->id(), $r->str('note'));
        $this->app->session()->flash($err ?? 'İade yapıldı olarak işaretlendi, müşteriye e-posta gitti.', $err ? 'error' : 'success');
        return $this->back($r, '/yonetim/para-iadeleri');
    }

    public function retry(Request $r): Response
    {
        $rf = $this->app->container->get('refunds')->attempt((int) $r->param('id'));
        $this->app->session()->flash($rf['status'] === 'done' ? 'İade ödeme kuruluşu üzerinden yapıldı.' : 'İade yapılamadı: ' . ($rf['message'] ?: 'ödeme yönteminin otomatik iadesi yok, elle yapın.'), $rf['status'] === 'done' ? 'success' : 'error');
        return $this->back($r, '/yonetim/para-iadeleri');
    }
}
