<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;

/**
 * Müşteri-satıcı mesajlaşması. Her paket (satıcı siparişi) kendi yazışmasıdır; müşteri gizli sipariş bağlantısından, satıcı panelden yazar.
 * Alışveriş Rafımda'da kalsın diye telefon, e-posta ve web adresleri "[gizlendi]" olarak kaydedilir. Yönetim bütün yazışmaları görür.
 */
final class OrderMessages
{
    private const MAX = 2000;

    public function __construct(private App $app)
    {
    }

    public static function mask(string $text): string
    {
        $text = (string) preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/iu', '[gizlendi]', $text);
        $text = (string) preg_replace('~\b(?:https?://|www\.)\S+|\b[\w\-]+\.(?:com|net|org|com\.tr|net\.tr|tr|shop|store|site)\b\S*~iu', '[gizlendi]', $text);
        // 10-13 haneli telefon (boşluk, tire, parantez ve nokta ile yazılmış olsa da)
        $text = (string) preg_replace('/(?:\+?\d[\s\-\.\(\)]*){10,13}/u', '[gizlendi] ', $text);
        return trim((string) preg_replace('/\s{2,}/u', ' ', $text));
    }

    /** @return string|null hata */
    public function post(int $vendorOrderId, string $sender, string $body): ?string
    {
        $body = trim($body);
        if (mb_strlen($body) < 2) {
            return 'Mesajınızı yazın.';
        }
        $db = $this->app->db();
        $vo = $db->first('SELECT vo.id, vo.order_id, vo.vendor_id, vo.number, v.email AS vendor_email, v.is_platform, o.email AS customer_email, o.track_token
            FROM vendor_orders vo JOIN vendors v ON v.id = vo.vendor_id JOIN orders o ON o.id = vo.order_id WHERE vo.id = ?', [$vendorOrderId]);
        if (!$vo) {
            return 'Paket bulunamadı.';
        }
        $recent = (int) $db->value('SELECT COUNT(*) FROM order_messages WHERE vendor_order_id = ? AND sender = ? AND created_at > ?', [$vendorOrderId, $sender, date('Y-m-d H:i:s', time() - 3600)]);
        if ($recent >= 20) {
            return 'Çok sık mesaj gönderdiniz; biraz sonra yeniden deneyin.';
        }
        $db->insert('order_messages', ['vendor_order_id' => $vendorOrderId, 'order_id' => (int) $vo['order_id'], 'vendor_id' => (int) $vo['vendor_id'], 'sender' => $sender,
            'body' => mb_substr(self::mask($body), 0, self::MAX), 'created_at' => $db->now()]);
        // karşı tarafın mesajları okundu sayılır (yanıt veren okumuştur)
        $db->query('UPDATE order_messages SET read_at = ? WHERE vendor_order_id = ? AND sender <> ? AND read_at IS NULL', [$db->now(), $vendorOrderId, $sender]);
        $mail = $this->app->container->get('vendor.mail');
        if ($sender === 'customer') {
            $mail->send((string) $vo['vendor_email'], 'Müşteriden mesaj: ' . $vo['number'], 'message-new', ['number' => $vo['number'], 'to' => 'seller']);
        } else {
            $mail->send((string) $vo['customer_email'], 'Satıcıdan yanıt: ' . $vo['number'], 'message-new', ['number' => $vo['number'], 'to' => 'customer', 'link' => url('/siparis/' . $vo['track_token'])]);
        }
        return null;
    }

    /** @return list<array<string, mixed>> */
    public function thread(int $vendorOrderId): array
    {
        return $this->app->db()->all('SELECT * FROM order_messages WHERE vendor_order_id = ? ORDER BY id', [$vendorOrderId]);
    }

    public function markRead(int $vendorOrderId, string $reader): void
    {
        $db = $this->app->db();
        $db->query('UPDATE order_messages SET read_at = ? WHERE vendor_order_id = ? AND sender <> ? AND read_at IS NULL', [$db->now(), $vendorOrderId, $reader]);
    }

    /** Satıcının yazışmaları, son mesaja göre. @return list<array<string, mixed>> */
    public function inbox(int $vendorId): array
    {
        return $this->app->db()->all("SELECT m.vendor_order_id, vo.number, MAX(m.id) AS last_id, MAX(m.created_at) AS last_at,
                SUM(CASE WHEN m.sender = 'customer' AND m.read_at IS NULL THEN 1 ELSE 0 END) AS unread,
                (SELECT x.body FROM order_messages x WHERE x.vendor_order_id = m.vendor_order_id ORDER BY x.id DESC LIMIT 1) AS last_body
            FROM order_messages m JOIN vendor_orders vo ON vo.id = m.vendor_order_id WHERE m.vendor_id = ? GROUP BY m.vendor_order_id, vo.number ORDER BY last_id DESC LIMIT 200", [$vendorId]);
    }
}
