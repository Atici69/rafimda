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
            $facts[] = str_replace('.', ',', (string) $rating['avg']) . ' puan (' . $rating['count'] . ' değerlendirme)';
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
            'topHtml' => (!empty($v['vacation_until']) ? '<div class="alert alert-warning">' . e($v['name']) . ' ' . e(date('d.m.Y', strtotime((string) $v['vacation_until']))) . ' tarihine kadar tatilde'
                . ($v['vacation_note'] !== '' ? ': ' . e($v['vacation_note']) : '.') . ' Bu sürede sipariş alınmıyor.</div>' : '') . '<details class="store-identity small"><summary>Satıcı bilgileri</summary>' . $this->app->view()->render('vendor::store/seller-identity', ['v' => $v]) . '</details>',
            'breadcrumbs' => [['label' => 'Mağazalar', 'url' => url('/magaza/' . $v['slug'])], ['label' => (string) $v['name'], 'url' => url('/magaza/' . $v['slug'])]],
            'seo_title' => $v['name'] . ' mağazası · ' . setting('site.name', 'Rafımda'),
            'seo_description' => $v['name'] . ' mağazasının ' . setting('site.name', 'Rafımda') . ' ürünleri.',
        ]);
    }
}
