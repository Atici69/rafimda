<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Controller;
use Sp\Core\Http\Response;
use Sp\Modules\Vendor\VendorAuth;

/** Satıcı paneli sayfalarının temeli: yönetim paneliyle aynı görünüm, satıcıya göre menü. */
abstract class PanelController extends Controller
{
    protected function auth(): VendorAuth
    {
        return $this->app->container->get('vendor.auth');
    }

    protected function vendorId(): int
    {
        return $this->auth()->vendorId();
    }

    /** @return array<string, mixed> */
    protected function vendor(): array
    {
        return (array) $this->auth()->user()['vendor'];
    }

    /** @param array<string, mixed> $data */
    protected function page(string $view, string $title, array $data = []): Response
    {
        $v = $this->app->view();
        $v->resetSections();
        $content = $v->render($view, $data + ['title' => $title, 'vendor' => $this->vendor()]);
        $v->resetSections();
        return Response::html($v->render('vendor::panel/layout', [
            'title' => $title, 'content' => $content, 'menu' => $this->menu(), 'user' => $this->auth()->user(), 'vendor' => $this->vendor(),
            'flash' => $this->app->session()->takeFlash(),
        ]));
    }

    /** @return list<array<string, string>> */
    protected function menu(): array
    {
        $approved = ($this->vendor()['status'] ?? '') === 'approved';
        $items = [['label' => 'Özet', 'url' => '/satici-paneli', 'icon' => 'home']];
        $all = [
            ['label' => 'Ürünler', 'url' => '/satici-paneli/urunler', 'icon' => 'box', 'perm' => 'products', 'approved' => true],
            ['label' => 'Siparişler', 'url' => '/satici-paneli/siparisler', 'icon' => 'cart', 'perm' => 'orders'],
            ['label' => 'İadeler', 'url' => '/satici-paneli/iadeler', 'icon' => 'cart', 'perm' => 'orders'],
            ['label' => 'Mesajlar', 'url' => '/satici-paneli/mesajlar', 'icon' => 'chat', 'perm' => 'orders'],
            ['label' => 'Uyuşmazlıklar', 'url' => '/satici-paneli/uyusmazliklar', 'icon' => 'chat', 'perm' => 'orders'],
            ['label' => 'Finans', 'url' => '/satici-paneli/finans', 'icon' => 'card', 'perm' => 'finance'],
            ['label' => 'Vitrin ve sponsorluk', 'url' => '/satici-paneli/vitrin', 'icon' => 'star', 'approved' => true],
            ['label' => 'Toplu işlemler', 'url' => '/satici-paneli/toplu-islemler', 'icon' => 'box', 'perm' => 'products', 'approved' => true],
            ['label' => 'Müşteri soruları', 'url' => '/satici-paneli/sorular', 'icon' => 'chat', 'perm' => 'products', 'approved' => true],
            ['label' => 'Değerlendirmeler ve puan', 'url' => '/satici-paneli/degerlendirmeler', 'icon' => 'star', 'perm' => 'products', 'approved' => true],
            ['label' => 'Ürün yorumları', 'url' => '/satici-paneli/urun-yorumlari', 'icon' => 'star', 'perm' => 'products', 'approved' => true],
            ['label' => 'Şikâyetler', 'url' => '/satici-paneli/sikayetler', 'icon' => 'box', 'perm' => 'products', 'approved' => true],
            ['label' => 'Mağaza bilgileri', 'url' => '/satici-paneli/magaza', 'icon' => 'store', 'perm' => 'store'],
            ['label' => 'Mağaza tasarımı', 'url' => '/satici-paneli/magaza/tasarim', 'icon' => 'layout', 'perm' => 'store'],
            ['label' => 'Satış raporu', 'url' => '/satici-paneli/raporlar', 'icon' => 'chart', 'perm' => 'finance'],
            ['label' => 'Ürün analizi', 'url' => '/satici-paneli/analiz', 'icon' => 'chart', 'perm' => 'products', 'approved' => true],
            ['label' => 'Belgeler ve markalar', 'url' => '/satici-paneli/belgeler', 'icon' => 'file', 'perm' => 'store'],
            ['label' => 'Davet et, kazan', 'url' => '/satici-paneli/davet', 'icon' => 'users', 'approved' => true],
            ['label' => 'Personel', 'url' => '/satici-paneli/personel', 'icon' => 'users', 'perm' => 'staff', 'approved' => true],
            ['label' => 'Yardım', 'url' => '/satici-paneli/yardim', 'icon' => 'chat'],
        ];
        $all = (array) $this->app->events()->filter('vendor.panel.menu', $all);
        foreach ($all as $i) {
            if ((!isset($i['perm']) || $this->auth()->can($i['perm'])) && (empty($i['approved']) || $approved)) {
                $items[] = $i;
            }
        }
        return $items;
    }

    /** @param array<string, mixed> $vars */
    protected function paginate(string $countSql, string $sql, array $vars, int $page, int $per = 25): array
    {
        $total = (int) $this->app->db()->value($countSql, $vars);
        $page = max(1, $page);
        $rows = $this->app->db()->all($sql . ' LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $vars);
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per))];
    }
}
