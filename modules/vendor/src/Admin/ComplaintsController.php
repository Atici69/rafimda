<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Admin;

use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\System\AdminController;
use Sp\Modules\Vendor\Complaints;

/** Yönetim: şikâyet ve hak ihlali bildirimleri. */
final class ComplaintsController extends AdminController
{
    private function complaints(): Complaints
    {
        return $this->app->container->get('vendor.complaints');
    }

    public function index(Request $r): Response
    {
        $where = ['1 = 1'];
        $vars = [];
        if (($s = $r->str('durum')) !== '' && isset(Complaints::STATUSES[$s])) {
            $where[] = 'c.status = ?';
            $vars[] = $s;
        }
        $w = implode(' AND ', $where);
        $page = $this->paginate("SELECT COUNT(*) FROM complaints c WHERE $w",
            "SELECT c.*, p.name AS product_name, v.name AS vendor_name FROM complaints c LEFT JOIN products p ON p.id = c.product_id LEFT JOIN vendors v ON v.id = c.vendor_id
             WHERE $w ORDER BY CASE c.status WHEN 'open' THEN 0 WHEN 'answered' THEN 1 WHEN 'forwarded' THEN 2 ELSE 3 END, c.id DESC", $vars, $r->int('sayfa', 1), 30);
        return $this->page('vendor::admin/complaints', 'Şikâyetler', $page + ['counts' => $this->complaints()->counts(), 'filters' => $r->query]);
    }

    public function show(Request $r): Response
    {
        $c = $this->complaints()->find((int) $r->param('id'));
        if (!$c) {
            return $this->redirect('/yonetim/sikayetler', 'Şikâyet bulunamadı.', 'error');
        }
        return $this->page('vendor::admin/complaint', 'Şikâyet ' . $c['number'], ['c' => $c,
            'others' => (int) $this->app->db()->value('SELECT COUNT(*) FROM complaints WHERE vendor_id = ? AND id != ?', [$c['vendor_id'], $c['id']])]);
    }

    public function forward(Request $r): Response
    {
        $id = (int) $r->param('id');
        $err = $this->complaints()->forward($id, $this->app->auth()->id(), $r->str('note'));
        return $this->redirect("/yonetim/sikayetler/$id", $err ?? 'Şikâyet satıcıya iletildi.', $err ? 'error' : 'success');
    }

    public function decide(Request $r): Response
    {
        $id = (int) $r->param('id');
        $err = $this->complaints()->decide($id, $r->str('decision') === 'upheld', $r->str('note'), (bool) $r->input('remove_product'), $this->app->auth()->id());
        return $this->redirect("/yonetim/sikayetler/$id", $err ?? 'Karar kaydedildi, şikâyet edene bildirildi.', $err ? 'error' : 'success');
    }

    public function file(Request $r): Response
    {
        $c = $this->complaints()->find((int) $r->param('id'));
        $path = $c && $c['file_path'] !== '' ? $this->app->container->get('vendors')->privatePath('complaints', (string) $c['file_path']) : null;
        if (!$path) {
            throw new HttpException(404);
        }
        return new Response((string) file_get_contents($path), 200, ['Content-Type' => (string) $c['file_mime'], 'Content-Disposition' => 'inline; filename="' . $c['number'] . '"',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
