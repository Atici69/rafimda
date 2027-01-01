<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

use Sp\Tests\Support\MarketHelpers;

/** Yönetimden müşteri ekleme ve tamamen silme (Yakup, 1 Oca 2027: "müşteri ekle ve sil", "Tamamen silinsin"). */
final class CustomerAdminTest extends TestCase
{
    use MarketHelpers;

    public function testAdminAddsCustomer(): void
    {
        $app = $this->market();
        $this->loginAsAdmin();
        $this->assertContains('Müşteri ekle', $this->request('GET', '/yonetim/musteriler')->body);
        $this->assertSame(200, $this->request('GET', '/yonetim/musteriler/yeni')->status);
        $r = $this->request('POST', '/yonetim/musteriler/yeni', ['first_name' => 'Deniz', 'last_name' => 'Kaya', 'email' => 'Deniz@Ornek.test', 'phone' => '0555 111 22 33', 'send_link' => '1']);
        $c = $app->db()->first("SELECT * FROM customers WHERE email = 'deniz@ornek.test'");
        $this->assertTrue((bool) $c, 'müşteri eklenir');
        $this->assertSame('/yonetim/musteriler/' . $c['id'], parse_url((string) ($r->headers['Location'] ?? ''), PHP_URL_PATH));
        $this->assertSame(0, (int) $c['marketing_consent'], 'kampanya izni yönetimden verilmez');
        $this->assertTrue($c['reset_token_hash'] !== '', 'şifre belirleme bağlantısı gönderilir');
        // aynı e-posta ikinci kez eklenmez
        $this->request('POST', '/yonetim/musteriler/yeni', ['first_name' => 'X', 'last_name' => 'Y', 'email' => 'deniz@ornek.test']);
        $this->assertSame(1, (int) $app->db()->value("SELECT COUNT(*) FROM customers WHERE email = 'deniz@ornek.test'"));
        // şifre girilirse müşteri onunla giriş yapar
        $this->request('POST', '/yonetim/musteriler/yeni', ['first_name' => 'Ece', 'last_name' => 'Su', 'email' => 'ece@ornek.test', 'password' => 'ece-sifre-123']);
        $this->assertTrue((bool) $app->container->get('customers')->attempt('ece@ornek.test', 'ece-sifre-123'));
    }

    public function testCustomerIsDeletedCompletelyOnlyAfterOpenWorkIsClosed(): void
    {
        $app = $this->market();
        $db = $app->db();
        $vid = $this->vendor($app, 'Zeta Mağaza', '6666666666');
        $pid = $this->product($app, $vid, 'Zeta Ürün', 300);
        $o = $this->order($app, [$pid]);
        $cid = $app->container->get('customers')->register(['email' => 'musteri@test.local', 'first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'password' => 'musteri-sifre-1']);
        $app->container->get('customers')->saveAddress($cid, ['title' => 'Ev', 'full_name' => 'Ayşe Yılmaz', 'phone' => '0532 000 00 00', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Örnek Mah. 5']);
        $this->assertSame($cid, (int) $db->value('SELECT customer_id FROM orders WHERE id = ?', [$o['id']]), 'misafir siparişi hesaba bağlandı');
        $rm = $app->container->get('customers.removal');

        $this->assertContains('açık sipariş', implode(' ', $rm->plan($cid)['blockers']));
        $this->loginAsAdmin();
        $this->assertContains('Müşteriyi sil', $this->request('GET', "/yonetim/musteriler/$cid")->body);
        $this->request('POST', "/yonetim/musteriler/$cid/sil", ['confirm' => 'SİL']);
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM customers WHERE id = ?', [$cid]), 'açık sipariş varken silinmez');

        // paket teslim edilir: satıcıya ödenmemiş hakediş varken de silinmez (satıcının parası kaybolmasın)
        $vo = $db->first('SELECT * FROM vendor_orders WHERE order_id = ?', [$o['id']]);
        $app->container->get('vendor.split')->setStatus((int) $vo['id'], 'shipped');
        $app->container->get('vendor.split')->setStatus((int) $vo['id'], 'delivered');
        $plan = $rm->plan($cid);
        $this->assertSame(1, count($plan['blockers']), implode(' | ', $plan['blockers']));
        $this->assertContains('hakediş', $plan['blockers'][0]);

        // hakediş ödenir
        $bal = $app->container->get('vendor.ledger')->balance($vid);
        $app->container->get('vendor.ledger')->record($vid, 'payout', -$bal['total'], 'TEST-ODEME', 'Son ödeme');
        $db->query('UPDATE vendor_ledger SET payout_id = 1 WHERE order_id = ?', [$o['id']]);
        $this->assertSame([], $rm->plan($cid)['blockers']);
        $ledger = (int) $db->value('SELECT COUNT(*) FROM vendor_ledger WHERE vendor_id = ?', [$vid]);

        $this->request('POST', "/yonetim/musteriler/$cid/sil", ['confirm' => 'yanlış']);
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM customers WHERE id = ?', [$cid]), 'SİL yazılmadan silinmez');
        $ok = $this->request('POST', "/yonetim/musteriler/$cid/sil", ['confirm' => 'SİL', 'reason' => 'Müşteri istedi']);
        $this->assertSame('/yonetim/musteriler', parse_url((string) ($ok->headers['Location'] ?? ''), PHP_URL_PATH));
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM customers WHERE id = ?', [$cid]), 'hesap silinir');
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM customer_addresses WHERE customer_id = ?', [$cid]));
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM orders WHERE id = ?', [$o['id']]), 'siparişler de silinir');
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM order_items WHERE order_id = ?', [$o['id']]));
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM vendor_orders WHERE id = ?', [$vo['id']]));
        $this->assertSame($ledger, (int) $db->value('SELECT COUNT(*) FROM vendor_ledger WHERE vendor_id = ?', [$vid]), 'satıcının para kaydı kalır');
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM vendor_ledger WHERE order_id = ?', [$o['id']]), 'siparişle bağı kesilir');
        $log = $db->first("SELECT * FROM activity_log WHERE action = 'customer.deleted'");
        $this->assertTrue((bool) $log);
        $this->assertNotContains('musteri@test.local', (string) json_encode($log, JSON_UNESCAPED_UNICODE), 'kayıtta kişisel bilgi tutulmaz');
        $this->assertSame(404, $this->request('GET', '/siparis/' . $o['track_token'])->status);
        $this->assertTrue(!$app->container->get('customers')->attempt('musteri@test.local', 'musteri-sifre-1'), 'girişi kapanır');
    }
}
