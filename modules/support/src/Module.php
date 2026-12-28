<?php
declare(strict_types=1);

namespace Sp\Modules\Support;

use Sp\Core\App;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;
use Sp\Modules\Support\Admin\TicketsController as AdminTickets;
use Sp\Modules\Support\Panel\TicketsController as PanelTickets;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $app->container->set('support', fn() => new Support($app));
        $ev = $app->events();
        $ev->on('vendor.panel.menu', function (array $items) {
            $items[] = ['label' => 'Duyurular', 'url' => '/satici-paneli/duyurular', 'icon' => 'bell'];
            $items[] = ['label' => 'Destek', 'url' => '/satici-paneli/destek', 'icon' => 'chat'];
            return $items;
        });
        $ev->on('vendor.panel.dashboard_alerts', function (array $alerts, array $ctx) use ($app) {
            $vid = (int) ($ctx['vendor']['id'] ?? 0);
            $n = $vid ? $app->container->get('support')->unreadCount($vid) : 0;
            if ($n > 0) {
                $alerts[] = '<div class="alert alert-info">' . $n . ' okunmamış Rafımda duyurusu var. <a href="' . e(url('/satici-paneli/duyurular')) . '">Duyuruları oku</a></div>';
            }
            return $alerts;
        });
        $ev->on('shop.order_page.boxes', function (array $boxes, array $ctx) {
            $boxes[] = '<section class="box"><h2>Yardım</h2><p>Bu siparişle ilgili sorununuz mu var? <a href="' . e(url('/destek?siparis=' . $ctx['order']['track_token']))
                . '" style="color:var(--action);font-weight:600">Destek talebi açın</a>; yanıtımız e-postanıza gelir.</p></section>';
            return $boxes;
        });
        $ev->on('storefront.account_dashboard', function (array $boxes) {
            $boxes[] = '<section class="card"><h2>Destek</h2><p><a href="' . e(url('/hesabim/destek')) . '">Destek taleplerim</a> · <a href="' . e(url('/destek')) . '">Yeni talep aç</a></p></section>';
            return $boxes;
        });
        $ev->on('admin.dashboard.cards', function (array $cards) use ($app) {
            $db = $app->db();
            $open = (int) $db->value("SELECT COUNT(*) FROM support_tickets WHERE status = 'open'");
            $late = (int) $db->value("SELECT COUNT(*) FROM support_tickets WHERE status = 'open' AND first_reply_at IS NULL AND due_at < ?", [$db->now()]);
            if ($open) {
                $cards[] = ['label' => 'Yanıt bekleyen destek talebi', 'value' => (string) $open, 'url' => $late ? '/yonetim/destek?gecikmis=1' : '/yonetim/destek', 'tone' => 'warn',
                    'hint' => $late ? $late . ' talebin yanıt süresi geçti' : '', 'order' => 4];
            }
            return $cards;
        });
        $ev->on('admin.settings.sections', function (array $sections) {
            $sections[] = ['title' => 'Destek', 'fields' => [
                ['key' => 'support.sla_hours', 'label' => 'İlk yanıt hedefi (saat)', 'type' => 'number', 'help' => 'Bu süreyi geçen ve yanıtlanmamış talepler kuyrukta öne çıkar. Varsayılan: 24'],
                ['key' => 'support.email', 'label' => 'Yeni talep bildirim e-postası', 'type' => 'text', 'help' => 'Boş: Ayarlar › Genel\'deki yönetim e-postası'],
            ]];
            return $sections;
        });
    }

    public function routes(Router $r, App $app): void
    {
        $r->get('/destek', [StoreController::class, 'form'])->name('support.form');
        $r->post('/destek', [StoreController::class, 'submit'])->middleware('throttle:5,600');
        $r->get('/destek/{number}/{token}', [StoreController::class, 'show']);
        $r->post('/destek/{number}/{token}', [StoreController::class, 'reply'])->middleware('throttle:20,600');
        $r->get('/destek/{number}/{token}/ek/{m:int}/{n:int}', [StoreController::class, 'attachment']);
        $r->get('/hesabim/destek', [StoreController::class, 'mine']);
        if ($app->container->has('vendor.auth')) {
            $r->group('/satici-paneli/destek', ['vendor'], function (Router $r) {
                $r->get('', [PanelTickets::class, 'index']);
                $r->post('', [PanelTickets::class, 'create'])->middleware('throttle:10,600');
                $r->get('/{id:int}', [PanelTickets::class, 'show']);
                $r->post('/{id:int}', [PanelTickets::class, 'reply'])->middleware('throttle:30,600');
                $r->get('/{id:int}/ek/{m:int}/{n:int}', [PanelTickets::class, 'attachment']);
            });
            $r->get('/satici-paneli/duyurular', [PanelTickets::class, 'announcements'])->middleware('vendor');
        }
        $r->group('/yonetim/destek', ['auth', 'perm:support.manage'], function (Router $r) {
            $r->get('', [AdminTickets::class, 'index'])->name('support.admin');
            $r->get('/{id:int}', [AdminTickets::class, 'show']);
            $r->post('/{id:int}', [AdminTickets::class, 'reply']);
            $r->get('/{id:int}/ek/{m:int}/{n:int}', [AdminTickets::class, 'attachment']);
        });
        $r->group('/yonetim/duyurular', ['auth', 'perm:support.manage'], function (Router $r) {
            $r->get('', [AdminTickets::class, 'announcements']);
            $r->post('', [AdminTickets::class, 'announce']);
        });
    }

    public function adminMenu(): array
    {
        return [
            ['label' => 'Destek talepleri', 'url' => '/yonetim/destek', 'icon' => 'chat', 'permission' => 'support.manage', 'order' => 40, 'group' => 'Müşteri iletişimi'],
            ['label' => 'Satıcı duyuruları', 'url' => '/yonetim/duyurular', 'icon' => 'bell', 'permission' => 'support.manage', 'order' => 27, 'group' => 'Pazaryeri'],
        ];
    }
}
