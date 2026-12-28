<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Storefront\StoreController;

/** Mağazayı takip etme ve sipariş sayfasından satıcı değerlendirmesi. */
final class TrustController extends StoreController
{
    public function follow(Request $r): Response
    {
        $v = $this->app->container->get('vendors')->findBySlug($r->param('slug'));
        if (!Vendors::visible($v)) {
            throw new HttpException(404);
        }
        $back = '/magaza/' . $v['slug'];
        $ref = (string) ($r->server['HTTP_REFERER'] ?? '');
        if ($r->str('geri') === 'urun' && $ref !== '' && str_starts_with($ref, rtrim(url('/'), '/'))) {
            $back = (string) (parse_url($ref, PHP_URL_PATH) ?: $back);
        }
        $c = $this->app->container->get('customers')->current();
        if (!$c) {
            return $this->redirect('/hesabim/giris?next=' . rawurlencode($back), 'Mağazayı takip etmek için giriş yapın.', 'info');
        }
        $now = $this->app->container->get('vendor.followers')->toggle((int) $v['id'], (int) $c['id']);
        return $this->redirect($back, $now ? $v['name'] . ' mağazasını takip ediyorsunuz.' : 'Takibi bıraktınız.');
    }

    public function review(Request $r): Response
    {
        $o = $this->app->db()->first('SELECT * FROM orders WHERE track_token = ?', [$r->param('token')]);
        if (!$o) {
            throw new HttpException(404);
        }
        $back = '/siparis/' . $o['track_token'];
        $err = $this->app->container->get('vendor.reviews')->submit($o, $r->int('vendor_order_id'), $r->int('rating'), $r->str('comment'), $r->ip());
        if ($err) {
            return $this->redirect($back, $err, 'error');
        }
        return $this->redirect($back, setting('vendor.review_moderation', '1') === '1' && trim($r->str('comment')) !== ''
            ? 'Teşekkürler. Yorumunuz kontrol edildikten sonra mağaza sayfasında görünecek.' : 'Teşekkürler, değerlendirmeniz kaydedildi.');
    }
}
