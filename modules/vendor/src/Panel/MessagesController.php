<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/** Satıcı paneli: müşteri mesajları (paket başına yazışma). */
final class MessagesController extends PanelController
{
    private function own(int $id): ?array
    {
        return $this->app->db()->first('SELECT vo.id, vo.number, vo.status, o.customer_name FROM vendor_orders vo JOIN orders o ON o.id = vo.order_id WHERE vo.id = ? AND vo.vendor_id = ?',
            [$id, $this->vendorId()]);
    }

    public function index(Request $r): Response
    {
        return $this->page('vendor::panel/messages', 'Mesajlar', ['inbox' => $this->app->container->get('vendor.messages')->inbox($this->vendorId()), 'vo' => null, 'thread' => []]);
    }

    public function show(Request $r): Response
    {
        $vo = $this->own((int) $r->param('id'));
        if (!$vo) {
            throw new HttpException(404);
        }
        $m = $this->app->container->get('vendor.messages');
        $m->markRead((int) $vo['id'], 'seller');
        return $this->page('vendor::panel/messages', 'Mesajlar · ' . $vo['number'], ['inbox' => [], 'vo' => $vo, 'thread' => $m->thread((int) $vo['id'])]);
    }

    public function reply(Request $r): Response
    {
        $vo = $this->own((int) $r->param('id'));
        if (!$vo) {
            throw new HttpException(404);
        }
        $err = $this->app->container->get('vendor.messages')->post((int) $vo['id'], 'seller', $r->str('body'));
        return $this->redirect('/satici-paneli/mesajlar/' . $vo['id'], $err ?? 'Yanıtınız müşteriye iletildi.', $err ? 'error' : 'success');
    }
}
