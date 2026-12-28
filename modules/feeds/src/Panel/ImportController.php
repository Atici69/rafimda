<?php
declare(strict_types=1);

namespace Sp\Modules\Feeds\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Env;
use Sp\Modules\Feeds\AutoMap;
use Sp\Modules\Feeds\Feeds;
use Sp\Modules\Feeds\OutFeed;
use Sp\Modules\Feeds\XlsxWriter;
use Sp\Modules\Importer\Detector;
use Sp\Modules\Importer\Importer;
use Sp\Modules\Media\MediaController;
use Sp\Modules\Vendor\Panel\PanelController;

/** Satıcı paneli › Ürün aktarma › Rafımda'ya yükle. Üç adım: dosya ya da bağlantı → kontrol → sonuç. */
final class ImportController extends PanelController
{
    private const HOME = '/satici-paneli/aktarim';

    private function feeds(): Feeds
    {
        return $this->app->container->get('feeds');
    }

    private function imp(): Importer
    {
        return $this->app->container->get('importer');
    }

    public function index(Request $r): Response
    {
        $db = $this->app->db();
        $list = $this->imp()->sources($this->vendorId());
        foreach ($list as &$s) {
            $s['run'] = $db->first('SELECT * FROM import_runs WHERE source_id = ? ORDER BY id DESC LIMIT 1', [$s['id']]);
            $s['products'] = (int) $db->value('SELECT COUNT(DISTINCT product_id) FROM import_links WHERE source_id = ?', [$s['id']]);
            $s['waiting'] = Feeds::waiting($s);
        }
        unset($s);
        return $this->page('feeds::panel/index', 'Ürün aktarma', ['list' => $list]);
    }

    /** Yüklenen dosyayı saklar. @return string dosya adı ya da boş */
    private function stored(Request $r): string
    {
        $up = MediaController::normalizeFiles($r->files['file'] ?? [])[0] ?? null;
        $err = $up['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($err === UPLOAD_ERR_NO_FILE) {
            return '';
        }
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            throw new \RuntimeException('Dosya sunucunun kabul ettiği boyuttan büyük (' . ini_get('upload_max_filesize') . '). XML bağlantısı kullanın ya da dosyayı bölün.');
        }
        return PHP_SAPI === 'cli' ? $this->imp()->storeLocal((string) $up['tmp_name'], 'auto') : $this->imp()->storeUpload($up, 'auto');
    }

    public function create(Request $r): Response
    {
        $url = trim($r->str('url'));
        try {
            $file = $url === '' ? $this->stored($r) : '';
            if ($url === '' && $file === '') {
                return $this->redirect(self::HOME, 'Bir dosya seçin ya da XML bağlantınızı yapıştırın.', 'error');
            }
            $up = MediaController::normalizeFiles($r->files['file'] ?? [])[0]['name'] ?? '';
            $name = $url !== '' ? 'XML bağlantısı: ' . (parse_url($url, PHP_URL_HOST) ?: $url) : (trim((string) $up) ?: 'Dosya ' . date('d.m.Y H:i'));
            $id = $this->feeds()->create($this->vendorId(), $name, $url, $file);
        } catch (\RuntimeException $e) {
            return $this->redirect(self::HOME, $e->getMessage(), 'error');
        }
        try {
            $this->feeds()->analyze($id);
        } catch (\Throwable $e) {
            $this->feeds()->delete($id);
            $this->logUnexpected($e, $id);
            return $this->redirect(self::HOME, $this->message($e), 'error');
        }
        return $this->redirect(self::HOME . '/' . $id);
    }

    /** Beklenen hatalar satıcıya olduğu gibi, teknik hatalar sade bir cümleyle gösterilir. */
    private function message(\Throwable $e): string
    {
        return $e::class === \RuntimeException::class ? $e->getMessage() : 'Dosya okunamadı. Dosyayı Excel\'de açıp .xlsx olarak kaydedip yeniden deneyin.';
    }

    private function logUnexpected(\Throwable $e, int $id): void
    {
        if ($e::class !== \RuntimeException::class) {
            $this->app->logger()->log('error', 'Satıcı dosyası okunamadı: ' . $e->getMessage(), ['source' => $id, 'at' => $e->getFile() . ':' . $e->getLine()], 'import');
        }
    }

    /** @return array<string, mixed>|null */
    private function mine(Request $r): ?array
    {
        return $this->feeds()->source((int) $r->param('id'), $this->vendorId());
    }

    private function gone(): Response
    {
        return $this->redirect(self::HOME, 'Aktarım bulunamadı.', 'error');
    }

    public function show(Request $r): Response
    {
        $s = $this->mine($r);
        if (!$s) {
            return $this->gone();
        }
        $exports = array_filter($this->app->container->get('feeds.out')->feeds($this->vendorId()), fn($f) => (float) $f['percent'] !== 0.0);
        return $this->page('feeds::panel/source', $s['name'], ['s' => $s, 'd' => $s['detected'], 'labels' => $this->feeds()->matcher()->labels(), 'waiting' => Feeds::waiting($s),
            'targets' => AutoMap::TARGETS, 'multi' => AutoMap::MULTI, 'exportMarkup' => (bool) $exports,
            'runs' => $this->app->db()->all('SELECT * FROM import_runs WHERE source_id = ? ORDER BY id DESC LIMIT 8', [$s['id']])]);
    }

    public function save(Request $r): Response
    {
        $s = $this->mine($r);
        if (!$s) {
            return $this->gone();
        }
        $id = (int) $s['id'];
        $page = self::HOME . '/' . $id;
        // kategoriler: yazılan ad listedeki bir en alt kategoriye uymalı
        $byLabel = [];
        foreach ($this->feeds()->matcher()->labels() as $cid => $label) {
            $byLabel[tr_lower($label)] = $cid;
        }
        $hashes = [];
        foreach (array_keys($s['category_map']) as $key) {
            $hashes[md5((string) $key)] = (string) $key;
        }
        $choices = [];
        $bad = [];
        foreach ((array) $r->input('cat', []) as $hash => $val) {
            $key = $hashes[$hash] ?? null;
            $val = trim((string) $val);
            if ($key === null) {
                continue;
            }
            if ($val === '') {
                $choices[$key] = 0;
            } elseif (tr_lower($val) === 'aktarma') {
                $choices[$key] = -1;
            } elseif (isset($byLabel[tr_lower($val)])) {
                $choices[$key] = $byLabel[tr_lower($val)];
            } else {
                $bad[] = $val;
            }
        }
        // alan eşleştirme (gelişmiş bölüm)
        $mapping = $s['mapping'];
        $changed = false;
        if ($r->input('map_form')) {
            foreach (array_keys(AutoMap::TARGETS) as $t) {
                $v = array_values(array_filter(array_map('strval', (array) $r->input('map_' . $t, [])), 'strlen'));
                $new = !$v || in_array('-', $v, true) ? '-' : (in_array($t, AutoMap::MULTI, true) ? $v : $v[0]);
                if ($new !== ($mapping[$t] ?? '-')) {
                    $changed = $changed || in_array($t, ['category', 'name'], true);
                    $mapping[$t] = $new;
                }
            }
        }
        $o = $s['options'];
        if ($r->input('opt_form')) {
            $vat = $r->str('vat_included') === '0' ? 0 : 1;
            if ($vat !== (int) $o['prices_include_vat']) {
                $o['vat_chosen'] = 1;
            }
            $o['prices_include_vat'] = $vat;
            $o['default_percent'] = max(-90, min(500, (float) (Detector::number($r->str('percent')) ?? 0)));
            $o['default_fixed'] = max(-100000, min(100000, (float) (Detector::number($r->str('fixed')) ?? 0)));
            $o['rounding'] = in_array($r->str('rounding'), ['none', 'int', 'x90', 'x99'], true) ? $r->str('rounding') : 'none';
            $o['in_stock_qty'] = max(1, min(10000, $r->int('in_stock_qty', 1)));
            $o['min_stock'] = max(0, min(10000, $r->int('min_stock')));
            foreach (['create_new', 'update_price', 'update_stock', 'update_info', 'price_guard'] as $k) {
                $o[$k] = $r->input($k) ? 1 : 0;
            }
            $o['missing'] = $r->input('missing') ? 'stock0' : 'none';
        }
        $data = ['mapping' => $mapping, 'options' => $o];
        if ($s['url'] !== '' && $r->input('opt_form')) {
            $m = $r->int('schedule');
            $data['schedule_minutes'] = isset(Feeds::SCHEDULES[$m]) ? $m : 360;
            try {
                $data['url'] = $this->feeds()->checkUrl($r->str('url') ?: $s['url']);
            } catch (\RuntimeException $e) {
                return $this->redirect($page, $e->getMessage(), 'error');
            }
        }
        $this->imp()->saveSource($data, $id);
        $this->feeds()->saveCategories($s, $choices);
        if ($bad) {
            return $this->redirect($page, 'Listede olmayan kategori: ' . implode(', ', array_slice($bad, 0, 3)) . '. Yazmaya başlayın ve çıkan listeden seçin.', 'error');
        }
        if ($changed || ($data['url'] ?? $s['url']) !== $s['url']) {
            try {
                $this->feeds()->analyze($id);
            } catch (\Throwable $e) {
                $this->logUnexpected($e, $id);
                return $this->redirect($page, $this->message($e), 'error');
            }
        } elseif ($r->input('map_form') || $r->input('opt_form')) {
            $this->feeds()->refreshPreview($id);
        }
        return $r->str('then') === 'run' ? $this->run($r) : $this->redirect($page, 'Kaydedildi.');
    }

    public function upload(Request $r): Response
    {
        $s = $this->mine($r);
        if (!$s || $s['url'] !== '') {
            return $this->gone();
        }
        $page = self::HOME . '/' . $s['id'];
        try {
            $file = $this->stored($r);
            if ($file === '') {
                return $this->redirect($page, 'Dosya seçin.', 'error');
            }
            $this->imp()->saveSource(['file_path' => $file], (int) $s['id']);
            try {
                $this->feeds()->analyze((int) $s['id']);
            } catch (\Throwable $e) {
                $this->imp()->saveSource(['file_path' => $s['file_path']], (int) $s['id']);   // yeni dosya bozuk: eskisi kalsın
                @unlink($this->imp()->dir() . '/' . basename($file));
                throw $e;
            }
            @unlink($this->imp()->dir() . '/' . basename((string) $s['file_path']));
        } catch (\Throwable $e) {
            $this->logUnexpected($e, (int) $s['id']);
            return $this->redirect($page, $this->message($e), 'error');
        }
        return $this->redirect($page, 'Yeni dosya okundu. Kontrol edip aktarımı başlatın.');
    }

    public function refresh(Request $r): Response
    {
        $s = $this->mine($r);
        if (!$s) {
            return $this->gone();
        }
        try {
            $this->feeds()->analyze((int) $s['id']);
        } catch (\Throwable $e) {
            $this->logUnexpected($e, (int) $s['id']);
            return $this->redirect(self::HOME . '/' . $s['id'], $this->message($e), 'error');
        }
        return $this->redirect(self::HOME . '/' . $s['id'], 'Dosya yeniden okundu.');
    }

    public function run(Request $r): Response
    {
        $s = $this->mine($r);
        if (!$s) {
            return $this->gone();
        }
        if (!(int) $s['active']) {
            return $this->redirect(self::HOME . '/' . $s['id'], 'Bu aktarım Rafımda yönetimi tarafından durduruldu. Destek ekibine yazın.', 'error');
        }
        // ilk aktarımdan sonra bağlantı kendiliğinden güncellenir (satıcı kapatmadıysa)
        if ($s['url'] !== '' && !$s['last_run_at'] && !(int) $s['schedule_minutes'] && !$r->input('opt_form')) {
            $this->imp()->saveSource(['schedule_minutes' => 360], (int) $s['id']);
        }
        return $this->redirect(self::HOME . '/sonuc/' . $this->imp()->start((int) $s['id']));
    }

    public function delete(Request $r): Response
    {
        $s = $this->mine($r);
        if ($s) {
            $run = $this->app->db()->value("SELECT id FROM import_runs WHERE source_id = ? AND status IN ('queued', 'running')", [$s['id']]);
            if ($run) {
                $this->imp()->cancel((int) $run);
            }
            $this->feeds()->delete((int) $s['id']);
        }
        return $this->redirect(self::HOME, 'Aktarım silindi. Daha önce eklenen ürünleriniz mağazanızda duruyor.');
    }

    /** @return array<string, mixed>|null yalnızca bu satıcının çalıştırması */
    private function ownRun(Request $r): ?array
    {
        return $this->app->db()->first('SELECT r.*, s.name AS source_name, s.url AS source_url FROM import_runs r JOIN import_sources s ON s.id = r.source_id WHERE r.id = ? AND s.vendor_id = ?',
            [(int) $r->param('run'), $this->vendorId()]);
    }

    public function result(Request $r): Response
    {
        $run = $this->ownRun($r);
        if (!$run) {
            return $this->gone();
        }
        $db = $this->app->db();
        return $this->page('feeds::panel/result', 'Aktarım sonucu', ['run' => $run, 'waiting' => Feeds::waiting((array) $this->feeds()->source((int) $run['source_id'], $this->vendorId())),
            'groups' => $db->all('SELECT message, status, COUNT(*) AS n, MIN(name) AS sample FROM import_items WHERE run_id = ? GROUP BY message, status ORDER BY n DESC LIMIT 30', [$run['id']]),
            'drafts' => (int) $db->value("SELECT COUNT(*) FROM products WHERE vendor_id = ? AND approval_status = 'draft'", [$this->vendorId()]),
            'pending' => (int) $db->value("SELECT COUNT(*) FROM products WHERE vendor_id = ? AND approval_status = 'pending'", [$this->vendorId()]),
            'images' => $this->pendingImages()]);
    }

    private function pendingImages(): int
    {
        return (int) $this->app->db()->value("SELECT COUNT(*) FROM jobs WHERE type = 'importer.images' AND status IN ('pending', 'running')");
    }

    /** Sayfa açıkken ilerletir: sunucunun zamanlanmış görevini beklemeden devam eder, kapanırsa arka planda sürer. */
    public function progress(Request $r): Response
    {
        $run = $this->ownRun($r);
        if (!$run) {
            return Response::json(['error' => 'Bulunamadı'], 404);
        }
        $this->app->session()->release();
        $live = in_array($run['status'], ['queued', 'running'], true);
        $this->app->queue()->work(6, $live ? 'importer.run' : 'importer.images');
        $run = $this->ownRun($r) ?? $run;
        return Response::json(['data' => array_intersect_key($run, array_flip(['status', 'total', 'processed', 'created', 'updated', 'unchanged', 'skipped', 'errors', 'message'])) + ['images' => $this->pendingImages()]]);
    }

    public function cancel(Request $r): Response
    {
        $run = $this->ownRun($r);
        if ($run) {
            $this->imp()->cancel((int) $run['id']);
        }
        return $this->redirect(self::HOME . '/sonuc/' . (int) $r->param('run'), 'Aktarım durduruldu. O ana kadar aktarılan ürünler mağazanızda.');
    }

    public function errors(Request $r): Response
    {
        $run = $this->ownRun($r);
        if (!$run) {
            return $this->gone();
        }
        $f = Env::tmpFile('xls');
        $x = new XlsxWriter($f);
        $x->sheet('Aktarılamayanlar', ['Kod', 'Ürün adı', 'Durum', 'Sebep']);
        foreach ($this->app->db()->all('SELECT * FROM import_items WHERE run_id = ? ORDER BY id', [$run['id']]) as $i) {
            $x->row([(string) $i['external_id'], (string) $i['name'], $i['status'] === 'error' ? 'Hata' : 'Atlandı', (string) $i['message']]);
        }
        $x->save();
        register_shutdown_function(fn() => @unlink($f));
        return Response::file($f, OutFeed::mime('xlsx'), 'aktarilamayanlar-' . $run['id'] . '.xlsx');
    }
}
