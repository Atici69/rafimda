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
                (SELECT COUNT(DISTINCT l.product_id) FROM import_links l WHERE l.source_id = s.id) AS products,
                (SELECT r.id FROM import_runs r WHERE r.source_id = s.id ORDER BY r.id DESC LIMIT 1) AS run_id,
                (SELECT r.status FROM import_runs r WHERE r.source_id = s.id ORDER BY r.id DESC LIMIT 1) AS run_status,
                (SELECT r.message FROM import_runs r WHERE r.source_id = s.id ORDER BY r.id DESC LIMIT 1) AS run_message
             FROM import_sources s JOIN vendors v ON v.id = s.vendor_id WHERE s.vendor_id > 0 ORDER BY s.last_run_at DESC, s.id DESC', [], $r->int('sayfa', 1), 30));
    }

    /**
     * İlk aktarımı (ya da güncellemeyi) yönetimden başlat: zamanlanmış görevi (cron) beklemez. İlerleme sayfası açıkken aktarım
     * ve görseller ilerler; sayfa kapanırsa cron varsa arka planda sürer.
     */
    public function start(Request $r): Response
    {
        $db = $this->app->db();
        $s = $db->first('SELECT id, active FROM import_sources WHERE id = ? AND vendor_id > 0', [(int) $r->param('id')]);
        if (!$s) {
            return $this->redirect('/yonetim/satici-aktarimlari', 'Aktarım bulunamadı.', 'error');
        }
        if (!(int) $s['active']) {
            return $this->redirect('/yonetim/satici-aktarimlari', 'Bu aktarım durdurulmuş. Önce "Aç"a basın.', 'error');
        }
        $live = $db->value("SELECT id FROM import_runs WHERE source_id = ? AND status IN ('queued', 'running')", [$s['id']]);
        $runId = $live ? (int) $live : $this->app->container->get('importer')->start((int) $s['id'], 'manual');
        Activity::log('feeds.source_started', 'import_source', (int) $s['id'], ['run' => $runId]);
        return $this->redirect('/yonetim/satici-aktarimlari/sonuc/' . $runId);
    }

    /** @return array<string, mixed>|null */
    private function run(Request $r): ?array
    {
        return $this->app->db()->first('SELECT r.*, s.name AS source_name, v.name AS vendor_name, v.id AS vendor_id FROM import_runs r JOIN import_sources s ON s.id = r.source_id
            JOIN vendors v ON v.id = s.vendor_id WHERE r.id = ? AND s.vendor_id > 0', [(int) $r->param('run')]);
    }

    private function pendingImages(): int
    {
        return (int) $this->app->db()->value("SELECT COUNT(*) FROM jobs WHERE type = 'importer.images' AND status IN ('pending', 'running')");
    }

    public function result(Request $r): Response
    {
        $run = $this->run($r);
        if (!$run) {
            return $this->redirect('/yonetim/satici-aktarimlari', 'Çalıştırma bulunamadı.', 'error');
        }
        $groups = $this->app->db()->all('SELECT message, status, COUNT(*) AS n, MIN(name) AS sample FROM import_items WHERE run_id = ? AND status IN (\'error\', \'skipped\')
            GROUP BY message, status ORDER BY n DESC LIMIT 20', [$run['id']]);
        return $this->page('feeds::admin/result', $run['vendor_name'] . ' · aktarım #' . $run['id'], ['run' => $run, 'groups' => $groups, 'images' => $this->pendingImages()]);
    }

    /** Sayfa açıkken ilerletir: önce ürünler, bitince görseller. */
    public function progress(Request $r): Response
    {
        $run = $this->run($r);
        if (!$run) {
            return Response::json(['error' => 'Bulunamadı'], 404);
        }
        $this->app->session()->release();
        $live = in_array($run['status'], ['queued', 'running'], true);
        $this->app->queue()->work(6, $live ? 'importer.run' : 'importer.images');
        $run = $this->run($r) ?? $run;
        return Response::json(['data' => array_intersect_key($run, array_flip(['status', 'total', 'processed', 'created', 'updated', 'unchanged', 'skipped', 'errors', 'message']))
            + ['images' => $this->pendingImages()]]);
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
