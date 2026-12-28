<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\App;

/** Hesap ve KVKK: verilerimi indir, hesabımı sil (anonimleştirme), bildirim tercihleri, favori fiyat düşüşü, hoş geldin kuponu. */
final class AccountPrivacyTest extends TestCase
{
    private function app(): App
    {
        return $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'shipping', 'marketing']);
    }

    private function register(string $email = 'ayse@test.local'): void
    {
        $this->request('POST', '/hesabim/kayit', ['first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'email' => $email,
            'password' => 'gizli-sifre-1', 'password_confirm' => 'gizli-sifre-1', 'accept_kvkk' => '1', 'consent_email' => '1']);
    }

    private function product(App $app, string $name, float $price): int
    {
        return (int) $app->container->get('catalog')->save(['name' => $name, 'price' => $price, 'stock' => 10, 'track_stock' => 1, 'active' => 1]);
    }

    public function testExportAndDeleteAccount(): void
    {
        $app = $this->app();
        $db = $app->db();
        $pid = $this->product($app, 'Paspas', 100);
        $this->register();
        $cid = (int) $db->value("SELECT id FROM customers WHERE email = 'ayse@test.local'");
        $this->request('POST', '/hesabim/adresler', ['a' => ['title' => 'Ev', 'full_name' => 'Ayşe Yılmaz', 'phone' => '0532 000 00 00', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Deneme Mah. Deneme Sok. 1', 'postcode' => '34000']]);
        $this->request('POST', '/favoriler/' . $pid);
        $this->assertSame(200, $this->request('GET', '/hesabim/verilerim')->status);
        $x = $this->request('POST', '/hesabim/verilerim/indir');
        $this->assertContains('application/json', $x->headers['Content-Type']);
        $data = json_decode($x->body, true);
        $this->assertSame('ayse@test.local', $data['hesap']['email']);
        $this->assertSame(['Paspas'], $data['favoriler']);
        $this->assertSame(1, count($data['adresler']));
        $this->assertTrue(isset($data['ileti_izinleri']), 'pazarlama modülü izinleri ekler');

        // açık sipariş varken silinmez
        $db->insert('orders', ['number' => 'RF-1', 'customer_id' => $cid, 'email' => 'ayse@test.local', 'customer_name' => 'Ayşe Yılmaz', 'status' => 'processing',
            'payment_status' => 'paid', 'grand_total' => 100, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $oid = (int) $db->value('SELECT id FROM orders ORDER BY id DESC LIMIT 1');
        $this->assertTrue($oid > 0, 'sipariş oluştu');
        $this->request('POST', '/hesabim/verilerim/sil', ['password' => 'gizli-sifre-1', 'confirm' => 'SİL']);
        $this->assertSame('ayse@test.local', $db->value('SELECT email FROM customers WHERE id = ?', [$cid]), 'açık sipariş varken hesap kalır');
        $db->update('orders', ['status' => 'delivered'], ['id' => $oid]);
        $this->request('POST', '/hesabim/verilerim/sil', ['password' => 'yanlis', 'confirm' => 'SİL']);
        $this->assertSame('ayse@test.local', $db->value('SELECT email FROM customers WHERE id = ?', [$cid]), 'yanlış şifre');
        $this->request('POST', '/hesabim/verilerim/sil', ['password' => 'gizli-sifre-1', 'confirm' => 'evet']);
        $this->assertSame('ayse@test.local', $db->value('SELECT email FROM customers WHERE id = ?', [$cid]), 'onay kelimesi');
        $r = $this->request('POST', '/hesabim/verilerim/sil', ['password' => 'gizli-sifre-1', 'confirm' => 'sil']);
        $this->assertSame(302, $r->status);
        $c = $db->first('SELECT * FROM customers WHERE id = ?', [$cid]);
        $this->assertContains('@silindi.invalid', $c['email']);
        $this->assertSame(['Silinmiş', '', 0], [$c['first_name'], $c['phone'], (int) $c['active']]);
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM customer_addresses WHERE customer_id = ?', [$cid]));
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM favorites WHERE customer_id = ?', [$cid]));
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM orders WHERE id = ?', [$oid]), 'sipariş kaydı yasal süre saklanır');
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM product_alerts WHERE email = ?', ['ayse@test.local']));
        $this->assertSame('OFF', $db->value("SELECT status FROM consents WHERE channel = 'email' AND recipient = 'ayse@test.local' ORDER BY id DESC LIMIT 1"));
        $this->assertSame(2, (int) $db->value('SELECT COUNT(*) FROM privacy_requests WHERE customer_id = ?', [$cid]));
        $this->assertSame(0, (int) $db->value("SELECT COUNT(*) FROM privacy_requests WHERE email_hash LIKE '%@%'"), 'e-posta açık saklanmaz');
        $this->assertSame(302, $this->request('GET', '/hesabim')->status, 'oturum kapandı');
        $this->request('POST', '/hesabim/giris', ['email' => 'ayse@test.local', 'password' => 'gizli-sifre-1']);
        $this->assertSame(302, $this->request('GET', '/hesabim')->status, 'silinen hesapla giriş yapılamaz');
        // aynı e-postayla yeniden üye olunabilir
        $this->register();
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM customers WHERE email = 'ayse@test.local'"));
    }

    public function testFavoritePriceDropFollowsPreference(): void
    {
        $app = $this->app();
        $db = $app->db();
        $pid = $this->product($app, 'Kahve', 200);
        $this->register();
        $this->request('POST', '/favoriler/' . $pid);
        $this->assertSame('favorite', $db->value("SELECT source FROM product_alerts WHERE product_id = ? AND email = 'ayse@test.local' AND type = 'price'", [$pid]));
        $this->request('POST', '/favoriler/' . $pid);
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM product_alerts WHERE product_id = ?', [$pid]), 'favoriden çıkınca alarm kalkar');
        $this->request('POST', '/favoriler/' . $pid);
        // tercih kapatılınca alarm kalkar, açılınca yeniden kurulur
        $this->assertSame(200, $this->request('GET', '/hesabim/bildirimler')->status);
        $this->request('POST', '/hesabim/bildirimler', ['consent_email' => '1']);
        $this->assertSame(0, (int) $db->value('SELECT notify_price_drop FROM customers'));
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM product_alerts WHERE product_id = ?', [$pid]));
        $this->request('POST', '/hesabim/bildirimler', ['notify_price_drop' => '1']);
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM product_alerts WHERE product_id = ?', [$pid]));
        $this->assertSame('OFF', $db->value("SELECT status FROM consents WHERE channel = 'email' AND recipient = 'ayse@test.local' ORDER BY id DESC LIMIT 1"), 'kampanya e-postası kapatıldı');
        // fiyat düşünce e-posta, sonra 7 gün içinde yeniden kurulmaz
        $app->container->get('catalog')->save(['name' => 'Kahve', 'price' => 150, 'stock' => 10, 'track_stock' => 1, 'active' => 1], $pid);
        $this->assertSame(1, $app->container->get('alerts')->check($pid));
        $this->assertContains('Fiyatı düştü: Kahve', implode(' / ', array_column($app->mailer()->sent, 'subject')));
        $this->assertSame(0, $app->container->get('alerts')->syncFavorites());
    }

    public function testWelcomeCouponIsEmailedWhenConfigured(): void
    {
        $app = $this->app();
        $this->register('once@test.local');
        $this->assertNotContains('ilk siparişinize özel kupon', implode(' / ', array_column($app->mailer()->sent, 'subject')), 'kupon seçilmemişse gönderilmez');
        $db = $app->db();
        $db->insert('coupons', ['code' => 'HOSGELDIN', 'type' => 'fixed', 'value' => 50, 'min_total' => 300, 'max_discount' => 0, 'usage_limit' => 0, 'per_customer' => 1, 'used_count' => 0,
            'first_order_only' => 1, 'category_ids' => '', 'brand_ids' => '', 'note' => '', 'active' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $app->settings()->set('marketing.welcome_coupon', 'hosgeldin');
        $this->request('POST', '/hesabim/cikis');
        $this->register('yeni@test.local');
        $mail = array_values(array_filter($app->mailer()->sent, fn($m) => str_contains($m['subject'], 'ilk siparişinize özel kupon')));
        $this->assertSame(1, count($mail));
        $this->assertSame('yeni@test.local', $mail[0]['to']);
        $this->assertContains('HOSGELDIN', $mail[0]['html']);
        $this->assertContains('300', $mail[0]['html']);
    }
}
