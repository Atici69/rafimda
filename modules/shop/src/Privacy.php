<?php
declare(strict_types=1);

namespace Sp\Modules\Shop;

use Sp\Core\App;
use Sp\Core\Support\Activity;

/**
 * KVKK: "Verilerimi indir" (kişisel veriler JSON) ve "Hesabımı sil".
 * Silme anonimleştirmedir: ad, e-posta, telefon, adresler, favoriler ve izinler kaldırılır; siparişler ve faturalar
 * vergi mevzuatı gereği saklanır (müşteri bağı koparılır, sipariş belgesindeki bilgiler kalır).
 * Açık siparişi ya da sonuçlanmamış iade talebi olan hesap silinmez.
 */
final class Privacy
{
    public const OPEN = ['pending', 'processing', 'shipped'];

    public function __construct(private App $app)
    {
    }

    public function export(int $customerId): array
    {
        $db = $this->app->db();
        $c = $db->first('SELECT id, email, first_name, last_name, phone, points, created_at, last_login_at FROM customers WHERE id = ?', [$customerId]) ?? [];
        $orders = [];
        foreach ($db->all('SELECT id, number, status, payment_status, grand_total, customer_name, phone, email, created_at FROM orders WHERE customer_id = ? ORDER BY id', [$customerId]) as $o) {
            $o['items'] = array_map(fn($i) => ['ad' => $i['name'], 'varyant' => $i['variant_label'], 'adet' => (int) $i['qty'], 'tutar' => (float) $i['line_total']],
                $db->all('SELECT name, variant_label, qty, line_total FROM order_items WHERE order_id = ?', [$o['id']]));
            unset($o['id']);
            $orders[] = $o;
        }
        $data = [
            'olusturma' => date('c'),
            'hesap' => $c,
            'adresler' => $db->all('SELECT title, full_name, phone, city, district, address, postcode FROM customer_addresses WHERE customer_id = ?', [$customerId]),
            'siparisler' => $orders,
            'favoriler' => array_column($db->all('SELECT p.name FROM favorites f JOIN products p ON p.id = f.product_id WHERE f.customer_id = ?', [$customerId]), 'name'),
            'iade_talepleri' => $db->all('SELECT rr.type, rr.reason, rr.status, rr.created_at FROM return_requests rr WHERE rr.customer_id = ?', [$customerId]),
        ];
        $data = (array) $this->app->events()->filter('privacy.export', $data, ['customer' => $c]);
        $this->log($customerId, 'export', (string) ($c['email'] ?? ''));
        return $data;
    }

    /** @return string|null hata */
    public function delete(int $customerId, string $password, string $ip = ''): ?string
    {
        $db = $this->app->db();
        $c = $db->first('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL', [$customerId]);
        if (!$c) {
            return 'Hesap bulunamadı.';
        }
        if (!password_verify($password, (string) $c['password_hash'])) {
            return 'Şifreniz hatalı.';
        }
        $marks = implode(',', array_fill(0, count(self::OPEN), '?'));
        if ($db->value("SELECT id FROM orders WHERE customer_id = ? AND status IN ($marks)", array_merge([$customerId], self::OPEN))) {
            return 'Teslim edilmemiş siparişiniz var. Siparişleriniz tamamlandıktan sonra hesabınızı silebilirsiniz.';
        }
        if ($db->value("SELECT id FROM return_requests WHERE customer_id = ? AND status IN ('requested','approved','received')", [$customerId])) {
            return 'Sonuçlanmamış iade talebiniz var. Talep sonuçlandıktan sonra hesabınızı silebilirsiniz.';
        }
        $email = (string) $c['email'];
        $this->app->events()->dispatch('customer.deleting', ['customer' => $c, 'ip' => $ip]);
        if ($this->app->container->has('consents')) {
            $cs = $this->app->container->get('consents');
            $cs->record('email', $email, false, 'hesap', $ip);
            if ($c['phone'] !== '') {
                $cs->record('sms', (string) $c['phone'], false, 'hesap', $ip);
            }
        }
        $db->transaction(function () use ($db, $customerId) {
            $db->delete('customer_addresses', ['customer_id' => $customerId]);
            $db->delete('favorites', ['customer_id' => $customerId]);
            $db->update('customers', ['email' => 'silindi-' . $customerId . '-' . bin2hex(random_bytes(4)) . '@silindi.invalid', 'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
                'first_name' => 'Silinmiş', 'last_name' => 'üye', 'phone' => '', 'marketing_consent' => 0, 'active' => 0, 'points' => 0, 'reset_token_hash' => '',
                'notify_price_drop' => 0, 'deleted_at' => $db->now(), 'updated_at' => $db->now()], ['id' => $customerId]);
            $db->query('UPDATE orders SET customer_id = 0 WHERE customer_id = ?', [$customerId]);
            if ($db->tableExists('product_reviews')) {
                $db->query("UPDATE product_reviews SET name = 'Silinmiş üye', customer_id = 0 WHERE customer_id = ?", [$customerId]);
            }
        });
        $this->log($customerId, 'delete', $email);
        Activity::log('customer.deleted', 'customer', $customerId);
        return null;
    }

    private function log(int $customerId, string $type, string $email): void
    {
        $db = $this->app->db();
        $db->insert('privacy_requests', ['customer_id' => $customerId, 'type' => $type, 'email_hash' => hash('sha256', mb_strtolower($email)),
            'ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''), 'created_at' => $db->now()]);
    }
}
