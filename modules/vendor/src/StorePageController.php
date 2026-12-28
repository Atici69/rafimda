<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Storefront\StoreController;

/** Satıcının mağaza sayfası: /magaza/{slug} */
final class StorePageController extends StoreController
{
    public function index(Request $r): Response
    {
        $q = mb_substr(trim($r->str('q')), 0, 60);
        return $this->maintenance() ?? $this->view('stores', ['stores' => (new StoreQuery($this->app))->stores(300, false, $q), 'q' => $q,
            'title' => 'Mağazalar', 'canonical' => url('/magazalar')]);
    }

    public function show(Request $r): Response
    {
        $v = $this->app->container->get('vendors')->findBySlug($r->param('slug'));
        if (!Vendors::visible($v)) {
            throw new HttpException(404);
        }
        $q = new StoreQuery($this->app);
        $rating = $q->rating((int) $v['id']);
        $facts = [];
        if ($rating['count'] > 0) {
            $facts[] = 'Müşteri puanı ' . str_replace('.', ',', (string) $rating['avg']) . ' / 5 (' . $rating['count'] . ' değerlendirme)';
        }
        if ($v['city'] !== '') {
            $facts[] = $v['city'];
        }
        if ($v['approved_at']) {
            $facts[] = date('Y', strtotime((string) $v['approved_at'])) . ' yılından beri Rafımda\'da';
        }
        $intro = trim((string) $v['about']);
        $intro = ($facts ? implode(' · ', $facts) : '') . ($intro !== '' ? ($facts ? ' — ' : '') . $intro : '');
        return $this->listing($r, ['vendor' => (int) $v['id']], (string) $v['name'], url('/magaza/' . $v['slug']), [
            'intro' => mb_substr($intro, 0, 600),
            'topHtml' => $this->app->view()->render('vendor::store/store-trust', ['v' => $v, 'summary' => $rating,
                'reviews' => $this->app->container->get('vendor.reviews')->latest((int) $v['id'], 10),
                'following' => $this->app->container->get('vendor.followers')->follows((int) $v['id'], (int) ($this->app->container->get('customers')->current()['id'] ?? 0))])
                . (!empty($v['vacation_until']) ? '<div class="alert alert-warning">' . e($v['name']) . ' ' . e(date('d.m.Y', strtotime((string) $v['vacation_until']))) . ' tarihine kadar tatilde'
                . ($v['vacation_note'] !== '' ? ': ' . e($v['vacation_note']) : '.') . ' Bu sürede sipariş alınmıyor.</div>' : '') . '<details class="store-identity small"><summary>Satıcı bilgileri</summary>' . $this->app->view()->render('vendor::store/seller-identity', ['v' => $v]) . '</details>',
            'breadcrumbs' => [['label' => 'Mağazalar', 'url' => url('/magaza/' . $v['slug'])], ['label' => (string) $v['name'], 'url' => url('/magaza/' . $v['slug'])]],
            'seo_title' => $v['name'] . ' mağazası · ' . setting('site.name', 'Rafımda'),
            'seo_description' => $v['name'] . ' mağazasının ' . setting('site.name', 'Rafımda') . ' ürünleri.',
        ]);
    }
}
