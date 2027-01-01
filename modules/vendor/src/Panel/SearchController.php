<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\System\PanelSearch;

/**
 * Satıcı paneli araması: menü sayfaları, satıcının kendi ürünleri ve kendi siparişleri (paket no, sipariş no, müşteri adı).
 * Başka satıcının kaydı hiçbir zaman gelmez; ürün ve sipariş grupları personelin yetkisine göre görünür.
 */
final class SearchController extends PanelController
{
    private const PER_GROUP = 6;

    public function index(Request $r): Response
    {
        $q = trim(mb_substr($r->str('q'), 0, 80));
        $groups = mb_strlen($q) >= 2 ? $this->groups($q) : [];
        if ($r->str('json') === '1') {
            return Response::json(['q' => $q, 'groups' => $groups]);
        }
        return $this->page('vendor::panel/search', 'Panelde ara', ['q' => $q, 'groups' => $groups]);
    }

    /** @return list<array{title: string, items: list<array{label: string, note: string, url: string}>}> */
    private function groups(string $q): array
    {
        $words = PanelSearch::words($q);
        $raw = array_slice(PanelSearch::rawWords($q), 0, 4);
        $vid = $this->vendorId();
        $db = $this->app->db();
        $out = [];
        $pages = [];
        foreach ($this->menu() as $it) {
            if (PanelSearch::matches($it['label'], $words)) {
                $pages[] = ['label' => $it['label'], 'note' => 'Satıcı paneli', 'url' => url($it['url'])];
            }
        }
        if ($pages) {
            $out[] = ['title' => 'Sayfalar', 'items' => array_slice($pages, 0, self::PER_GROUP)];
        }
        $where = function (array $cols) use ($raw): array {
            $w = [];
            $p = [];
            foreach ($raw as $i => $word) {
                $or = [];
                foreach ($cols as $j => $c) {
                    $or[] = "LOWER($c) LIKE :w{$i}_{$j}";
                    $p["w{$i}_{$j}"] = PanelSearch::like($word);
                }
                $w[] = '(' . implode(' OR ', $or) . ')';
            }
            return [implode(' AND ', $w) ?: '1=0', $p];
        };
        if ($this->auth()->can('products')) {
            [$w, $p] = $where(['p.name', 'p.sku', 'p.seller_sku', 'p.barcode']);
            $items = [];
            foreach ($db->all("SELECT p.id, p.name, p.seller_sku, p.sku, p.active FROM products p WHERE p.vendor_id = :vid AND $w ORDER BY p.active DESC, p.id DESC LIMIT " . self::PER_GROUP, $p + ['vid' => $vid]) as $row) {
                $items[] = ['label' => (string) $row['name'], 'note' => trim('Stok kodu ' . ($row['seller_sku'] ?: $row['sku']) . ((int) $row['active'] ? '' : ' · Satışta değil')),
                    'url' => url('/satici-paneli/urunler/' . (int) $row['id'])];
            }
            if ($items) {
                $out[] = ['title' => 'Ürünlerim', 'items' => $items];
            }
        }
        if ($this->auth()->can('orders')) {
            [$w, $p] = $where(['vo.number', 'o.number', 'o.customer_name']);
            $items = [];
            foreach ($db->all("SELECT vo.id, vo.number, vo.status, vo.items_total, o.customer_name FROM vendor_orders vo JOIN orders o ON o.id = vo.order_id
                WHERE vo.vendor_id = :vid AND $w ORDER BY vo.id DESC LIMIT " . self::PER_GROUP, $p + ['vid' => $vid]) as $row) {
                $items[] = ['label' => $row['number'] . ' · ' . $row['customer_name'], 'note' => money((float) $row['items_total']),
                    'url' => url('/satici-paneli/siparisler/' . (int) $row['id'])];
            }
            if ($items) {
                $out[] = ['title' => 'Siparişlerim', 'items' => $items];
            }
        }
        return $out;
    }
}
