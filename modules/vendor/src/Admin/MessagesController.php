<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Admin;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\System\AdminController;

/** Yönetim: müşteri-satıcı yazışmalarının denetimi (en yeniler önce, sipariş ya da satıcıya göre aranır). */
final class MessagesController extends AdminController
{
    public function index(Request $r): Response
    {
        $q = trim($r->str('q'));
        $where = $q !== '' ? '(vo.number LIKE ? OR v.name LIKE ? OR m.body LIKE ?)' : '1 = 1';
        $vars = $q !== '' ? array_fill(0, 3, '%' . $q . '%') : [];
        $page = $this->paginate("SELECT COUNT(*) FROM order_messages m JOIN vendor_orders vo ON vo.id = m.vendor_order_id JOIN vendors v ON v.id = m.vendor_id WHERE $where",
            "SELECT m.*, vo.number, v.name AS vendor_name FROM order_messages m JOIN vendor_orders vo ON vo.id = m.vendor_order_id JOIN vendors v ON v.id = m.vendor_id
             WHERE $where ORDER BY m.id DESC", $vars, $r->int('sayfa', 1), 50);
        return $this->page('vendor::admin/messages', 'Müşteri-satıcı mesajları', $page + ['q' => $q]);
    }
}
