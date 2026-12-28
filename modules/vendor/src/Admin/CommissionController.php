<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Admin;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController;
use Sp\Modules\Vendor\Commission;

/** Yönetim: varsayılan komisyon, kategori bazlı oranlar, kargoya komisyon. Ürüne özel oran ürün düzenleme ekranındadır. */
final class CommissionController extends AdminController
{
    public function index(Request $r): Response
    {
        $catalog = $this->app->container->get('catalog');
        $rules = $this->app->container->get('vendor.commission')->rules();
        $labels = $catalog->categoryOptions();
        $rows = [];
        foreach ($rules as $cid => $rate) {
            $rows[] = ['category_id' => $cid, 'rate' => $rate, 'path' => implode(' › ', array_column($catalog->categoryPath($cid), 'name')) ?: ($labels[$cid] ?? '#' . $cid)];
        }
        usort($rows, fn($a, $b) => strcmp($a['path'], $b['path']));
        return $this->page('vendor::admin/commission', 'Komisyon oranları', [
            'rows' => $rows, 'categories' => $labels, 'default' => Commission::defaultRate(), 'onShipping' => Commission::onShipping(),
            'overrides' => (int) $this->app->db()->value('SELECT COUNT(*) FROM products WHERE commission_rate >= 0'),
            'banned' => array_map(fn($id) => ['id' => $id, 'path' => implode(' › ', array_column($catalog->categoryPath($id), 'name')) ?: '#' . $id], \Sp\Modules\Vendor\Compliance::bannedCategories()),
        ]);
    }

    public function save(Request $r): Response
    {
        $s = $this->app->settings();
        if ($r->input('default_rate') !== null) {
            $d = parse_number($r->str('default_rate'));
            if ($d === null || $d < 0 || $d > 100) {
                return $this->redirect('/yonetim/komisyon', 'Varsayılan oran 0 ile 100 arasında olmalı.', 'error');
            }
            $s->set('vendor.commission_default', (string) $d);
            $s->set('vendor.commission_on_shipping', $r->input('on_shipping') ? '1' : '0');
        }
        if (($cid = $r->int('category_id')) > 0) {
            $rate = parse_number($r->str('rate'));
            if ($rate === null || $rate < 0 || $rate > 100) {
                return $this->redirect('/yonetim/komisyon', 'Kategori oranı 0 ile 100 arasında olmalı.', 'error');
            }
            $this->app->container->get('vendor.commission')->setRule($cid, $rate);
        }
        Activity::log('vendor.commission_saved', 'settings', 0);
        return $this->redirect('/yonetim/komisyon', 'Komisyon oranları kaydedildi. Yeni oranlar bundan sonraki siparişlere uygulanır.');
    }

    public function delete(Request $r): Response
    {
        $this->app->container->get('vendor.commission')->setRule((int) $r->param('category'), null);
        return $this->redirect('/yonetim/komisyon', 'Kategori oranı kaldırıldı; varsayılan ya da üst kategorinin oranı geçerli.');
    }

    /** Kategoriyi satıcı satışına kapatır; alt kategorileri de kapanır, satıcı ürünleri vitrinden çekilir. */
    public function banCategory(Request $r): Response
    {
        $cid = $r->int('category_id');
        if ($cid <= 0 || !isset($this->app->container->get('catalog')->categories()[$cid])) {
            return $this->redirect('/yonetim/komisyon', 'Kategori seçin.', 'error');
        }
        $list = \Sp\Modules\Vendor\Compliance::bannedCategories();
        $list[] = $cid;
        $this->app->settings()->set('vendor.banned_categories', json_encode(array_values(array_unique($list))));
        $this->app->container->get('catalog')->flush();
        \Sp\Core\Support\Activity::log('vendor.category_banned', 'category', $cid);
        return $this->redirect('/yonetim/komisyon', 'Kategori satıcılara kapatıldı; satıcı ürünleri vitrinden çekildi.');
    }

    public function unbanCategory(Request $r): Response
    {
        $cid = (int) $r->param('category');
        $this->app->settings()->set('vendor.banned_categories', json_encode(array_values(array_diff(\Sp\Modules\Vendor\Compliance::bannedCategories(), [$cid]))));
        $this->app->container->get('catalog')->flush();
        \Sp\Core\Support\Activity::log('vendor.category_unbanned', 'category', $cid);
        return $this->redirect('/yonetim/komisyon', 'Kategori satıcılara yeniden açıldı.');
    }
}
