<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;

/**
 * Satıcı değerlendirmesi: müşteri teslim edilen her paket için satıcıyı bir kez puanlar (1-5) ve yorum yazar.
 * Yorum, ayar açıksa (varsayılan) yönetim onayından sonra mağaza sayfasında görünür; satıcı bir kez cevap yazabilir.
 */
final class SellerReviews
{
    public const STATUSES = ['pending' => 'Onay bekliyor', 'approved' => 'Yayında', 'rejected' => 'Reddedildi'];

    public function __construct(private App $app)
    {
    }

    /** Siparişin değerlendirilebilecek paketleri (teslim edilmiş, henüz değerlendirilmemiş). */
    public function pendingFor(int $orderId): array
    {
        return $this->app->db()->all("SELECT vo.id, vo.number, v.name AS vendor_name FROM vendor_orders vo JOIN vendors v ON v.id = vo.vendor_id
            WHERE vo.order_id = ? AND vo.status = 'delivered' AND NOT EXISTS (SELECT 1 FROM vendor_reviews r WHERE r.vendor_order_id = vo.id) ORDER BY vo.id", [$orderId]);
    }

    public function submit(array $order, int $voId, int $rating, string $comment, string $ip): ?string
    {
        $db = $this->app->db();
        $vo = $db->first('SELECT * FROM vendor_orders WHERE id = ? AND order_id = ?', [$voId, (int) $order['id']]);
        if (!$vo || $vo['status'] !== 'delivered') {
            return 'Satıcıyı paket teslim edildikten sonra değerlendirebilirsiniz.';
        }
        if ($db->value('SELECT id FROM vendor_reviews WHERE vendor_order_id = ?', [$voId])) {
            return 'Bu paketi zaten değerlendirdiniz.';
        }
        if ($rating < 1 || $rating > 5) {
            return '1 ile 5 arasında bir puan seçin.';
        }
        $comment = trim(strip_tags($comment));
        if (mb_strlen($comment) > 1000) {
            return 'Yorum en çok 1000 karakter olabilir.';
        }
        $moderate = setting('vendor.review_moderation', '1') === '1' && $comment !== '';
        $now = $db->now();
        $db->insert('vendor_reviews', ['vendor_order_id' => $voId, 'vendor_id' => (int) $vo['vendor_id'], 'order_id' => (int) $order['id'],
            'customer_id' => (int) $order['customer_id'], 'name' => self::maskName((string) $order['customer_name']), 'rating' => $rating,
            'comment' => $comment, 'status' => $moderate ? 'pending' : 'approved', 'reply' => '', 'ip' => mb_substr($ip, 0, 45),
            'created_at' => $now, 'updated_at' => $now]);
        return null;
    }

    /** "Ayşe Yılmaz" → "Ayşe Y." (mağaza sayfasında tam ad görünmez). */
    public static function maskName(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        if (!$parts || $parts[0] === '') {
            return 'Müşteri';
        }
        $first = array_shift($parts);
        $last = $parts ? mb_strtoupper(mb_substr((string) end($parts), 0, 1)) . '.' : '';
        return trim($first . ' ' . $last);
    }

    public function setStatus(int $id, string $status): void
    {
        if (isset(self::STATUSES[$status])) {
            $this->app->db()->update('vendor_reviews', ['status' => $status, 'updated_at' => $this->app->db()->now()], ['id' => $id]);
        }
    }

    public function reply(int $vendorId, int $id, string $reply): ?string
    {
        $db = $this->app->db();
        $rv = $db->first('SELECT * FROM vendor_reviews WHERE id = ? AND vendor_id = ?', [$id, $vendorId]);
        if (!$rv || $rv['status'] !== 'approved') {
            return 'Değerlendirme bulunamadı.';
        }
        if ($rv['reply'] !== '') {
            return 'Bu değerlendirmeye zaten cevap yazdınız.';
        }
        $reply = trim(strip_tags($reply));
        if (mb_strlen($reply) < 2 || mb_strlen($reply) > 1000) {
            return 'Cevap 2 ile 1000 karakter arasında olmalı.';
        }
        if ($why = SellerQuestions::contactInfo($reply)) {
            return $why;
        }
        $db->update('vendor_reviews', ['reply' => $reply, 'replied_at' => $db->now(), 'updated_at' => $db->now()], ['id' => $id]);
        return null;
    }

    /** @return array{avg: float, count: int} yalnızca yayındaki değerlendirmeler */
    public function summary(int $vendorId): array
    {
        $r = $this->app->db()->first("SELECT COALESCE(AVG(rating), 0) AS a, COUNT(*) AS n FROM vendor_reviews WHERE vendor_id = ? AND status = 'approved'", [$vendorId]);
        return ['avg' => round((float) $r['a'], 1), 'count' => (int) $r['n']];
    }

    public function latest(int $vendorId, int $limit = 10): array
    {
        return $this->app->db()->all("SELECT name, rating, comment, reply, created_at FROM vendor_reviews WHERE vendor_id = ? AND status = 'approved' ORDER BY id DESC LIMIT " . max(1, $limit), [$vendorId]);
    }
}
