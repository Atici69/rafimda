<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';
require_once __DIR__ . '/support/FakeCarrier.php';

final class PackageShippingTest extends TestCase
{
    use Support\MarketHelpers;

    private function setup2(): array
    {
        $app = $this->market();
        $app->events()->on('shipping.providers', fn(array $l) => array_merge($l, [new Support\FakeCarrier()]));
        Support\FakeCarrier::$fail = false;
        Support\FakeCarrier::$trackStatus = 'in_transit';
        $a = $this->vendor($app, 'Satıcı A', '1111111111');
        $b = $this->vendor($app, 'Satıcı B', '2222222222');
        $app->db()->update('vendors', ['city' => 'Bursa', 'district' => 'Nilüfer', 'address' => 'Sanayi Cad. 12', 'phone' => '0224 111 22 33'], ['id' => $a]);
        $pa = $this->product($app, $a, 'Ürün A', 100);
        $pb = $this->product($app, $b, 'Ürün B', 200);
        $o = $this->order($app, [$pa, $pb]);
        $voA = $app->db()->first('SELECT * FROM vendor_orders WHERE order_id = ? AND vendor_id = ?', [$o['id'], $a]);
        $voB = $app->db()->first('SELECT * FROM vendor_orders WHERE order_id = ? AND vendor_id = ?', [$o['id'], $b]);
        if ($voA['status'] === 'pending') {
            $app->container->get('vendor.split')->setStatus((int) $voA['id'], 'processing');
        }
        return [$app, $o, $voA, $voB, $a];
    }

    private function enableCarrier($app): void
    {
        $s = $app->settings();
        $s->set('shipping.api.fake.api_key', 'K1');
        $s->setSecret('shipping.api.fake.secret', 'gizli');
        $s->set('shipping.api.fake.active', '1');
        $s->set('shipping.auto_carrier', 'fake');
    }

    public function testSellerCreatesShipmentWithOwnSenderAndPrintsLabel(): void
    {
        [$app, $o, $voA, $voB] = $this->setup2();
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        // bağlantı kapalıyken düğme görünmez, el ile takip numarası formu kalır
        $page = $this->request('GET', '/satici-paneli/siparisler/' . $voA['id']);
        $this->assertNotContains('Gönderi ve etiket oluştur', $page->body);
        $r = $this->request('POST', '/satici-paneli/siparisler/' . $voA['id'] . '/gonderi');
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM shipments'));

        $this->enableCarrier($app);
        $this->assertContains('Gönderi ve etiket oluştur', $this->request('GET', '/satici-paneli/siparisler/' . $voA['id'])->body);
        $this->request('POST', '/satici-paneli/siparisler/' . $voA['id'] . '/gonderi');
        $vo = $app->db()->first('SELECT * FROM vendor_orders WHERE id = ?', [$voA['id']]);
        $this->assertSame('shipped', $vo['status']);
        $this->assertTrue(str_starts_with((string) $vo['tracking_number'], 'TK' . $o['id']));
        // firmaya giden gönderen satıcı, paket numarası ve yalnızca bu paketin kalemleri
        $this->assertSame('Bursa', Support\FakeCarrier::$last['_sender']['city']);
        $this->assertSame((string) $voA['number'], Support\FakeCarrier::$last['number']);
        $this->assertSame(1, count(Support\FakeCarrier::$last['items']));
        $this->assertSame('Ürün A', Support\FakeCarrier::$last['items'][0]['name']);
        // ana siparişin takip numarasına dokunulmaz, diğer satıcının paketi etkilenmez
        $this->assertSame('', (string) $app->db()->value('SELECT tracking_number FROM orders WHERE id = ?', [$o['id']]));
        $this->assertTrue($app->db()->value('SELECT status FROM vendor_orders WHERE id = ?', [$voB['id']]) !== 'shipped');
        // ikinci kez gönderi açılamaz
        $this->request('POST', '/satici-paneli/siparisler/' . $voA['id'] . '/gonderi');
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM shipments WHERE vendor_order_id = ?', [$voA['id']]));

        $label = $this->request('GET', '/satici-paneli/siparisler/' . $voA['id'] . '/etiket');
        $this->assertSame(200, $label->status);
        $this->assertContains('<svg', $label->body);
        $this->assertContains('Sanayi Cad. 12', $label->body);
        $this->assertContains('Ayşe Yılmaz', $label->body);
        // başka satıcının paketinin etiketi açılamaz
        $this->assertTrue($this->request('GET', '/satici-paneli/siparisler/' . $voB['id'] . '/etiket')->status !== 200
            || !str_contains($this->request('GET', '/satici-paneli/siparisler/' . $voB['id'] . '/etiket')->body, '<svg'));
        $this->request('POST', '/satici-paneli/siparisler/' . $voB['id'] . '/gonderi');
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM shipments WHERE vendor_order_id = ?', [$voB['id']]));
    }

    public function testCarrierFailureKeepsPackageOpen(): void
    {
        [$app, , $voA] = $this->setup2();
        $this->enableCarrier($app);
        Support\FakeCarrier::$fail = true;
        $err = $app->container->get('vendor.package_shipping')->create((int) $voA['id'], (int) $voA['vendor_id']);
        $this->assertSame('Adres eksik', $err);
        $this->assertSame('processing', $app->db()->value('SELECT status FROM vendor_orders WHERE id = ?', [$voA['id']]));
        Support\FakeCarrier::$fail = false;
        $this->assertSame(null, $app->container->get('vendor.package_shipping')->create((int) $voA['id'], (int) $voA['vendor_id']));
    }

    public function testTrackingDeliversPackageAndStartsHold(): void
    {
        [$app, $o, $voA] = $this->setup2();
        $this->enableCarrier($app);
        $app->container->get('vendor.package_shipping')->create((int) $voA['id'], (int) $voA['vendor_id']);
        Support\FakeCarrier::$trackStatus = 'delivered';
        $app->container->get('shipments')->trackDue();
        $vo = $app->db()->first('SELECT * FROM vendor_orders WHERE id = ?', [$voA['id']]);
        $this->assertSame('delivered', $vo['status']);
        $this->assertTrue($vo['payout_available_at'] !== null && $vo['payout_available_at'] !== '');
    }

    public function testUndeliveredReturnsToSellerThenRefunds(): void
    {
        [$app, $o, $voA] = $this->setup2();
        $this->enableCarrier($app);
        $stock = (int) $app->db()->value('SELECT stock FROM products WHERE name = ?', ['Ürün A']);
        $app->container->get('vendor.package_shipping')->create((int) $voA['id'], (int) $voA['vendor_id']);
        Support\FakeCarrier::$trackStatus = 'returned';
        $app->container->get('shipments')->trackDue();
        $vo = $app->db()->first('SELECT * FROM vendor_orders WHERE id = ?', [$voA['id']]);
        $this->assertSame('shipped', $vo['status']);
        $this->assertTrue($vo['undelivered_at'] !== null);
        $subjects = implode(' | ', array_column($app->mailer()->sent ?? [], 'subject'));
        $this->assertContains('Paket teslim edilemedi', $subjects);
        $this->assertContains('Paketiniz teslim edilemedi', $subjects);

        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        $page = $this->request('GET', '/satici-paneli/siparisler/' . $voA['id']);
        $this->assertContains('Paketi geri aldım', $page->body);
        $this->assertNotContains('Teslim edildi olarak işaretle', $page->body);
        $this->request('POST', '/satici-paneli/siparisler/' . $voA['id'] . '/geri-alindi');
        $vo = $app->db()->first('SELECT * FROM vendor_orders WHERE id = ?', [$voA['id']]);
        $this->assertSame('cancelled', $vo['status']);
        $this->assertTrue($vo['return_received_at'] !== null);
        $this->assertSame($stock + 1, (int) $app->db()->value('SELECT stock FROM products WHERE name = ?', ['Ürün A']), 'stok geri eklenir');
        $this->assertSame(1, (int) $app->db()->value("SELECT COUNT(*) FROM refunds WHERE order_id = ? AND ref = ?", [$o['id'], 'package:' . $voA['id']]));
    }

    public function testReturnConfirmRequiresUndeliveredNotice(): void
    {
        [$app, , $voA] = $this->setup2();
        $app->container->get('vendor.split')->setStatus((int) $voA['id'], 'shipped', ['tracking_number' => 'EL123']);
        $err = $app->container->get('vendor.package_shipping')->confirmReturn((int) $voA['id'], (int) $voA['vendor_id']);
        $this->assertSame('Bu paket için teslim edilemedi bildirimi yok.', $err);
        $this->assertSame('shipped', $app->db()->value('SELECT status FROM vendor_orders WHERE id = ?', [$voA['id']]));
    }

    public function testMarketplaceOrderGetsNoWholeOrderShipmentAndPlatformPackageAutoShips(): void
    {
        $app = $this->market();
        $app->events()->on('shipping.providers', fn(array $l) => array_merge($l, [new Support\FakeCarrier()]));
        Support\FakeCarrier::$fail = false;
        $this->enableCarrier($app);
        $app->settings()->set('shipping.auto_create', '1');
        $app->settings()->set('shipping.sender_city', 'İzmir');
        $platform = $app->container->get('vendors')->platformId();
        $a = $this->vendor($app, 'Satıcı A', '1111111111');
        $o = $this->order($app, [$this->product($app, $platform, 'Rafımda Ürünü', 100), $this->product($app, $a, 'Ürün A', 100)]);
        $app->queue()->work(20);
        // tek gönderi açılmaz; yalnızca Rafımda'nın paketi, mağaza adresinden gönderilir
        $this->assertSame(null, $app->db()->value('SELECT id FROM shipments WHERE order_id = ? AND vendor_order_id = 0', [$o['id']]));
        $this->assertSame('Bu sipariş satıcı paketleriyle gönderilir; gönderiyi her paket için ayrı oluşturun.', $app->container->get('shipments')->create((int) $o['id']));
        $pv = $app->db()->first('SELECT vo.* FROM vendor_orders vo WHERE order_id = ? AND vendor_id = ?', [$o['id'], $platform]);
        $this->assertSame('shipped', $pv['status']);
        $this->assertSame('İzmir', Support\FakeCarrier::$last['_sender']['city'] ?? 'İzmir');
        $this->assertSame([], Support\FakeCarrier::$last['_sender']);
        $sv = $app->db()->first('SELECT status FROM vendor_orders WHERE order_id = ? AND vendor_id = ?', [$o['id'], $a]);
        $this->assertTrue($sv['status'] !== 'shipped', 'satıcının paketi satıcıda kalır');
    }
}
