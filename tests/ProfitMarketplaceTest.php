<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

use Sp\Tests\Support\MarketHelpers;

/** Canlıdaki soru (1 Oca 2027, "normal mi"): kâr-zararda satıcı ürününün satışı Rafımda'nın cirosu ve kârı gibi görünüyordu. */
final class ProfitMarketplaceTest extends TestCase
{
    use MarketHelpers;

    public function testSellerSaleCountsOnlyCommissionAndUnpaidOrdersAreLeftOut(): void
    {
        $app = $this->market(['profit']);
        $db = $app->db();
        $vid = $this->vendor($app, 'Eta Mağaza', '7777777777');
        $pid = $this->product($app, $vid, 'Eta Süpürge', 12000);
        $o = $this->order($app, [$pid]);
        $vo = $db->first('SELECT * FROM vendor_orders WHERE order_id = ?', [$o['id']]);
        $this->assertSame(1200.0, (float) $vo['commission_total'], '%10 komisyon');
        // ödenmemiş sipariş (ör. ödeme sayfası açılamadı) hesaba girmez
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $pid, 'qty' => '1']);
        $this->request('POST', '/odeme', ['email' => 'b@test.local', 'bill_same' => '1', 'payment' => 'test', 'accept_terms' => '1',
            'ship' => ['full_name' => 'Can Ak', 'phone' => '0532 000 00 01', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Örnek Mah. 6', 'postcode' => '34000']]);
        $app->settings()->set('profit.pay.test.percent', '3');
        $r = $app->container->get('profit')->report(date('Y-m-d'), date('Y-m-d'));
        $t = $r['totals'];
        $this->assertSame(1, $t['orders'], 'yalnızca ödenmiş sipariş');
        $this->assertSame(12000.0, $t['gross']);
        $this->assertSame(12000.0, $t['seller_sales']);
        $this->assertSame(1200.0, $t['commission_income']);
        $this->assertSame(1200.0, $t['net'], 'Rafımda geliri komisyondur, satıcının satışı değil');
        $this->assertSame(0.0, $t['cost'], 'satıcı ürününün maliyeti Rafımdaya yazılmaz');
        $this->assertSame(0, $t['missing_cost'], 'satıcı ürünü için "maliyet girilmemiş" uyarısı çıkmaz');
        $this->assertSame(360.0, $t['commission'], 'ödeme kuruluşu kesintisi bütün tahsilattan');
        $this->assertSame(840.0, $t['profit']);
        $this->loginAsAdmin();
        $page = $this->request('GET', '/yonetim/kar-zarar?donem=bugun')->body;
        $this->assertContains('Satıcıların satışı', $page);
        $this->assertContains('Rafımda komisyonu', $page);
        $this->assertContains('ödeme kuruluşu kesintisi', $page);
        $this->assertContains('1 ödenmiş sipariş', $page);
    }
}
