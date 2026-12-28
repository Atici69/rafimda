<?php
declare(strict_types=1);

namespace Sp\Modules\Shop;

use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Storefront\StoreController;

/** Müşteri listeleri: oluştur, adlandır, paylaş, ürün ekle ve çıkar; paylaşılan liste salt okunur. */
final class ListsController extends StoreController
{
    private function lists(): CustomerLists { return $this->app->container->get('shop.lists'); }

    private function cid(): int
    {
        return $this->app->container->get('customers')->id();
    }

    private function guard(Request $r): ?Response
    {
        if ($m = $this->maintenance()) {
            return $m;
        }
        if ($this->cid()) {
            return null;
        }
        return $r->wantsJson() ? Response::json(['login' => url('/hesabim/giris')], 401)
            : $this->redirect('/hesabim/giris', 'Liste oluşturmak için giriş yapın ya da üye olun.', 'info');
    }

    public function index(Request $r): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        return $this->view('account/lists', ['lists' => $this->lists()->forCustomer($this->cid()), 'title' => 'Listelerim', 'canonical' => url('/hesabim/listelerim'), 'noindex' => true]);
    }

    /** Yeni liste; product_id gelirse ürün de eklenir (ürün sayfasındaki "Listeye ekle"). */
    public function create(Request $r): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        $res = $this->lists()->create($this->cid(), $r->str('name'));
        if (is_string($res)) {
            return $r->wantsJson() ? Response::json(['error' => $res], 422) : $this->goBack($r, '/hesabim/listelerim', $res, 'error');
        }
        $err = ($pid = $r->int('product_id')) > 0 ? $this->lists()->add($this->cid(), $res, $pid) : null;
        if ($r->wantsJson()) {
            return Response::json(['id' => $res, 'error' => $err]);
        }
        return $this->goBack($r, '/hesabim/listelerim/' . $res, $err ?? ($pid > 0 ? 'Liste oluşturuldu ve ürün eklendi.' : 'Liste oluşturuldu.'), $err ? 'error' : 'success');
    }

    public function show(Request $r): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        $l = $this->lists()->own($this->cid(), (int) $r->param('id'));
        if (!$l) {
            return $this->redirect('/hesabim/listelerim', 'Liste bulunamadı.', 'error');
        }
        $ids = $this->lists()->productIds((int) $l['id']);
        return $this->view('account/list', ['list' => $l, 'rows' => $this->ordered($ids), 'shareUrl' => url('/liste/' . $l['share_token']),
            'title' => $l['name'], 'canonical' => url('/hesabim/listelerim/' . $l['id']), 'noindex' => true]);
    }

    public function update(Request $r): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        $id = (int) $r->param('id');
        $err = $this->lists()->update($this->cid(), $id, $r->str('name'), (bool) $r->input('is_public'));
        return $this->redirect('/hesabim/listelerim/' . $id, $err ?? 'Liste kaydedildi.', $err ? 'error' : 'success');
    }

    public function delete(Request $r): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        $this->lists()->delete($this->cid(), (int) $r->param('id'));
        return $this->redirect('/hesabim/listelerim', 'Liste silindi.');
    }

    public function add(Request $r): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        $err = $this->lists()->add($this->cid(), (int) $r->param('id'), $r->int('product_id'));
        if ($r->wantsJson()) {
            return Response::json(['ok' => $err === null, 'error' => $err], $err ? 422 : 200);
        }
        return $this->goBack($r, '/hesabim/listelerim/' . (int) $r->param('id'), $err ?? 'Ürün listeye eklendi.', $err ? 'error' : 'success');
    }

    public function remove(Request $r): Response
    {
        if ($g = $this->guard($r)) {
            return $g;
        }
        $this->lists()->remove($this->cid(), (int) $r->param('id'), (int) $r->param('product'));
        return $this->redirect('/hesabim/listelerim/' . (int) $r->param('id'), 'Ürün listeden çıkarıldı.');
    }

    /** Paylaşılan liste (bağlantıyı bilen görür, arama motorlarına kapalı). */
    public function shared(Request $r): Response
    {
        if ($m = $this->maintenance()) {
            return $m;
        }
        $l = $this->lists()->byToken((string) $r->param('token'));
        if (!$l) {
            throw new HttpException(404);
        }
        return $this->view('account/list-shared', ['list' => $l, 'rows' => $this->ordered($this->lists()->productIds((int) $l['id'])),
            'title' => $l['name'], 'canonical' => url('/liste/' . $l['share_token']), 'noindex' => true]);
    }

    /** @param list<int> $ids @return list<array> yalnızca satıştaki ürünler, listedeki sırayla */
    private function ordered(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $rows = $this->catalog()->query(['ids' => $ids], 1, 300)['rows'];
        $pos = array_flip($ids);
        usort($rows, fn($a, $b) => ($pos[(int) $a['id']] ?? 0) <=> ($pos[(int) $b['id']] ?? 0));
        return $rows;
    }

    private function goBack(Request $r, string $fallback, string $msg, string $type = 'success'): Response
    {
        $this->app->session()->flash($msg, $type);
        return $this->back($r, $fallback);
    }
}
