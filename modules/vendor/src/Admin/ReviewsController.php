<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Admin;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\System\AdminController;
use Sp\Modules\Vendor\SellerReviews;

/** Yönetim: satıcı değerlendirmelerini onaylama. */
final class ReviewsController extends AdminController
{
    public function index(Request $r): Response
    {
        $status = isset(SellerReviews::STATUSES[$r->str('durum')]) ? $r->str('durum') : 'pending';
        $page = $this->paginate('SELECT COUNT(*) FROM vendor_reviews WHERE status = ?',
            'SELECT r.*, v.name AS vendor_name, vo.number FROM vendor_reviews r JOIN vendors v ON v.id = r.vendor_id JOIN vendor_orders vo ON vo.id = r.vendor_order_id
             WHERE r.status = ? ORDER BY r.id DESC', [$status], $r->int('sayfa', 1), 30);
        return $this->page('vendor::admin/reviews', 'Satıcı değerlendirmeleri', $page + ['status' => $status]);
    }

    public function update(Request $r): Response
    {
        $this->app->container->get('vendor.reviews')->setStatus((int) $r->param('id'), $r->str('status'));
        $this->app->session()->flash('Değerlendirme güncellendi.', 'success');
        return $this->back($r, '/yonetim/satici-degerlendirmeleri');
    }
}
