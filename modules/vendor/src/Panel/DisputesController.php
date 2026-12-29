<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/** Satıcı paneli: reddedilen iadelere gelen itirazlar ve satıcının açıklaması. */
final class DisputesController extends PanelController
{
    public function index(Request $r): Response
    {
        $rows = $this->app->db()->all('SELECT d.*, o.number, oi.name AS item_name FROM disputes d JOIN orders o ON o.id = d.order_id
            JOIN return_requests rr ON rr.id = d.return_request_id JOIN order_items oi ON oi.id = rr.order_item_id WHERE d.vendor_id = ? ORDER BY d.status = \'open\' DESC, d.id DESC LIMIT 200', [$this->vendorId()]);
        return $this->page('vendor::panel/disputes', 'Uyuşmazlıklar', ['rows' => $rows, 'd' => null]);
    }

    public function show(Request $r): Response
    {
        $d = $this->app->container->get('vendor.disputes')->find((int) $r->param('id'), $this->vendorId());
        if (!$d) {
            throw new HttpException(404);
        }
        return $this->page('vendor::panel/disputes', 'Uyuşmazlık ' . $d['number'], ['rows' => [], 'd' => $d]);
    }

    public function reply(Request $r): Response
    {
        $id = (int) $r->param('id');
        $err = $this->app->container->get('vendor.disputes')->reply($id, $this->vendorId(), $r->str('reply'));
        return $this->redirect('/satici-paneli/uyusmazliklar/' . $id, $err ?? 'Açıklamanız kaydedildi; Rafımda karar verince size bildirilecek.', $err ? 'error' : 'success');
    }
}
