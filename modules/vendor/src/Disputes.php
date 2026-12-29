<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;
use Sp\Core\Support\Activity;
use Sp\Modules\Shop\Returns;

/**
 * Uyuşmazlık (Rafımda hakemliği). Satıcı bir iade ya da değişim talebini reddederse müşteri, ret tarihinden itibaren belirli bir süre
 * (Ayarlar › Pazaryeri, varsayılan 14 gün) içinde Rafımda'ya itiraz edebilir. Satıcı kendi açıklamasını yazar, yönetim iki tarafı ve
 * talepteki fotoğrafları görüp karar verir: müşteri haklıysa talep onaylanır ve iade/değişim süreci kaldığı yerden devam eder,
 * satıcı haklıysa ret geçerli kalır. Her talebe bir itiraz açılır; karar müşteriye ve satıcıya bildirilir.
 */
final class Disputes
{
    public const STATUSES = ['open' => 'İnceleniyor', 'resolved_customer' => 'Müşteri haklı bulundu', 'resolved_seller' => 'Satıcı haklı bulundu'];

    public function __construct(private App $app)
    {
    }

    public static function days(): int
    {
        return max(1, (int) setting('vendor.dispute_days', '14'));
    }

    /**
     * Siparişteki satıcının reddettiği talepler ve varsa itirazları (müşterinin sipariş sayfası).
     * @return list<array<string, mixed>>
     */
    public function forOrder(int $orderId): array
    {
        $rows = $this->app->db()->all("SELECT rr.id, rr.type, rr.reject_reason, rr.decided_at, rr.decided_by, rr.status AS rr_status, oi.name AS item_name, oi.vendor_id,
                d.id AS dispute_id, d.status AS dispute_status, d.decision_note
            FROM return_requests rr JOIN order_items oi ON oi.id = rr.order_item_id JOIN vendors v ON v.id = oi.vendor_id
            LEFT JOIN disputes d ON d.return_request_id = rr.id
            WHERE rr.order_id = ? AND v.is_platform = 0 AND (rr.status = 'rejected' OR d.id IS NOT NULL) ORDER BY rr.id", [$orderId]);
        foreach ($rows as &$r) {
            $r['can_appeal'] = !$r['dispute_id'] && $r['rr_status'] === 'rejected' && $r['decided_by'] === 'seller' && $this->inWindow((string) $r['decided_at']);
        }
        unset($r);
        return $rows;
    }

    private function inWindow(string $decidedAt): bool
    {
        return $decidedAt !== '' && strtotime($decidedAt) >= time() - self::days() * 86400;
    }

    /** Müşteri itirazı. @return string|null hata */
    public function open(int $orderId, int $returnId, string $reason): ?string
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 10) {
            return 'İtirazınızı en az birkaç cümleyle açıklayın.';
        }
        $row = null;
        foreach ($this->forOrder($orderId) as $r) {
            if ((int) $r['id'] === $returnId) {
                $row = $r;
            }
        }
        if (!$row || !$row['can_appeal']) {
            return 'Bu talebe itiraz edilemez.';
        }
        $db = $this->app->db();
        $o = $db->first('SELECT id, number, customer_id FROM orders WHERE id = ?', [$orderId]);
        $id = $db->insert('disputes', ['return_request_id' => $returnId, 'order_id' => $orderId, 'vendor_id' => (int) $row['vendor_id'], 'customer_id' => (int) $o['customer_id'],
            'reason' => mb_substr($reason, 0, 4000), 'seller_reply' => '', 'status' => 'open', 'decision_note' => '', 'decided_by' => 0, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        Activity::log('dispute.opened', 'dispute', $id, ['return' => $returnId]);
        $v = $db->first('SELECT email FROM vendors WHERE id = ?', [(int) $row['vendor_id']]);
        $mail = $this->app->container->get('vendor.mail');
        $mail->send((string) ($v['email'] ?? ''), 'İadeyi reddettiğiniz talebe itiraz: ' . $o['number'], 'dispute-seller', ['number' => $o['number'], 'item' => $row['item_name']]);
        if ($admin = setting('mail.admin_to') ?: setting('site.email')) {
            $mail->send((string) $admin, 'Yeni uyuşmazlık: ' . $o['number'], 'dispute-admin', ['number' => $o['number'], 'item' => $row['item_name'], 'id' => $id]);
        }
        return null;
    }

    /** @return array<string, mixed>|null ayrıntılı kayıt; $vendorId verilirse yalnızca o satıcının */
    public function find(int $id, int $vendorId = 0): ?array
    {
        $d = $this->app->db()->first('SELECT d.*, o.number, o.track_token, o.email AS customer_email, o.customer_name, oi.name AS item_name, rr.reason AS rr_reason, rr.customer_note,
                rr.reject_reason, rr.photos, rr.type AS rr_type, rr.status AS rr_status, v.name AS vendor_name, v.email AS vendor_email
            FROM disputes d JOIN orders o ON o.id = d.order_id JOIN return_requests rr ON rr.id = d.return_request_id JOIN order_items oi ON oi.id = rr.order_item_id
            JOIN vendors v ON v.id = d.vendor_id WHERE d.id = ?', [$id]);
        return $d && ($vendorId === 0 || (int) $d['vendor_id'] === $vendorId) ? $d : null;
    }

    public function reply(int $id, int $vendorId, string $text): ?string
    {
        $d = $this->find($id, $vendorId);
        if (!$d || $d['status'] !== 'open') {
            return 'Uyuşmazlık bulunamadı ya da karara bağlandı.';
        }
        if (mb_strlen(trim($text)) < 10) {
            return 'Açıklamanızı birkaç cümleyle yazın.';
        }
        $db = $this->app->db();
        $db->update('disputes', ['seller_reply' => mb_substr(trim($text), 0, 4000), 'replied_at' => $db->now(), 'updated_at' => $db->now()], ['id' => $id]);
        return null;
    }

    /** Yönetim kararı: customer | seller. */
    public function decide(int $id, string $decision, string $note, int $userId): ?string
    {
        $d = $this->find($id);
        if (!$d || $d['status'] !== 'open') {
            return 'Uyuşmazlık bulunamadı ya da zaten karara bağlandı.';
        }
        if (!in_array($decision, ['customer', 'seller'], true) || mb_strlen(trim($note)) < 5) {
            return 'Kararı seçin ve gerekçesini yazın.';
        }
        $db = $this->app->db();
        if ($decision === 'customer') {
            $err = Returns::setStatus($this->app, (int) $d['return_request_id'], 'approved', 'Rafımda itirazı inceledi ve talebi onayladı: ' . trim($note), true, 'admin', '', $userId);
            if ($err) {
                return $err;
            }
        }
        $db->update('disputes', ['status' => $decision === 'customer' ? 'resolved_customer' : 'resolved_seller', 'decision_note' => mb_substr(trim($note), 0, 2000),
            'decided_by' => $userId, 'decided_at' => $db->now(), 'updated_at' => $db->now()], ['id' => $id]);
        Activity::log('dispute.decided', 'dispute', $id, ['decision' => $decision]);
        $label = self::STATUSES[$decision === 'customer' ? 'resolved_customer' : 'resolved_seller'];
        $this->app->container->get('vendor.mail')->send((string) $d['vendor_email'], 'Uyuşmazlık kararı: ' . $d['number'], 'dispute-result', ['number' => $d['number'], 'item' => $d['item_name'], 'label' => $label, 'note' => trim($note)]);
        $this->app->container->get('vendor.mail')->send((string) $d['customer_email'], 'İtirazınız sonuçlandı: ' . $d['number'], 'dispute-result', ['number' => $d['number'], 'item' => $d['item_name'], 'label' => $label, 'note' => trim($note)]);
        return null;
    }
}
