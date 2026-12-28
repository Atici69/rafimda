<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Admin;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController;

/** Yönetim: satıcı ürünlerinin onay kuyruğu. */
final class ProductsController extends AdminController
{
    public function index(Request $r): Response
    {
        $status = $r->str('durum', 'pending');
        $where = ['v.is_platform = 0'];
        $vars = [];
        if (in_array($status, ['pending', 'rejected', 'approved'], true)) {
            $where[] = 'p.approval_status = ?';
            $vars[] = $status;
        }
        if (($vid = $r->int('satici')) > 0) {
            $where[] = 'p.vendor_id = ?';
            $vars[] = $vid;
        }
        $w = implode(' AND ', $where);
        $page = $this->paginate("SELECT COUNT(*) FROM products p JOIN vendors v ON v.id = p.vendor_id WHERE $w",
            "SELECT p.*, v.name AS vendor_name, (SELECT m.path FROM product_images pi JOIN media m ON m.id = pi.media_id WHERE pi.product_id = p.id ORDER BY pi.sort, pi.id LIMIT 1) AS image
             FROM products p JOIN vendors v ON v.id = p.vendor_id WHERE $w ORDER BY p.updated_at DESC", $vars, $r->int('sayfa', 1), 30);
        $cat = $this->app->container->get('catalog')->categories();
        return $this->page('vendor::admin/products', 'Satıcı ürünleri', $page + ['status' => $status, 'categories' => $cat]);
    }

    public function approve(Request $r): Response
    {
        $id = (int) $r->param('id');
        $db = $this->app->db();
        $p = $db->first('SELECT p.id, p.vendor_id, p.active, p.approved_at, p.vendor_archived, p.vacation_hidden, v.status FROM products p JOIN vendors v ON v.id = p.vendor_id WHERE p.id = ?', [$id]);
        if (!$p) {
            return $this->back($r, '/yonetim/satici-urunleri');
        }
        // askıdaki satıcının ürünü onaylanır ama mağaza açılınca yayına girer
        $live = $p['status'] === 'approved';
        // daha önce onaylanmış ürünün düzenlemesi: satıcının açık/kapalı tercihi korunur; arşivdeki ya da tatildeki ürün kapalı kalır
        $active = $p['approved_at'] ? (int) $p['active'] : ($live ? 1 : 0);
        if ($p['vendor_archived'] || $p['vacation_hidden'] || !$live) {
            $active = 0;
        }
        $db->update('products', ['approval_status' => 'approved', 'reject_reason' => '', 'active' => $active, 'vendor_paused' => $live ? 0 : 1, 'approved_at' => $db->now(),
            'updated_at' => $db->now()], ['id' => $id]);
        $this->app->container->get('catalog')->flush();
        $this->app->events()->dispatch('product.updated', ['id' => $id]);
        Activity::log('vendor.product_approved', 'product', $id);
        $this->app->session()->flash('Ürün onaylandı' . (!$live ? '; mağaza askıda olduğu için açılınca yayına girecek.' : ($active ? ' ve yayında.' : '.')));
        return $this->back($r, '/yonetim/satici-urunleri');
    }

    public function reject(Request $r): Response
    {
        $id = (int) $r->param('id');
        $reason = mb_substr(trim($r->str('reason')), 0, 255);
        if ($reason === '') {
            $this->app->session()->flash('Ret sebebini yazın; satıcı panelinde görünür.', 'error');
            return $this->back($r, '/yonetim/satici-urunleri');
        }
        $db = $this->app->db();
        $db->update('products', ['approval_status' => 'rejected', 'reject_reason' => $reason, 'active' => 0, 'updated_at' => $db->now()], ['id' => $id]);
        $this->app->container->get('catalog')->flush();
        Activity::log('vendor.product_rejected', 'product', $id, ['reason' => $reason]);
        $this->app->session()->flash('Ürün reddedildi.');
        return $this->back($r, '/yonetim/satici-urunleri');
    }
}
