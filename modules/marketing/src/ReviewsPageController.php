<?php
declare(strict_types=1);

namespace Sp\Modules\Marketing;

use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Catalog\Catalog;
use Sp\Modules\Storefront\StoreController as BaseStore;

/** Ürünün bütün yorumları: yıldız ve fotoğraf süzgeci, sıralama, sayfalama ve değerlendirme formu. */
final class ReviewsPageController extends BaseStore
{
    public function index(Request $r): Response
    {
        if ($m = $this->maintenance()) {
            return $m;
        }
        $p = $this->catalog()->find((int) $r->param('id'));
        if (!$p || !$p['active']) {
            throw new HttpException(404);
        }
        $rv = $this->app->container->get('reviews');
        $f = ['yildiz' => $r->int('yildiz', 0), 'fotografli' => $r->str('fotografli') === '1', 'sirala' => $r->str('sirala')];
        $page = max(1, $r->int('sayfa', 1));
        $list = $rv->listing((int) $p['id'], $f, 20, ($page - 1) * 20);
        $content = $this->app->view()->render('marketing::store/reviews-page', ['p' => $p, 'list' => $list, 'f' => $f, 'page' => $page,
            'counts' => $rv->counts((int) $p['id']), 'distribution' => $rv->distribution((int) $p['id']),
            'summary' => $this->app->container->get('review_summaries')->forProduct((int) $p['id']),
            'customer' => $this->app->container->get('customers')->current()]);
        return $this->view('module-page', ['content' => $content, 'heading' => $p['name'] . ' değerlendirmeleri',
            'title' => $p['name'] . ' yorumları · ' . setting('site.name', 'Rafımda'), 'description' => $p['name'] . ' için müşteri değerlendirmeleri.',
            'canonical' => url('/urun/' . $p['id'] . '/yorumlar'), 'noindex' => $f['yildiz'] > 0 || $f['fotografli'] || $page > 1,
            'breadcrumbs' => [['label' => (string) $p['name'], 'url' => Catalog::productUrl($p)], ['label' => 'Değerlendirmeler', 'url' => url('/urun/' . $p['id'] . '/yorumlar')]]]);
    }
}
