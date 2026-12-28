<?php
declare(strict_types=1);

namespace Sp\Modules\Feeds\Admin;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController;

/** Yönetim: Pazaryeri › Satıcı aktarımları */
final class FeedsController extends AdminController
{
    public function index(Request $r): Response
    {
        return $this->page('feeds::admin/index', 'Satıcı aktarımları', $this->paginate('SELECT COUNT(*) FROM import_sources WHERE vendor_id > 0',
            'SELECT s.id, s.name, s.url, s.active, s.vendor_id, s.last_status, s.last_run_at, v.name AS vendor_name,
                (SELECT COUNT(DISTINCT l.product_id) FROM import_links l WHERE l.source_id = s.id) AS products
             FROM import_sources s JOIN vendors v ON v.id = s.vendor_id WHERE s.vendor_id > 0 ORDER BY s.last_run_at DESC, s.id DESC', [], $r->int('sayfa', 1), 30));
    }

    /** Durdurulan aktarım ne kendiliğinden ne de satıcının düğmesiyle çalışır. */
    public function toggle(Request $r): Response
    {
        $db = $this->app->db();
        $s = $db->first('SELECT id, active FROM import_sources WHERE id = ? AND vendor_id > 0', [(int) $r->param('id')]);
        if ($s) {
            $db->update('import_sources', ['active' => $s['active'] ? 0 : 1], ['id' => $s['id']]);
            if ($s['active'] && ($run = $db->value("SELECT id FROM import_runs WHERE source_id = ? AND status IN ('queued', 'running')", [$s['id']]))) {
                $this->app->container->get('importer')->cancel((int) $run);
            }
            Activity::log('feeds.source_' . ($s['active'] ? 'stopped' : 'opened'), 'import_source', (int) $s['id']);
        }
        return $this->redirect('/yonetim/satici-aktarimlari', $s && $s['active'] ? 'Aktarım durduruldu.' : 'Aktarım açıldı.');
    }
}
