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
        $q = mb_substr(trim($r->str('q')), 0, 60);
        $tab = in_array($r->str('sekme'), ['urunler', 'firsat'], true) ? $r->str('sekme') : ($q !== '' ? 'urunler' : '');
        $query = new StoreQuery($this->app);
        $rating = $query->rating((int) $v['id']);
        $since = $v['approved_at'] ? date('Y', strtotime((string) $v['approved_at'])) . ' yılından beri Rafımda\'da' : '';
        $following = $this->app->container->get('vendor.followers')->follows((int) $v['id'], (int) ($this->app->container->get('customers')->current()['id'] ?? 0));
        $logo = (int) $v['logo_id'] ? (string) $this->app->db()->value('SELECT path FROM media WHERE id = ?', [$v['logo_id']]) : '';
        $band = $this->app->view()->render('vendor::store/band', ['v' => $v, 'tab' => $tab, 'q' => $q, 'rating' => $rating, 'since' => $since, 'following' => $following,
            'logo' => $logo !== '' ? $this->app->container->get('media')->url($logo, 'thumb') : '', 'colors' => StoreDesign::colors($v)]);
        $details = $this->app->view()->render('vendor::store/store-trust', ['v' => $v, 'summary' => $rating, 'following' => $following, 'hideFollow' => true,
            'reviews' => $this->app->container->get('vendor.reviews')->latest((int) $v['id'], 10)])
            . (!empty($v['vacation_until']) ? '<div class="alert alert-warning">' . e($v['name']) . ' ' . e(date('d.m.Y', strtotime((string) $v['vacation_until']))) . ' tarihine kadar tatilde'
            . ($v['vacation_note'] !== '' ? ': ' . e($v['vacation_note']) : '.') . ' Bu sürede sipariş alınmıyor.</div>' : '')
            . '<details class="store-identity small" id="satici-bilgileri"><summary>Satıcı bilgileri</summary>' . $this->app->view()->render('vendor::store/seller-identity', ['v' => $v]) . '</details>';
        $crumbs = [['label' => 'Mağazalar', 'url' => url('/magazalar')], ['label' => (string) $v['name'], 'url' => url('/magaza/' . $v['slug'])]];
        $seoTitle = $v['name'] . ' mağazası · ' . setting('site.name', 'Rafımda');
        $seoDesc = $v['name'] . ' mağazasının ' . setting('site.name', 'Rafımda') . ' ürünleri.' . (trim((string) $v['about']) !== '' ? ' ' . mb_substr(trim((string) $v['about']), 0, 120) : '');
        if ($tab === '') {
            if ($m = $this->maintenance()) {
                return $m;
            }
            $design = $this->app->container->get('vendor.store_design')->home($v);
            $all = $this->catalog()->query(['vendor' => (int) $v['id'], 'sort' => 'onerilen'], 1, 12);
            return $this->view('store-home', $design + ['v' => $v, 'band' => $band, 'details' => $details, 'more' => $all['rows'], 'total' => (int) $all['total'],
                'title' => $seoTitle, 'description' => $seoDesc, 'canonical' => url('/magaza/' . $v['slug']), 'breadcrumbs' => $crumbs, 'about' => trim((string) $v['about'])]);
        }
        $base = ['vendor' => (int) $v['id']] + ($tab === 'firsat' ? ['discounted' => true] : []) + ($q !== '' ? ['q' => $q] : []);
        $heading = $tab === 'firsat' ? 'Fırsat ürünleri' : ($q !== '' ? '“' . $q . '” için sonuçlar' : 'Tüm ürünler');
        return $this->listing($r, $base, $heading, url('/magaza/' . $v['slug'] . '?sekme=' . $tab), [
            'bandHtml' => $band, 'topHtml' => $details, 'breadcrumbs' => $crumbs, 'noindex' => $tab === 'firsat' || $q !== '',
            'seo_title' => $heading . ' · ' . $seoTitle, 'seo_description' => $seoDesc,
        ]);
    }
}
