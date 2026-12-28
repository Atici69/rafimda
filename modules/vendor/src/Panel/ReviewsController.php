<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/** Satıcı: mağaza değerlendirmeleri, satıcı puanı ve takipçi sayısı. */
final class ReviewsController extends PanelController
{
    public function index(Request $r): Response
    {
        $vid = $this->vendorId();
        $rows = $this->app->db()->all("SELECT r.id, r.name, r.rating, r.comment, r.reply, r.created_at, vo.number FROM vendor_reviews r
            JOIN vendor_orders vo ON vo.id = r.vendor_order_id WHERE r.vendor_id = ? AND r.status = 'approved' ORDER BY r.id DESC LIMIT 200", [$vid]);
        $score = $this->app->container->get('vendor.scores')->compute($vid);
        return $this->page('vendor::panel/reviews', 'Değerlendirmeler ve puan', ['rows' => $rows, 'score' => $score,
            'summary' => $this->app->container->get('vendor.reviews')->summary($vid), 'followers' => (int) ($this->vendor()['follower_count'] ?? 0)]);
    }

    public function reply(Request $r): Response
    {
        $err = $this->app->container->get('vendor.reviews')->reply($this->vendorId(), (int) $r->param('id'), $r->str('reply'));
        return $this->redirect('/satici-paneli/degerlendirmeler', $err ?? 'Cevabınız yayınlandı.', $err ? 'error' : 'success');
    }
}
