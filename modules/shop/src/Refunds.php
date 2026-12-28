<?php
declare(strict_types=1);

namespace Sp\Modules\Shop;

use Sp\Core\App;
use Sp\Core\Support\Activity;

/**
 * Müşteriye para iadesi. Karta ödenmiş siparişte iade ödeme kuruluşunun API'siyle kendiliğinden yapılır ('shop.refund' kancası;
 * iyzico ve PayTR modülleri bağlanır). Kapıda ödeme, havale ya da kancası olmayan yöntemde iade "bekliyor" olarak kalır ve yönetim
 * Satış › Para iadeleri'nden yaptığını işaretler. Her iade bir anahtarla (ref) bir kez yapılır; toplam iade ödenen tutarı geçmez.
 */
final class Refunds
{
    public const STATUSES = ['pending' => 'Yapılacak', 'done' => 'Yapıldı', 'failed' => 'Ödeme kuruluşu reddetti'];

    public function __construct(private App $app)
    {
    }

    /** Ödenen tutardan henüz iade edilmemiş (ya da sırada olmayan) kısım. */
    public function remaining(int $orderId): float
    {
        $db = $this->app->db();
        $o = $db->first('SELECT grand_total, payment_status FROM orders WHERE id = ?', [$orderId]);
        if (!$o || !in_array($o['payment_status'], ['paid', 'partially_refunded', 'refunded'], true)) {
            return 0.0;
        }
        $used = (float) $db->value("SELECT COALESCE(SUM(amount), 0) FROM refunds WHERE order_id = ? AND status IN ('pending','done')", [$orderId]);
        return max(0.0, round((float) $o['grand_total'] - $used, 2));
    }

    /**
     * İade başlat. Ödeme alınmamış siparişte iade yapılmaz. @return array<string, mixed>|null iade kaydı (aynı ref varsa var olan)
     */
    public function refund(int $orderId, float $amount, string $reason, string $source, string $ref, int $userId = 0): ?array
    {
        $db = $this->app->db();
        if ($existing = $db->first('SELECT * FROM refunds WHERE ref = ?', [$ref])) {
            return $existing;
        }
        $amount = round(min($amount, $this->remaining($orderId)), 2);
        if ($amount < 0.01) {
            return null;
        }
        $o = $this->app->container->get('orders')->find($orderId);
        $id = (int) $db->insert('refunds', ['order_id' => $orderId, 'ref' => mb_substr($ref, 0, 80), 'amount' => $amount, 'reason' => mb_substr($reason, 0, 255), 'source' => $source,
            'status' => 'pending', 'gateway' => (string) $o['payment_method'], 'gateway_ref' => '', 'message' => '', 'created_by' => $userId,
            'created_at' => $db->now(), 'updated_at' => $db->now()]);
        return $this->attempt($id);
    }

    /** Tutarın kalanını iade et (sipariş tamamen iptal edilince). */
    public function refundRemaining(int $orderId, string $reason, string $source, string $ref, int $userId = 0): ?array
    {
        return $this->refund($orderId, $this->remaining($orderId), $reason, $source, $ref, $userId);
    }

    /** Ödeme kuruluşu üzerinden dene; kanca yoksa iade elle yapılmak üzere bekler. @return array<string, mixed> */
    public function attempt(int $refundId): array
    {
        $db = $this->app->db();
        $rf = $db->first('SELECT * FROM refunds WHERE id = ?', [$refundId]);
        if ($rf['status'] === 'done') {
            return $rf;
        }
        $o = $this->app->container->get('orders')->find((int) $rf['order_id']);
        $res = $this->app->events()->filter('shop.refund', null, ['order' => $o, 'amount' => (float) $rf['amount'], 'refund' => $rf]);
        if (is_array($res)) {
            $ok = !empty($res['ok']);
            $db->update('refunds', ['status' => $ok ? 'done' : 'failed', 'gateway_ref' => mb_substr((string) ($res['ref'] ?? ''), 0, 120),
                'message' => mb_substr((string) ($res['message'] ?? ''), 0, 255), 'updated_at' => $db->now()], ['id' => $refundId]);
            if ($ok) {
                $this->done($refundId);
            } else {
                $this->app->logger()->log('warning', 'Para iadesi ödeme kuruluşunda yapılamadı', ['order' => $o['number'], 'message' => $res['message'] ?? ''], 'payment');
                $this->notifyAdmin($o, (float) $rf['amount'], (string) ($res['message'] ?? ''));
            }
        } else {
            $this->notifyAdmin($o, (float) $rf['amount'], '');
        }
        return $db->first('SELECT * FROM refunds WHERE id = ?', [$refundId]);
    }

    /** Yönetim iadeyi kendisi yaptıysa (havale, kapıda ödeme, kuruluş paneli). */
    public function markDone(int $refundId, int $userId, string $note = ''): ?string
    {
        $db = $this->app->db();
        $rf = $db->first('SELECT * FROM refunds WHERE id = ?', [$refundId]);
        if (!$rf || $rf['status'] === 'done') {
            return 'İade bulunamadı ya da zaten yapıldı.';
        }
        $db->update('refunds', ['status' => 'done', 'message' => mb_substr($note !== '' ? $note : 'Elle yapıldı', 0, 255), 'updated_at' => $db->now()], ['id' => $refundId]);
        Activity::log('refund.manual', 'order', (int) $rf['order_id'], ['refund' => $refundId, 'by' => $userId]);
        $this->done($refundId);
        return null;
    }

    private function done(int $refundId): void
    {
        $db = $this->app->db();
        $rf = $db->first('SELECT * FROM refunds WHERE id = ?', [$refundId]);
        $orders = $this->app->container->get('orders');
        $o = $orders->find((int) $rf['order_id']);
        $total = (float) $db->value("SELECT COALESCE(SUM(amount), 0) FROM refunds WHERE order_id = ? AND status = 'done'", [$o['id']]);
        $db->update('orders', ['payment_status' => $total >= (float) $o['grand_total'] - 0.009 ? 'refunded' : 'partially_refunded', 'updated_at' => $db->now()], ['id' => $o['id']]);
        $orders->history((int) $o['id'], (string) $o['status'], money((float) $rf['amount']) . ' iade edildi (' . $rf['reason'] . ').', true);
        $this->app->container->get('shop.mail')->send((string) $o['email'], 'Para iadeniz yapıldı: ' . $o['number'], 'refund-done', ['o' => $o, 'amount' => (float) $rf['amount'], 'reason' => (string) $rf['reason']]);
        $this->app->events()->dispatch('refund.done', ['id' => $refundId, 'order_id' => (int) $o['id'], 'amount' => (float) $rf['amount']]);
    }

    /** @param array<string, mixed> $o */
    private function notifyAdmin(array $o, float $amount, string $why): void
    {
        if ($admin = setting('mail.admin_to') ?: setting('site.email')) {
            $this->app->container->get('shop.mail')->send($admin, 'Yapılacak para iadesi: ' . $o['number'], 'admin-refund', ['o' => $o, 'amount' => $amount, 'why' => $why]);
        }
    }

    /**
     * Bir kalemin (adet kadar) müşteriye iade tutarı: kalem tutarı, siparişteki indirimden payı düşülerek.
     */
    public static function itemShare(App $app, int $orderItemId, int $qty): float
    {
        $db = $app->db();
        $it = $db->first('SELECT oi.*, o.subtotal, o.discount_total FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE oi.id = ?', [$orderItemId]);
        if (!$it || (int) $it['qty'] <= 0) {
            return 0.0;
        }
        $line = (float) $it['line_total'] * min($qty, (int) $it['qty']) / (int) $it['qty'];
        $disc = (float) $it['subtotal'] > 0 ? (float) $it['discount_total'] * $line / (float) $it['subtotal'] : 0.0;
        return round(max(0.0, $line - $disc), 2);
    }
}
