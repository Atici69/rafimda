<?php
declare(strict_types=1);

namespace Sp\Modules\Shop\Admin;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController;

final class ReturnsController extends AdminController
{
    public const STATUSES = ['requested' => 'Talep alındı', 'approved' => 'Onaylandı, ürün bekleniyor', 'rejected' => 'Reddedildi',
        'received' => 'Ürün ulaştı', 'refunded' => 'Ücret iade edildi', 'exchanged' => 'Değişim ürünü gönderildi'];

    public function index(Request $r): Response
    {
        $s = $r->str('durum');
        $w = isset(self::STATUSES[$s]) ? 'rr.status = ?' : '1 = 1';
        $vars = isset(self::STATUSES[$s]) ? [$s] : [];
        $page = $this->paginate("SELECT COUNT(*) FROM return_requests rr WHERE $w",
            "SELECT rr.*, o.number, o.track_token, o.customer_name, o.email, oi.name AS item_name, oi.variant_label FROM return_requests rr
             JOIN orders o ON o.id = rr.order_id LEFT JOIN order_items oi ON oi.id = rr.order_item_id WHERE $w ORDER BY rr.id DESC", $vars, $r->int('sayfa', 1), 30);
        return $this->page('shop::admin/returns', 'İade ve değişim talepleri', $page + ['statuses' => self::STATUSES, 'current' => $s]);
    }

    public function update(Request $r): Response
    {
        $err = \Sp\Modules\Shop\Returns::setStatus($this->app, (int) $r->param('id'), $r->str('status'), $r->str('admin_note'), (bool) $r->input('notify'), 'admin',
            $r->str('reject_reason'), $this->app->auth()->id(), $r->post);
        return $this->redirect('/yonetim/iadeler', $err ?? 'Talep güncellendi.', $err ? 'error' : 'success');
    }

    public function photo(Request $r): Response
    {
        $rr = $this->app->db()->first('SELECT * FROM return_requests WHERE id = ?', [(int) $r->param('id')]);
        $list = $rr ? (json_decode((string) (($r->query['kanit'] ?? '') === '1' ? ($rr['seller_photos'] ?? '') : $rr['photos']), true) ?: []) : [];
        $path = \Sp\Modules\Shop\Returns::photoPath($this->app, (string) ($list[(int) $r->param('n')] ?? ''));
        if (!$path) {
            throw new \Sp\Core\Http\HttpException(404);
        }
        return new Response((string) file_get_contents($path), 200, ['Content-Type' => (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path),
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
