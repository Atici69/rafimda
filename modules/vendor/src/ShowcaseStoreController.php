<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Catalog\Catalog;
use Sp\Modules\Storefront\StoreController;

/** Vitrin: sponsorlu karttan tıklama (sayılır, ürüne yönlenir) ve ana sayfa vitrinindeki bütün ürünler sayfası. */
final class ShowcaseStoreController extends StoreController
{
    public function click(Request $r): Response
    {
        $pid = (int) $r->param('product');
        $p = $this->app->db()->first('SELECT id, slug FROM products WHERE id = ? AND active = 1', [$pid]);
        if (!$p) {
            throw new HttpException(404);
        }
        $this->app->container->get('vendor.showcase')->click((int) $r->param('campaign'), $pid);
        return Response::redirect(Catalog::productUrl($p));
    }

    public function all(Request $r): Response
    {
        $ids = array_values(array_unique(array_map(fn($c) => (int) $c['vendor_id'], $this->app->container->get('vendor.showcase')->running())));
        return $this->maintenance() ?? $this->listing($r, ['vendors' => $ids ?: [-1]], 'Öne çıkan mağaza ürünleri', url('/one-cikan-magaza-urunleri'), [
            'intro' => 'Bu sayfadaki ürünler, Rafımda ana sayfa vitrinini kullanan mağazaların ürünleridir (sponsorlu).',
            'noindex' => true,
            'breadcrumbs' => [['label' => 'Öne çıkan mağaza ürünleri', 'url' => url('/one-cikan-magaza-urunleri')]],
        ]);
    }
}
