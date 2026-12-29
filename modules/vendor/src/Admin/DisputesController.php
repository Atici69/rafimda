<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Admin;

use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\System\AdminController;
use Sp\Modules\Vendor\Disputes;

/** Yönetim: müşteri ile satıcı arasındaki iade uyuşmazlıkları ve karar. */
final class DisputesController extends AdminController
{
    public function index(Request $r): Response
    {
        $s = $r->str('durum', 'open');
        $where = isset(Disputes::STATUSES[$s]) ? 'd.status = ?' : '1 = 1';
        $vars = isset(Disputes::STATUSES[$s]) ? [$s] : [];
        $page = $this->paginate("SELECT COUNT(*) FROM disputes d WHERE $where",
            "SELECT d.*, o.number, v.name AS vendor_name, oi.name AS item_name FROM disputes d JOIN orders o ON o.id = d.order_id JOIN vendors v ON v.id = d.vendor_id
             JOIN return_requests rr ON rr.id = d.return_request_id JOIN order_items oi ON oi.id = rr.order_item_id WHERE $where ORDER BY d.id DESC", $vars, $r->int('sayfa', 1), 30);
        return $this->page('vendor::admin/disputes', 'Uyuşmazlıklar', $page + ['status' => $s, 'd' => null]);
    }

    public function show(Request $r): Response
    {
        $d = $this->app->container->get('vendor.disputes')->find((int) $r->param('id'));
        if (!$d) {
            throw new HttpException(404);
        }
        return $this->page('vendor::admin/disputes', 'Uyuşmazlık ' . $d['number'], ['d' => $d, 'items' => [], 'status' => '']);
    }

    public function decide(Request $r): Response
    {
        $id = (int) $r->param('id');
        $err = $this->app->container->get('vendor.disputes')->decide($id, $r->str('decision'), $r->str('note'), (int) $this->app->auth()->id());
        return $this->redirect('/yonetim/uyusmazliklar/' . $id, $err ?? 'Karar kaydedildi, müşteriye ve satıcıya bildirildi.', $err ? 'error' : 'success');
    }
}
