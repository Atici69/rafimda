<?php
declare(strict_types=1);

namespace Sp\Modules\Marketing;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Http\Controller;

final class StoreController extends Controller
{
    public function coupon(Request $r): Response
    {
        $cart = $this->app->container->get('cart');
        if ($r->input('remove')) {
            $cart->set('coupon_code', '');
            return $this->redirect('/sepet', 'Kupon kaldırıldı.');
        }
        $cp = $this->app->container->get('coupons');
        $code = Coupons::normalize($r->str('code'));
        $t = $cart->totals();
        $res = $cp->evaluate($cp->find($code), $cart->items(), (float) $t['subtotal'], $this->app->container->get('customers')->current(), (string) ($cart->row()['email'] ?? ''));
        if (!$res['ok']) {
            return $this->redirect('/sepet', $res['message'], 'error');
        }
        $cart->set('coupon_code', $code);
        return $this->redirect('/sepet', $res['free_shipping'] ? 'Kupon uygulandı: kargo ücretsiz.' : 'Kupon uygulandı: ' . money($res['amount']) . ' indirim.');
    }

    public function review(Request $r): Response
    {
        $id = (int) $r->param('id');
        $p = $this->app->container->get('catalog')->find($id);
        if (!$p || !$p['active']) {
            return $this->redirect('/', 'Ürün bulunamadı.', 'error');
        }
        $back = \Sp\Modules\Catalog\Catalog::productUrl($p) . '#degerlendirmeler';
        if ($r->str('website') !== '') {   // bot tuzağı
            return $this->redirectTo($back);
        }
        $photos = $r->files['photos'] ?? [];
        // çoklu dosya alanı (photos[]) PHP'de alan alan gelir: dosya listesine çevir
        if (isset($photos['name']) && is_array($photos['name'])) {
            $list = [];
            foreach (array_keys($photos['name']) as $i) {
                $list[] = ['name' => $photos['name'][$i], 'type' => $photos['type'][$i] ?? '', 'tmp_name' => $photos['tmp_name'][$i] ?? '', 'error' => $photos['error'][$i] ?? UPLOAD_ERR_NO_FILE, 'size' => $photos['size'][$i] ?? 0];
            }
            $photos = $list;
        } elseif (isset($photos['tmp_name'])) {
            $photos = [$photos];
        }
        $err = $this->app->container->get('reviews')->add($id, $this->app->container->get('customers')->current(), $r->post, (string) ($r->server['REMOTE_ADDR'] ?? ''), $photos);
        $this->app->session()->flash($err ?? 'Teşekkürler! Yorumunuz kontrol edildikten sonra yayınlanacak.', $err ? 'error' : 'success');
        return $this->redirectTo($back);
    }

    /** Ziyaretçiyi ayırt eden anahtar: üye no ya da oturum; kişisel veri tutulmaz. */
    private function voter(): string
    {
        $c = $this->app->container->get('customers')->current();
        return $c ? 'c' . (int) $c['id'] : 's' . substr(hash('sha256', $this->app->session()->csrfToken()), 0, 40);
    }

    public function helpful(Request $r): Response
    {
        $id = (int) $r->param('id');
        $ok = $this->app->container->get('reviews')->helpful($id, $this->voter());
        $n = (int) $this->app->db()->value('SELECT helpful_count FROM product_reviews WHERE id = ?', [$id]);
        if (str_contains((string) ($r->server['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            return Response::json(['ok' => $ok, 'count' => $n]);
        }
        $pid = (int) $this->app->db()->value('SELECT product_id FROM product_reviews WHERE id = ?', [$id]);
        $p = $pid ? $this->app->container->get('catalog')->find($pid) : null;
        $this->app->session()->flash($ok ? 'Teşekkürler, oyunuz sayıldı.' : 'Bu yoruma daha önce oy verdiniz.', 'info');
        return $this->redirectTo($p ? \Sp\Modules\Catalog\Catalog::productUrl($p) . '#degerlendirmeler' : '/');
    }

    public function summaryVote(Request $r): Response
    {
        $id = (int) $r->param('id');
        $ok = $this->app->container->get('review_summaries')->vote($id, $this->voter(), $r->str('oy') === 'evet');
        if (str_contains((string) ($r->server['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            return Response::json(['ok' => $ok]);
        }
        $p = $this->app->container->get('catalog')->find($id);
        $this->app->session()->flash('Geri bildiriminiz için teşekkürler.', 'info');
        return $this->redirectTo($p ? \Sp\Modules\Catalog\Catalog::productUrl($p) . '#degerlendirmeler' : '/');
    }

    public function reportReview(Request $r): Response
    {
        $rv = $this->app->db()->first('SELECT product_id FROM product_reviews WHERE id = ?', [(int) $r->param('id')]);
        $p = $rv ? $this->app->container->get('catalog')->find((int) $rv['product_id']) : null;
        if (!$p) {
            return $this->redirect('/', 'Yorum bulunamadı.', 'error');
        }
        $c = $this->app->container->get('customers')->current();
        $reporter = $c ? 'c' . $c['id'] : 'ip' . substr(hash('sha256', (string) ($r->server['REMOTE_ADDR'] ?? '') . '|' . (string) $this->app->config->get('app.key', '')), 0, 40);
        $err = $this->app->container->get('reviews')->report((int) $r->param('id'), $reporter, $r->str('reason'));
        $this->app->session()->flash($err ?? 'Teşekkürler, bildiriminizi inceleyeceğiz.', $err ? 'error' : 'success');
        return $this->redirectTo(\Sp\Modules\Catalog\Catalog::productUrl($p) . '#degerlendirmeler');
    }

    public function alert(Request $r): Response
    {
        $id = (int) $r->param('id');
        $p = $this->app->container->get('catalog')->find($id);
        if (!$p) {
            return $this->redirect('/', 'Ürün bulunamadı.', 'error');
        }
        $type = $r->str('type') === 'price' ? 'price' : 'stock';
        $err = $r->str('website') !== '' ? null : $this->app->container->get('alerts')->subscribe($id, $r->str('email'), $type);
        $msg = $err ?? ($type === 'stock' ? 'Ürün stoğa girince size e-posta göndereceğiz.' : 'Fiyatı düşünce size e-posta göndereceğiz.');
        if ($r->wantsJson()) {
            return Response::json(['ok' => $err === null, 'message' => $msg], $err ? 422 : 200);
        }
        $this->app->session()->flash($msg, $err ? 'error' : 'success');
        return $this->redirectTo(\Sp\Modules\Catalog\Catalog::productUrl($p));
    }

    public function unsubscribe(Request $r): Response
    {
        $this->app->container->get('alerts')->unsubscribe((string) $r->param('token'));
        return $this->redirect('/', 'Alarm iptal edildi.');
    }

    /** Kampanya iletisinden çıkış: önce onay sayfası (bağlantı önizleyicileri izni yanlışlıkla kapatmasın). */
    public function optOut(Request $r): Response
    {
        $t = $this->app->container->get('consents')->readToken((string) $r->param('token'));
        return $this->view('marketing-optout', ['title' => 'Kampanya iletileri', 'canonical' => url('/'), 'noindex' => true, 'valid' => $t !== null,
            'channel' => $t ? (Consents::CHANNELS[$t[0]] ?? $t[0]) : '', 'recipient' => $t ? self::mask($t[1]) : '', 'token' => (string) $r->param('token'), 'done' => false]);
    }

    public function optOutConfirm(Request $r): Response
    {
        $cs = $this->app->container->get('consents');
        $t = $cs->readToken((string) $r->param('token'));
        if ($t) {
            $cs->record($t[0], $t[1], false, 'iptal', $r->ip());
        }
        return $this->view('marketing-optout', ['title' => 'Kampanya iletileri', 'canonical' => url('/'), 'noindex' => true, 'valid' => $t !== null,
            'channel' => $t ? (Consents::CHANNELS[$t[0]] ?? $t[0]) : '', 'recipient' => $t ? self::mask($t[1]) : '', 'token' => '', 'done' => true]);
    }

    private static function mask(string $v): string
    {
        if (str_contains($v, '@')) {
            [$u, $d] = explode('@', $v, 2);
            return mb_substr($u, 0, 2) . str_repeat('*', max(1, mb_strlen($u) - 2)) . '@' . $d;
        }
        return substr($v, 0, 5) . '*****' . substr($v, -2);
    }

    private function redirectTo(string $absolute): Response
    {
        return new Response('', 302, ['Location' => $absolute]);
    }
}
