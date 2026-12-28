<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Shop\Admin\ReturnsController as ShopReturns;
use Sp\Modules\Shop\Returns;
use Sp\Modules\Vendor\Split;

/** Satıcı paneli: satıcının ürünleri için gelen iade ve değişim talepleri. */
final class ReturnsController extends PanelController
{
    public const REJECT_REASONS = ['Ürün kullanılmış ya da zarar görmüş', 'Ürün eksik ya da farklı geldi', 'İade süresi geçmiş', 'Hijyen ürünü, ambalajı açılmış', 'Diğer'];

    /** @return array<string, mixed>|null yalnızca satıcının kalemi */
    private function own(int $id): ?array
    {
        return $this->app->db()->first('SELECT rr.*, o.number, o.customer_name, oi.name AS item_name, oi.variant_label, oi.unit_price, oi.vendor_order_id FROM return_requests rr
            JOIN orders o ON o.id = rr.order_id JOIN order_items oi ON oi.id = rr.order_item_id WHERE rr.id = ? AND oi.vendor_id = ?', [$id, $this->vendorId()]);
    }

    public function index(Request $r): Response
    {
        $s = $r->str('durum', 'requested');
        $where = 'oi.vendor_id = ?' . (isset(ShopReturns::STATUSES[$s]) ? ' AND rr.status = ?' : '');
        $vars = isset(ShopReturns::STATUSES[$s]) ? [$this->vendorId(), $s] : [$this->vendorId()];
        $page = $this->paginate("SELECT COUNT(*) FROM return_requests rr JOIN order_items oi ON oi.id = rr.order_item_id WHERE $where",
            "SELECT rr.*, o.number, o.customer_name, oi.name AS item_name, oi.variant_label FROM return_requests rr JOIN orders o ON o.id = rr.order_id
             JOIN order_items oi ON oi.id = rr.order_item_id WHERE $where ORDER BY rr.id DESC", $vars, $r->int('sayfa', 1), 30);
        return $this->page('vendor::panel/returns', 'İadeler', $page + ['current' => $s, 'autoHours' => self::autoHours()]);
    }

    public static function autoHours(): int
    {
        return max(12, (int) (setting('vendor.return_auto_hours') ?: 48));
    }

    public function update(Request $r): Response
    {
        $rr = $this->own((int) $r->param('id'));
        if (!$rr) {
            return $this->redirect('/satici-paneli/iadeler', 'Talep bulunamadı.', 'error');
        }
        $action = $r->str('action');
        $uid = (int) $this->auth()->user()['id'];
        $note = mb_substr(trim($r->str('note')), 0, 1000);
        if ($action === 'reject' && in_array($rr['status'], ['requested', 'received'], true) && trim($r->str('reason')) !== '') {
            // ret kanıtı: ulaşan ürünü reddederken fotoğraf zorunlu (kullanılmış, hasarlı, eksik parça), talep aşamasında isteğe bağlı
            $ev = Returns::storePhotos($this->app, $r->files['evidence'] ?? []);
            if (is_string($ev)) {
                return $this->redirect('/satici-paneli/iadeler?durum=' . $rr['status'], $ev, 'error');
            }
            if ($rr['status'] === 'received' && !$ev) {
                return $this->redirect('/satici-paneli/iadeler?durum=received', 'Ulaşan ürünü reddetmek için ürünün durumunu gösteren en az bir fotoğraf ekleyin.', 'error');
            }
            if ($ev) {
                $this->app->db()->update('return_requests', ['seller_photos' => json_encode($ev)], ['id' => $rr['id']]);
            }
        }
        $err = match ($action) {
            'approve' => $rr['status'] === 'requested' ? Returns::setStatus($this->app, (int) $rr['id'], 'approved', $this->returnInfo() . ($note !== '' ? "\n" . $note : ''), true, 'seller', '', $uid) : 'Talep zaten yanıtlandı.',
            'reject' => trim($r->str('reason')) === '' ? 'Ret sebebini seçin.' : ($rr['status'] === 'requested' || $rr['status'] === 'received'
                ? Returns::setStatus($this->app, (int) $rr['id'], 'rejected', $note, true, 'seller', trim($r->str('reason') . ($note !== '' ? ': ' . $note : ''), ': '), $uid) : 'Bu talep reddedilemez.'),
            'received' => in_array($rr['status'], ['approved'], true) ? Returns::setStatus($this->app, (int) $rr['id'], 'received', $note, true, 'seller', '', $uid) : 'Önce talebi onaylayın.',
            'complete' => in_array($rr['status'], ['approved', 'received'], true)
                ? Returns::setStatus($this->app, (int) $rr['id'], $rr['type'] === 'exchange' ? 'exchanged' : 'refunded', $note, true, 'seller', '', $uid) : 'Önce ürünün ulaştığını işaretleyin.',
            default => 'Geçersiz işlem.',
        };
        $msg = ['approve' => 'Talep onaylandı; müşteriye iade adresi ve kargo bilgisi gitti.', 'reject' => 'Talep reddedildi, müşteriye sebebi bildirildi.',
            'received' => 'Ürünün ulaştığı kaydedildi.', 'complete' => $rr['type'] === 'exchange' ? 'Değişim tamamlandı.' : 'İade tamamlandı; müşteriye para iadesi başlatıldı ve hakedişinizden düşüldü.'][$action] ?? '';
        return $this->redirect('/satici-paneli/iadeler?durum=' . ($err ? $rr['status'] : ''), $err ?? $msg, $err ? 'error' : 'success');
    }

    /** Müşteriye gidecek iade adresi ve Rafımda kargo anlaşma kodu. */
    private function returnInfo(): string
    {
        $v = $this->vendor();
        $carrier = setting('vendor.cargo_carrier');
        $label = (string) $this->app->events()->filter('shop.carrier_label', $carrier, ['code' => $carrier]);
        $code = Split::cargoCode($carrier);
        $ra = \Sp\Modules\Vendor\Vendors::returnAddress($v);
        return 'İade adresi: ' . $ra['name'] . ', ' . trim($ra['address'] . ' ' . $ra['district'] . '/' . $ra['city']) . ($ra['phone'] !== '' ? ' (' . $ra['phone'] . ')' : '')
            . ($code !== '' ? '. Ürünü ' . ($label ?: 'kargo') . ' şubesine "' . $code . '" anlaşma koduyla ücretsiz gönderebilirsiniz.' : '.');
    }

    public function photo(Request $r): Response
    {
        $rr = $this->own((int) $r->param('id'));
        $list = $rr ? (json_decode((string) ($r->query['kanit'] ?? '') === '1' ? (string) ($rr['seller_photos'] ?? '') : (string) $rr['photos'], true) ?: []) : [];
        $path = Returns::photoPath($this->app, (string) ($list[(int) $r->param('n')] ?? ''));
        if (!$path) {
            throw new HttpException(404);
        }
        return new Response((string) file_get_contents($path), 200, ['Content-Type' => (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path),
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
