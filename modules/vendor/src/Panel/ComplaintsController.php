<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/** Satıcı: mağazasına iletilen şikâyetler ve yanıt. Şikâyet edenin e-postası satıcıya gösterilmez. */
final class ComplaintsController extends PanelController
{
    public function index(Request $r): Response
    {
        $rows = $this->app->db()->all("SELECT c.id, c.number, c.reason, c.status, c.seller_due_at, c.created_at, p.name AS product_name FROM complaints c
            LEFT JOIN products p ON p.id = c.product_id WHERE c.vendor_id = ? AND c.status != 'open' ORDER BY c.id DESC LIMIT 200", [$this->vendorId()]);
        return $this->page('vendor::panel/complaints', 'Şikâyetler', ['rows' => $rows]);
    }

    public function show(Request $r): Response
    {
        $c = $this->app->container->get('vendor.complaints')->find((int) $r->param('id'));
        if (!$c || (int) $c['vendor_id'] !== $this->vendorId() || $c['status'] === 'open') {
            return $this->redirect('/satici-paneli/sikayetler', 'Şikâyet bulunamadı.', 'error');
        }
        return $this->page('vendor::panel/complaint', 'Şikâyet ' . $c['number'], ['c' => $c]);
    }

    public function respond(Request $r): Response
    {
        $id = (int) $r->param('id');
        $err = $this->app->container->get('vendor.complaints')->respond($id, $this->vendorId(), $r->str('response'));
        return $this->redirect("/satici-paneli/sikayetler/$id", $err ?? 'Yanıtınız Rafımda\'ya iletildi.', $err ? 'error' : 'success');
    }
}
