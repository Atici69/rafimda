<?php
declare(strict_types=1);

namespace Sp\Modules\Support\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Support\StoreController;
use Sp\Modules\Support\Support;
use Sp\Modules\Vendor\Panel\PanelController;

/** Satıcı: Rafımda'ya destek talepleri ve duyurular. */
final class TicketsController extends PanelController
{
    private function support(): Support
    {
        return $this->app->container->get('support');
    }

    private function own(int $id): ?array
    {
        $t = $this->support()->find($id);
        return $t && $t['kind'] === 'seller' && (int) $t['vendor_id'] === $this->vendorId() ? $t : null;
    }

    public function index(Request $r): Response
    {
        $rows = $this->app->db()->all("SELECT * FROM support_tickets WHERE kind = 'seller' AND vendor_id = ? ORDER BY id DESC LIMIT 200", [$this->vendorId()]);
        return $this->page('support::panel/tickets', 'Destek', ['rows' => $rows, 'categories' => Support::SELLER_CATEGORIES]);
    }

    public function create(Request $r): Response
    {
        $v = $this->vendor();
        $u = $this->auth()->user();
        [$t, $err] = $this->support()->open(['kind' => 'seller', 'name' => (string) ($u['name'] ?? $v['name']), 'email' => (string) ($u['email'] ?? $v['email']),
            'category' => $r->str('category'), 'subject' => $r->str('subject'), 'body' => $r->str('body'), 'vendor_id' => $this->vendorId()], StoreController::files($r));
        if ($err) {
            $this->app->session()->keepOld($r->post);
            return $this->redirect('/satici-paneli/destek', $err, 'error');
        }
        return $this->redirect('/satici-paneli/destek/' . $t['id'], 'Talebiniz alındı (' . $t['number'] . ').');
    }

    public function show(Request $r): Response
    {
        $t = $this->own((int) $r->param('id'));
        if (!$t) {
            return $this->redirect('/satici-paneli/destek', 'Talep bulunamadı.', 'error');
        }
        return $this->page('support::panel/ticket', 'Talep ' . $t['number'], ['t' => $t, 'messages' => $this->support()->messages((int) $t['id'])]);
    }

    public function reply(Request $r): Response
    {
        $t = $this->own((int) $r->param('id'));
        if (!$t) {
            return $this->redirect('/satici-paneli/destek', 'Talep bulunamadı.', 'error');
        }
        $err = $this->support()->replyAsOwner($t, $r->str('body'), StoreController::files($r));
        return $this->redirect('/satici-paneli/destek/' . $t['id'], $err ?? 'Mesajınız eklendi.', $err ? 'error' : 'success');
    }

    public function attachment(Request $r): Response
    {
        $t = $this->own((int) $r->param('id'));
        return StoreController::download($t ? $this->support()->attachmentPath((int) $t['id'], (int) $r->param('m'), (int) $r->param('n')) : null, false);
    }

    public function announcements(Request $r): Response
    {
        $rows = $this->support()->announcementsFor($this->vendorId());
        $this->support()->markRead($this->vendorId());
        return $this->page('support::panel/announcements', 'Duyurular', ['rows' => $rows]);
    }
}
