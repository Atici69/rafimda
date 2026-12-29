<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Admin;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController;
use Sp\Modules\Vendor\Showcase;

/** Yönetim: ücretli vitrin talepleri (onay, ret, havale onayı, iptal ve iade), paketler ve kategori fiyat çarpanları. */
final class ShowcaseController extends AdminController
{
    private const BASE = '/yonetim/ana-sayfa-vitrini';

    private function s(): Showcase
    {
        return $this->app->container->get('vendor.showcase');
    }

    public function index(Request $r): Response
    {
        $this->s()->expire();
        $st = $r->str('durum', 'open');
        $where = match (true) {
            $st === 'open' => "c.status IN ('awaiting_payment','pending')",
            isset(Showcase::STATUSES[$st]) => 'c.status = ?',
            default => '1 = 1',
        };
        $vars = isset(Showcase::STATUSES[$st]) ? [$st] : [];
        $page = $this->paginate("SELECT COUNT(*) FROM showcase_campaigns c WHERE $where",
            "SELECT c.*, v.name AS vendor_name FROM showcase_campaigns c JOIN vendors v ON v.id = c.vendor_id WHERE $where ORDER BY c.id DESC", $vars, $r->int('sayfa', 1), 30);
        $catalog = $this->app->container->get('catalog');
        $rates = $this->app->db()->all('SELECT * FROM showcase_category_rates ORDER BY category_id');
        foreach ($rates as &$x) {
            $x['path'] = implode(' › ', array_column($catalog->categoryPath((int) $x['category_id']), 'name'));
        }
        unset($x);
        $options = [];
        foreach ($catalog->categories() as $c) {
            if ($c['active']) {
                $options[(int) $c['id']] = implode(' › ', array_column($catalog->categoryPath((int) $c['id']), 'name'));
            }
        }
        asort($options);
        return $this->page('vendor::admin/showcase', 'Vitrin ve sponsorluk', $page + [
            'status' => $st, 's' => $this->s(), 'packages' => $this->s()->packages('', false), 'rates' => $rates, 'catOptions' => $options,
            'running' => count($this->s()->running()),
        ]);
    }

    private function done(?string $err, string $ok): Response
    {
        return $this->redirect(self::BASE, $err ?? $ok, $err ? 'error' : 'success');
    }

    private function uid(): int
    {
        return (int) $this->app->auth()->id();
    }

    public function approve(Request $r): Response
    {
        return $this->done($this->s()->approve((int) $r->param('id'), $this->uid()), 'Kampanya onaylandı, satıcıya bildirildi.');
    }

    public function reject(Request $r): Response
    {
        return $this->done($this->s()->reject((int) $r->param('id'), $r->str('reason'), $this->uid()), 'Talep reddedildi; bakiyeden ödenen ücret iade edildi.');
    }

    public function paid(Request $r): Response
    {
        return $this->done($this->s()->markPaid((int) $r->param('id'), $r->str('reference'), $this->uid()), 'Ödeme alındı, kampanya planlandı.');
    }

    public function cancel(Request $r): Response
    {
        $refund = (float) str_replace(',', '.', $r->str('refund', '0'));
        return $this->done($this->s()->cancel((int) $r->param('id'), $refund, $r->str('reason'), $this->uid()), 'Kampanya iptal edildi.');
    }

    public function packages(Request $r): Response
    {
        $db = $this->app->db();
        $clean = function (array $p): ?array {
            $days = (int) ($p['days'] ?? 0);
            $price = (float) str_replace(',', '.', (string) ($p['price'] ?? '0'));
            $name = mb_substr(trim((string) ($p['name'] ?? '')), 0, 120);
            if ($days < 1 || $days > 365 || $price < 0 || $name === '') {
                return null;
            }
            return ['name' => $name, 'days' => $days, 'price' => round($price, 2), 'active' => !empty($p['active']) ? 1 : 0,
                'placement' => ($p['placement'] ?? 'home') === 'category' ? 'category' : 'home'];
        };
        foreach ((array) $r->input('packages', []) as $p) {
            $id = (int) ($p['id'] ?? 0);
            $row = $id ? $db->first('SELECT * FROM showcase_packages WHERE id = ?', [$id]) : null;
            if ($row && ($d = $clean($p + ['placement' => $row['placement']]))) {
                $db->update('showcase_packages', $d + ['updated_at' => $db->now()], ['id' => $id]);
            }
        }
        $new = (array) $r->input('new', []);
        if (trim((string) ($new['name'] ?? '')) !== '' && ($d = $clean($new))) {
            $db->insert('showcase_packages', $d + ['sort' => (int) $db->value('SELECT COALESCE(MAX(sort), 0) + 1 FROM showcase_packages'), 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        }
        Activity::log('vendor.showcase_packages', 'showcase_packages');
        return $this->redirect(self::BASE . '?durum=all', 'Paketler kaydedildi. Satın alınmış kampanyaların fiyatı değişmez.');
    }

    public function rates(Request $r): Response
    {
        $db = $this->app->db();
        foreach ((array) $r->input('rates', []) as $cid => $m) {
            $m = (float) str_replace(',', '.', (string) $m);
            if ($m <= 0) {
                $db->delete('showcase_category_rates', ['category_id' => (int) $cid]);
            } else {
                $db->update('showcase_category_rates', ['multiplier' => round(min($m, 100), 2), 'updated_at' => $db->now()], ['category_id' => (int) $cid]);
            }
        }
        $cid = $r->int('new_category');
        $m = (float) str_replace(',', '.', $r->str('new_multiplier'));
        if ($cid && $m > 0 && isset($this->app->container->get('catalog')->categories()[$cid])) {
            $db->delete('showcase_category_rates', ['category_id' => $cid]);
            $db->insert('showcase_category_rates', ['category_id' => $cid, 'multiplier' => round(min($m, 100), 2), 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        }
        Activity::log('vendor.showcase_rates', 'showcase_category_rates');
        return $this->redirect(self::BASE . '?durum=all', 'Kategori fiyat çarpanları kaydedildi.');
    }
}
