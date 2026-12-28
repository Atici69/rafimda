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
        if (in_array($status, ['pending', 'rejected', 'approved', 'locked'], true)) {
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
        return $this->page('vendor::admin/products', 'Satıcı ürünleri', $page + ['status' => $status, 'categories' => $cat, 'vendorId' => $vid,
            'appealCount' => (int) $this->app->db()->value("SELECT COUNT(*) FROM product_appeals WHERE status = 'pending'"),
            'waiting' => $this->app->db()->all("SELECT v.id, v.name, COUNT(*) AS n FROM products p JOIN vendors v ON v.id = p.vendor_id WHERE p.approval_status = 'pending' AND v.is_platform = 0 GROUP BY v.id, v.name ORDER BY n DESC LIMIT 30")]);
    }

    /** Seçilenleri ya da bir satıcının bekleyen bütün ürünlerini tek seferde onaylar (aktarımla gelen çok sayıda ürün için). */
    public function bulk(Request $r): Response
    {
        $db = $this->app->db();
        $vid = $r->int('satici');
        if ($r->str('islem') === 'hepsi' && $vid > 0) {
            $ids = array_column($db->all("SELECT id FROM products WHERE vendor_id = ? AND approval_status = 'pending' ORDER BY id LIMIT 5000", [$vid]), 'id');
        } else {
            $ids = array_slice(array_map('intval', (array) ($r->post['ids'] ?? [])), 0, 500);
        }
        $n = 0;
        foreach ($ids as $id) {
            $n += $this->approveOne((int) $id, true) !== null ? 1 : 0;
        }
        $this->app->container->get('catalog')->flush();
        Activity::log('vendor.products_approved_bulk', 'vendor', $vid, ['count' => $n]);
        $this->app->session()->flash($n ? "$n ürün onaylandı." : 'Onaylanacak ürün seçin.', $n ? 'success' : 'error');
        return $this->back($r, '/yonetim/satici-urunleri');
    }

    /** @return bool|null yayına girdi mi; null: ürün yok ya da onaylanamaz */
    private function approveOne(int $id, bool $onlyPending = false): ?bool
    {
        $db = $this->app->db();
        $p = $db->first('SELECT p.id, p.active, p.approval_status, p.approved_at, p.vendor_archived, p.vacation_hidden, v.status FROM products p JOIN vendors v ON v.id = p.vendor_id WHERE p.id = ?', [$id]);
        if (!$p || in_array($p['approval_status'], ['draft', 'locked'], true) || ($onlyPending && $p['approval_status'] !== 'pending')) {
            return null;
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
        $this->app->events()->dispatch('product.updated', ['id' => $id]);
        $this->app->container->get('vendor.compliance')->record((int) $db->value('SELECT vendor_id FROM products WHERE id = ?', [$id]), 'product', 'approved', '', $id);
        return $live;
    }

    public function approve(Request $r): Response
    {
        $id = (int) $r->param('id');
        $live = $this->approveOne($id);
        if ($live === null) {
            return $this->back($r, '/yonetim/satici-urunleri');
        }
        $this->app->container->get('catalog')->flush();
        Activity::log('vendor.product_approved', 'product', $id);
        $this->app->session()->flash('Ürün onaylandı' . (!$live ? '; mağaza askıda olduğu için açılınca yayına girecek.' : ($this->app->db()->value('SELECT active FROM products WHERE id = ?', [$id]) ? ' ve yayında.' : '.')));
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
        $this->app->container->get('vendor.compliance')->record((int) $db->value('SELECT vendor_id FROM products WHERE id = ?', [$id]), 'product', 'rejected', $reason, $id);
        $this->app->session()->flash('Ürün reddedildi.');
        return $this->back($r, '/yonetim/satici-urunleri');
    }

    /** Onaylı ürünü satıştan kaldırıp kilitler (kural ihlali); satıcı düzenleyemez, kilit açma talebi gönderir. */
    public function lock(Request $r): Response
    {
        $err = $this->app->container->get('vendor.locks')->lock((int) $r->param('id'), $r->str('reason'), (int) $this->app->auth()->id());
        $this->app->session()->flash($err ?? 'Ürün satıştan kaldırıldı ve kilitlendi; satıcıya e-posta gitti.', $err ? 'error' : 'success');
        return $this->back($r, '/yonetim/satici-urunleri');
    }

    public function appeals(Request $r): Response
    {
        $status = in_array($r->str('durum', 'pending'), ['pending', 'accepted', 'rejected'], true) ? $r->str('durum', 'pending') : 'pending';
        $page = $this->paginate('SELECT COUNT(*) FROM product_appeals WHERE status = ?',
            'SELECT a.*, p.name AS product_name, v.name AS vendor_name FROM product_appeals a JOIN products p ON p.id = a.product_id JOIN vendors v ON v.id = a.vendor_id
             WHERE a.status = ? ORDER BY a.id ' . ($status === 'pending' ? 'ASC' : 'DESC'), [$status], $r->int('sayfa', 1), 30);
        return $this->page('vendor::admin/appeals', 'Kilit açma talepleri', $page + ['status' => $status]);
    }

    public function decideAppeal(Request $r): Response
    {
        $err = $this->app->container->get('vendor.locks')->decide((int) $r->param('id'), $r->str('karar') === 'kabul', $r->str('note'), (int) $this->app->auth()->id());
        $this->app->session()->flash($err ?? ($r->str('karar') === 'kabul' ? 'Kilit kaldırıldı, ürün yeniden yayında.' : 'Talep reddedildi; satıcıya gerekçe gönderildi.'), $err ? 'error' : 'success');
        return $this->back($r, '/yonetim/satici-urunleri/talepler');
    }

    public function appealFile(Request $r): Response
    {
        $a = $this->app->container->get('vendor.locks')->find((int) $r->param('id'));
        $path = $a && $a['file_path'] !== '' ? $this->app->container->get('vendors')->privatePath('appeals', (string) $a['file_path']) : null;
        if (!$path) {
            throw new \Sp\Core\Http\HttpException(404);
        }
        return new Response((string) file_get_contents($path), 200, ['Content-Type' => (string) $a['file_mime'], 'Content-Disposition' => 'inline; filename="talep-' . (int) $a['id'] . '"',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
