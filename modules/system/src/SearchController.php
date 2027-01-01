<?php
declare(strict_types=1);

namespace Sp\Modules\System;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/**
 * Yönetim paneli araması (üst çubuktaki kutu, Ctrl+K): menü sayfaları, ayar kutuları, ürünler, siparişler, müşteriler ve satıcılar.
 * Her grup yalnızca kullanıcının yetkisi olan bölümden gelir. ?json=1 ile açılır listede, yoksa tam sayfa olarak döner.
 */
final class SearchController extends AdminController
{
    private const PER_GROUP = 6;

    public function index(Request $r): Response
    {
        $q = trim(mb_substr($r->str('q'), 0, 80));
        $groups = mb_strlen($q) >= 2 ? $this->groups($q) : [];
        if ($r->str('json') === '1') {
            return Response::json(['q' => $q, 'groups' => $groups]);
        }
        return $this->page('system::search', 'Panelde ara', ['q' => $q, 'groups' => $groups]);
    }

    /** @return list<array{title: string, items: list<array{label: string, note: string, url: string}>}> */
    public function groups(string $q): array
    {
        $words = PanelSearch::words($q);
        $out = [];
        $add = function (string $title, array $items) use (&$out) {
            if ($items) {
                $out[] = ['title' => $title, 'items' => array_slice($items, 0, self::PER_GROUP)];
            }
        };

        // menü sayfaları
        $pages = [];
        foreach ($this->menu() as $group => $items) {
            foreach ($items as $it) {
                if (PanelSearch::matches($it['label'] . ' ' . $group, $words)) {
                    $pages[] = ['label' => (string) $it['label'], 'note' => (string) ($group ?: 'Panel'), 'url' => url((string) $it['url'])];
                }
            }
        }
        usort($pages, fn($a, $b) => (int) !PanelSearch::matches($a['label'], $words) <=> (int) !PanelSearch::matches($b['label'], $words));
        $add('Sayfalar', $pages);

        // ayar kutuları: etiket, açıklama ve bölüm adına göre; tıklayınca o kutu vurgulanır
        $auth = $this->app->auth();
        if ($auth->can('system.settings')) {
            $settings = [];
            foreach ((new SettingsController($this->app))->sections() as $s) {
                foreach ($s['fields'] as $f) {
                    if (PanelSearch::matches($f['label'] . ' ' . ($f['help'] ?? '') . ' ' . $s['title'], $words)) {
                        $settings[] = ['label' => (string) $f['label'], 'note' => 'Ayarlar › ' . $s['title'],
                            'url' => url('/yonetim/ayarlar') . '#ayar-' . str_replace('.', '__', (string) $f['key'])];
                    }
                }
            }
            // önce adında tam sözcük olarak geçenler, sonra adında geçenler, en son yalnızca açıklamasında geçenler
            $rank = function (string $label) use ($words): int {
                $tokens = preg_split('/[^\p{L}\p{N}]+/u', PanelSearch::fold($label)) ?: [];
                return !array_diff($words, $tokens) ? 0 : (PanelSearch::matches($label, $words) ? 1 : 2);
            };
            usort($settings, fn($a, $b) => $rank($a['label']) <=> $rank($b['label']));
            $add('Ayarlar', $settings);
        }

        $db = $this->app->db();
        $raw = PanelSearch::rawWords($q);
        $likeAll = function (array $cols) use ($raw): array {
            $where = [];
            $p = [];
            foreach (array_slice($raw, 0, 4) as $i => $w) {
                $or = [];
                foreach ($cols as $j => $c) {
                    $or[] = "LOWER($c) LIKE :w{$i}_{$j}";
                    $p["w{$i}_{$j}"] = PanelSearch::like($w);
                }
                $where[] = '(' . implode(' OR ', $or) . ')';
            }
            return [implode(' AND ', $where) ?: '1=0', $p];
        };

        if ($auth->can('catalog.view') && $db->tableExists('products')) {
            [$w, $p] = $likeAll(['p.name', 'p.sku', 'p.barcode', 'p.model']);
            $items = [];
            foreach ($db->all("SELECT p.id, p.name, p.sku, p.active FROM products p WHERE $w ORDER BY p.active DESC, p.id DESC LIMIT " . self::PER_GROUP, $p) as $row) {
                $items[] = ['label' => (string) $row['name'], 'note' => trim(($row['sku'] ? 'Stok kodu ' . $row['sku'] : '') . ((int) $row['active'] ? '' : ' · Satışta değil')),
                    'url' => url('/yonetim/urunler/' . (int) $row['id'])];
            }
            $add('Ürünler', $items);
        }
        if ($auth->can('shop.orders') && $db->tableExists('orders')) {
            [$w, $p] = $likeAll(['o.number', 'o.customer_name', 'o.email']);
            $items = [];
            foreach ($db->all("SELECT o.id, o.number, o.customer_name, o.grand_total, o.created_at FROM orders o WHERE $w ORDER BY o.id DESC LIMIT " . self::PER_GROUP, $p) as $row) {
                $items[] = ['label' => (string) $row['number'] . ' · ' . $row['customer_name'], 'note' => money((float) $row['grand_total']) . ' · ' . date('d.m.Y', strtotime((string) $row['created_at'])),
                    'url' => url('/yonetim/siparisler/' . (int) $row['id'])];
            }
            $add('Siparişler', $items);
        }
        if ($auth->can('shop.customers') && $db->tableExists('customers')) {
            [$w, $p] = $likeAll(["c.first_name || ' ' || c.last_name", 'c.email', 'c.phone']);
            if ($db->driver() === 'mysql') {
                [$w, $p] = $likeAll(["CONCAT(c.first_name, ' ', c.last_name)", 'c.email', 'c.phone']);
            }
            $items = [];
            foreach ($db->all("SELECT c.id, c.first_name, c.last_name, c.email FROM customers c WHERE $w ORDER BY c.id DESC LIMIT " . self::PER_GROUP, $p) as $row) {
                $items[] = ['label' => trim($row['first_name'] . ' ' . $row['last_name']) ?: (string) $row['email'], 'note' => (string) $row['email'],
                    'url' => url('/yonetim/musteriler/' . (int) $row['id'])];
            }
            $add('Müşteriler', $items);
        }
        if ($auth->can('vendor.manage') && $db->tableExists('vendors')) {
            [$w, $p] = $likeAll(['v.name', 'v.legal_name', 'v.email']);
            $items = [];
            foreach ($db->all("SELECT v.id, v.name, v.status FROM vendors v WHERE $w ORDER BY v.id DESC LIMIT " . self::PER_GROUP, $p) as $row) {
                $items[] = ['label' => (string) $row['name'], 'note' => ['approved' => 'Onaylı', 'pending' => 'Başvuru bekliyor', 'rejected' => 'Reddedildi', 'suspended' => 'Askıda'][$row['status']] ?? (string) $row['status'],
                    'url' => url('/yonetim/saticilar/' . (int) $row['id'])];
            }
            $add('Satıcılar', $items);
        }
        return (array) $this->app->events()->filter('admin.search.groups', $out, ['q' => $q, 'words' => $words]);
    }
}
