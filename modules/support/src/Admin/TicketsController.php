<?php
declare(strict_types=1);

namespace Sp\Modules\Support\Admin;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Support\StoreController;
use Sp\Modules\Support\Support;
use Sp\Modules\System\AdminController;

/** Yönetim: destek kuyruğu ve satıcı duyuruları. */
final class TicketsController extends AdminController
{
    private function support(): Support
    {
        return $this->app->container->get('support');
    }

    public function index(Request $r): Response
    {
        $where = ['1 = 1'];
        $vars = [];
        $status = $r->str('durum', 'acik');
        if ($status === 'acik') {
            $where[] = "t.status IN ('open','waiting')";
        } elseif (isset(Support::STATUSES[$status])) {
            $where[] = 't.status = ?';
            $vars[] = $status;
        }
        if (in_array($r->str('tur'), ['customer', 'seller'], true)) {
            $where[] = 't.kind = ?';
            $vars[] = $r->str('tur');
        }
        if ($r->str('gecikmis') === '1') {
            $where[] = "t.status = 'open' AND t.first_reply_at IS NULL AND t.due_at < ?";
            $vars[] = $this->app->db()->now();
        }
        if ($r->str('bana') === '1') {
            $where[] = 't.assigned_to = ?';
            $vars[] = (int) $this->app->auth()->id();
        }
        if (($q = trim($r->str('q'))) !== '') {
            $where[] = '(t.number LIKE ? OR t.email LIKE ? OR t.subject LIKE ?)';
            array_push($vars, "%$q%", "%$q%", "%$q%");
        }
        $w = implode(' AND ', $where);
        $page = $this->paginate("SELECT COUNT(*) FROM support_tickets t WHERE $w",
            "SELECT t.*, o.number AS order_number FROM support_tickets t LEFT JOIN orders o ON o.id = t.order_id WHERE $w
             ORDER BY CASE WHEN t.status = 'open' THEN 0 ELSE 1 END, t.priority = 'high' DESC, t.due_at, t.id DESC", $vars, $r->int('sayfa', 1), 30);
        $overdue = (int) $this->app->db()->value("SELECT COUNT(*) FROM support_tickets WHERE status = 'open' AND first_reply_at IS NULL AND due_at < ?", [$this->app->db()->now()]);
        return $this->page('support::admin/tickets', 'Destek talepleri', $page + ['counts' => $this->support()->counts(), 'filters' => $r->query, 'overdue' => $overdue]);
    }

    public function show(Request $r): Response
    {
        $t = $this->support()->find((int) $r->param('id'));
        if (!$t) {
            return $this->redirect('/yonetim/destek', 'Talep bulunamadı.', 'error');
        }
        $order = $t['order_id'] ? $this->app->db()->first('SELECT id, number, status, grand_total FROM orders WHERE id = ?', [$t['order_id']]) : null;
        $vendor = $t['vendor_id'] && $this->app->db()->tableExists('vendors') ? $this->app->db()->first('SELECT id, name FROM vendors WHERE id = ?', [$t['vendor_id']]) : null;
        return $this->page('support::admin/ticket', 'Talep ' . $t['number'], ['t' => $t, 'messages' => $this->support()->messages((int) $t['id'], true), 'order' => $order, 'vendor' => $vendor]);
    }

    public function reply(Request $r): Response
    {
        $id = (int) $r->param('id');
        $u = $this->app->auth()->user();
        if ($r->str('priority') !== '') {
            $this->app->db()->update('support_tickets', ['priority' => $r->str('priority') === 'high' ? 'high' : 'normal'], ['id' => $id]);
        }
        $err = $this->support()->replyAsStaff($id, (int) ($u['id'] ?? 0), (string) ($u['name'] ?? 'Rafımda'), $r->str('body'), $r->str('status'), $r->str('internal') === '1', StoreController::files($r));
        return $this->redirect('/yonetim/destek/' . $id, $err ?? 'Talep güncellendi.', $err ? 'error' : 'success');
    }

    public function attachment(Request $r): Response
    {
        return StoreController::download($this->support()->attachmentPath((int) $r->param('id'), (int) $r->param('m'), (int) $r->param('n')), true);
    }

    public function announcements(Request $r): Response
    {
        $rows = $this->app->db()->all('SELECT * FROM announcements ORDER BY id DESC LIMIT 100');
        return $this->page('support::admin/announcements', 'Satıcı duyuruları', ['rows' => $rows]);
    }

    public function announce(Request $r): Response
    {
        $err = $this->support()->announce($r->str('title'), $r->str('body'), $r->str('important') === '1', $r->str('email') === '1', (int) $this->app->auth()->id());
        return $this->redirect('/yonetim/duyurular', $err ?? 'Duyuru yayınlandı.', $err ? 'error' : 'success');
    }
}
