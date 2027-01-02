<?php
declare(strict_types=1);

namespace Sp\Modules\Catalog;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController;

/**
 * Katalog › Ürünleri toplu sil: kategori seçilir (ya da hepsi), silinecek ürün sayısı ve satıcılara göre dağılımı gösterilir,
 * "SİL" yazılınca ürünler parça parça, fotoğraf ve ayrıntılarıyla kalıcı silinir.
 */
final class PurgeController extends AdminController
{
    public const WORD = 'SİL';

    public function index(Request $r): Response
    {
        $purge = $this->app->container->get('catalog.purge');
        $cats = $this->cats($r->input('k', []));
        $all = (bool) $r->input('hepsi', '');
        $chosen = $all || $cats;
        return $this->page('catalog::admin/purge', 'Ürünleri toplu sil', [
            'tree' => $this->tree(), 'cats' => $cats, 'all' => $all, 'total' => $purge->count([]),
            'count' => $chosen ? $purge->count($all ? [] : $cats) : 0,
            'vendors' => $chosen ? $purge->byVendor($all ? [] : $cats) : [],
            'sample' => $chosen ? $purge->sample($all ? [] : $cats) : [],
            'names' => array_map(fn($c) => implode(' › ', array_column($this->app->container->get('catalog')->categoryPath($c), 'name')), $cats),
        ]);
    }

    /** Bir tur siler. JSON isteğe ilerleme döner; JavaScript yoksa sayfaya geri yönlendirir ("Devam et"). */
    public function run(Request $r): Response
    {
        $all = (bool) $r->input('hepsi', '');
        $cats = $this->cats($r->input('k', []));
        $back = '/yonetim/urunleri-toplu-sil?' . http_build_query(array_filter(['hepsi' => $all ? '1' : '', 'k' => $cats]));
        if (!$all && !$cats) {
            return $this->answer($r, $back, false, 'Önce kategori seçin ya da "Bütün ürünler"i işaretleyin.', 0, 0);
        }
        // "SİL" (Türkçe klavye) ya da "SIL" kabul edilir
        if (!in_array(tr_lower(trim((string) $r->input('onay', ''))), ['sil', 'sıl'], true)) {
            return $this->answer($r, $back, false, 'Silmek için kutuya ' . self::WORD . ' yazın.', 0, 0);
        }
        $res = $this->app->container->get('catalog.purge')->step($all ? [] : $cats);
        if ($res['deleted'] > 0) {
            Activity::log('catalog.purge', 'product', 0, ['deleted' => $res['deleted'], 'remaining' => $res['remaining'], 'categories' => $all ? 'hepsi' : $cats]);
        }
        $msg = $res['remaining'] > 0 ? "{$res['deleted']} ürün silindi, {$res['remaining']} ürün kaldı." : "{$res['deleted']} ürün silindi. Seçilen ürünlerin hepsi silindi.";
        return $this->answer($r, $back, true, $msg, $res['deleted'], $res['remaining']);
    }

    private function answer(Request $r, string $back, bool $ok, string $msg, int $deleted, int $remaining): Response
    {
        if ($r->wantsJson()) {
            return Response::json(['ok' => $ok, 'message' => $msg, 'deleted' => $deleted, 'remaining' => $remaining], $ok ? 200 : 422);
        }
        return $this->redirect($back . ($ok && $remaining > 0 ? '&devam=1' : ''), $msg, $ok ? 'success' : 'error');
    }

    /** @return list<int> */
    private function cats(mixed $in): array
    {
        $out = [];
        foreach ((array) $in as $c) {
            if ((int) $c > 0) {
                $out[] = (int) $c;
            }
        }
        return array_values(array_unique($out));
    }

    /**
     * Ürünü olan kategoriler, ağaç sırasıyla: [id, ad, derinlik, ürün sayısı (alt kategoriler dahil)].
     * @return list<array{id: int, name: string, depth: int, n: int}>
     */
    private function tree(): array
    {
        $cat = $this->app->container->get('catalog');
        $all = $cat->categories();
        $direct = [];
        foreach ($this->app->db()->all('SELECT category_id, COUNT(*) AS n FROM products WHERE category_id > 0 GROUP BY category_id') as $row) {
            $direct[(int) $row['category_id']] = (int) $row['n'];
        }
        $sum = [];
        foreach ($direct as $cid => $n) {
            $guard = 0;
            for ($c = $cid; $c && isset($all[$c]) && $guard++ < 20; $c = (int) $all[$c]['parent_id']) {
                $sum[$c] = ($sum[$c] ?? 0) + $n;
            }
        }
        $children = [];
        foreach ($all as $c) {
            if (isset($sum[(int) $c['id']])) {
                $children[(int) $c['parent_id']][] = $c;
            }
        }
        $out = [];
        $walk = function (int $parent, int $depth) use (&$walk, &$out, $children, $sum) {
            $list = $children[$parent] ?? [];
            usort($list, fn($a, $b) => strcmp((string) $a['name'], (string) $b['name']));
            foreach ($list as $c) {
                $out[] = ['id' => (int) $c['id'], 'name' => (string) $c['name'], 'depth' => $depth, 'n' => $sum[(int) $c['id']]];
                $walk((int) $c['id'], $depth + 1);
            }
        };
        $walk(0, 0);
        return $out;
    }
}
