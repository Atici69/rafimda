<?php
declare(strict_types=1);

namespace Sp\Modules\Feeds;

use Sp\Core\App;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;
use Sp\Modules\Feeds\Admin\FeedsController;
use Sp\Modules\Feeds\Panel\ExportController;
use Sp\Modules\Feeds\Panel\ImportController;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $c = $app->container;
        $c->set('feeds', fn() => new Feeds($app));
        $c->set('importer.vendor_handler', fn() => $app->container->get('feeds'));
        $c->set('feeds.out', fn() => new OutFeed($app));

        $ev = $app->events();
        $ev->on('vendor.panel.menu', function (array $items) {
            array_splice($items, 1, 0, [['label' => 'Ürün aktarma', 'url' => '/satici-paneli/aktarim', 'icon' => 'swap', 'perm' => 'products', 'approved' => true]]);
            return $items;
        });
        $ev->on('vendor.panel.head', fn(string $h) => $h . '<link rel="stylesheet" href="' . e(asset('modules/feeds/assets/feeds.css')) . '"><script src="' . e(asset('modules/feeds/assets/feeds.js')) . '" defer></script>');
        $ev->on('vendor.panel.product_tools', fn(array $t) => array_merge($t, [['label' => 'XML ya da Excel ile yükle', 'url' => '/satici-paneli/aktarim'],
            ['label' => 'Listeyi Excel olarak indir', 'url' => '/satici-paneli/aktarim/urunlerim.xlsx']]));
        // Askıdaki mağazanın düzenli aktarımı beklemede kalır
        $ev->on('importer.may_run', fn(bool $ok, array $p) => $ok && !$app->db()->value(
            "SELECT s.id FROM import_sources s JOIN vendors v ON v.id = s.vendor_id WHERE s.id = ? AND v.status != 'approved'", [$p['source_id']]));
        // Düzenli aktarım bozulursa satıcıya bir kez haber ver (site stoğu değişirken Rafımda'da eski stok kalmasın)
        $ev->on('importer.failed', function (array $p) use ($app) {
            $db = $app->db();
            $s = $db->first('SELECT s.id, s.name, v.email, v.contact_name FROM import_sources s JOIN vendors v ON v.id = s.vendor_id WHERE s.id = ?', [$p['source_id']]);
            $runs = $db->all('SELECT status, `trigger` AS t FROM import_runs WHERE source_id = ? AND id <= ? ORDER BY id DESC LIMIT 2', [$p['source_id'], $p['run_id']]);
            if ($s && ($runs[0]['t'] ?? '') === 'schedule' && ($runs[1]['status'] ?? 'done') !== 'failed') {
                $view = $app->view();
                $subject = 'Ürün aktarımınız çalışmadı: ' . $s['name'];
                $body = $view->render('feeds::mail/failed', ['s' => $s, 'message' => $p['message']]);
                $app->mailer()->send((string) $s['email'], $subject . ' | ' . setting('site.name', 'Rafımda'), $view->render('shop::mail/layout', ['subject' => $subject, 'body' => $body]), setting('site.email'));
            }
        });
        $ev->on('admin.settings.sections', function (array $sections) {
            $sections[] = ['title' => 'Satıcı ürün aktarımı', 'fields' => [
                ['key' => 'feeds.max_items', 'label' => 'Bir dosyada en fazla ürün', 'type' => 'number', 'help' => 'Varsayılan: 50000. Sunucu yavaşsa düşürün.'],
                ['key' => 'feeds.parts', 'label' => 'Aktarımlarda yedek parçalar', 'type' => 'bool', 'default' => '1',
                    'help' => 'Kurallı mağaza aktarımlarının yedek parça bölümleri de alınır (kurulumla gelen mağazanın yedek parçaları dahil). Kapatırsanız bu parçalar satışa kapanır, açınca geri döner.'],
                ['key' => 'feeds.supplies', 'label' => 'Aktarımlarda temizlik malzemeleri', 'type' => 'bool', 'default' => '1',
                    'help' => 'Kurallı mağaza aktarımlarının temizlik malzemesi bölümleri de alınır (kurulumla gelen mağazanınki dahil). Kapatırsanız bu ürünler satışa kapanır, açınca geri döner.'],
            ]];
            return $sections;
        });
        $ev->on('settings.saved', function (array $p) use ($app) {
            foreach (['feeds.parts', 'feeds.supplies'] as $key) {
                if (in_array($key, (array) ($p['keys'] ?? []), true)) {
                    $app->container->get('feeds')->applySectionSwitch($key);
                }
            }
        });
    }

    public function routes(Router $r, App $app): void
    {
        $r->get('/satici-feed/{token}', [FeedController::class, 'show'])->middleware('nosession', 'throttle:30,60');
        $r->group('/satici-paneli/aktarim', ['vendor', 'vendorperm:products'], function (Router $r) {
            $r->get('', [ImportController::class, 'index']);
            $r->post('/yeni', [ImportController::class, 'create'])->middleware('throttle:20,600');
            $r->get('/sablon.xlsx', [ExportController::class, 'template']);
            $r->get('/urunlerim.xlsx', [ExportController::class, 'mine'])->middleware('throttle:10,600');
            $r->get('/{id:int}', [ImportController::class, 'show']);
            $r->post('/{id:int}', [ImportController::class, 'save']);
            $r->post('/{id:int}/dosya', [ImportController::class, 'upload'])->middleware('throttle:20,600');
            $r->post('/{id:int}/yenile', [ImportController::class, 'refresh'])->middleware('throttle:20,600');
            $r->post('/{id:int}/baslat', [ImportController::class, 'run'])->middleware('throttle:20,600');
            $r->post('/{id:int}/sil', [ImportController::class, 'delete']);
            $r->get('/sonuc/{run:int}', [ImportController::class, 'result']);
            $r->post('/sonuc/{run:int}/ilerle', [ImportController::class, 'progress']);
            $r->post('/sonuc/{run:int}/durdur', [ImportController::class, 'cancel']);
            $r->get('/sonuc/{run:int}/hatalar.xlsx', [ImportController::class, 'errors']);
            $r->get('/siteme-cek', [ExportController::class, 'index']);
            $r->post('/siteme-cek', [ExportController::class, 'save'])->middleware('throttle:30,600');
            $r->post('/siteme-cek/{id:int}', [ExportController::class, 'save']);
            $r->post('/siteme-cek/{id:int}/yenile', [ExportController::class, 'renew']);
            $r->post('/siteme-cek/{id:int}/sil', [ExportController::class, 'delete']);
        });
        $r->group('/yonetim/satici-aktarimlari', ['auth', 'perm:feeds.manage'], function (Router $r) {
            $r->get('', [FeedsController::class, 'index'])->name('admin.vendor_feeds');
            $r->post('/{id:int}/durum', [FeedsController::class, 'toggle']);
            $r->post('/{id:int}/baslat', [FeedsController::class, 'start']);
            $r->get('/sonuc/{run:int}', [FeedsController::class, 'result']);
            $r->post('/sonuc/{run:int}/ilerle', [FeedsController::class, 'progress']);
        });
    }

    public function adminMenu(): array
    {
        return [['label' => 'Satıcı aktarımları', 'url' => '/yonetim/satici-aktarimlari', 'icon' => 'upload', 'permission' => 'feeds.manage', 'order' => 22, 'group' => 'Pazaryeri']];
    }
}
