<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

final class OrderSmsTest extends TestCase
{
    use Support\MarketHelpers;

    /** @var list<array> */
    private array $sent = [];

    private function app2(): \Sp\Core\App
    {
        $app = $this->market();
        $this->sent = [];
        $app->events()->on('sms.send', function ($res, array $m) {
            $this->sent[] = $m;
            return true;
        });
        return $app;
    }

    public function testPackageSmsForPaidShippedDeliveredAndRefund(): void
    {
        $app = $this->app2();
        $a = $this->vendor($app, 'Satıcı A', '1111111111');
        $o = $this->order($app, [$this->product($app, $a, 'Ürün A', 100)]);
        $texts = array_column($this->sent, 'text');
        $this->assertSame(1, count($texts));
        $this->assertContains($o['number'] . ' numaralı siparişiniz alındı', $texts[0]);
        $this->assertContains('/siparis/' . $o['track_token'], $texts[0]);
        $this->assertSame(false, $this->sent[0]['commercial'], 'bilgilendirme, ticari ileti değil');
        $this->assertSame('0532 000 00 00', $this->sent[0]['phone']);

        $vo = $app->db()->first('SELECT * FROM vendor_orders WHERE order_id = ?', [$o['id']]);
        $split = $app->container->get('vendor.split');
        $split->setStatus((int) $vo['id'], 'shipped', ['tracking_number' => 'TRK123']);
        $last = end($this->sent)['text'];
        $this->assertContains($vo['number'] . ' numaralı paketiniz', $last);
        $this->assertContains('Takip no: TRK123', $last);
        $split->setStatus((int) $vo['id'], 'delivered');
        $this->assertContains('teslim edildi', end($this->sent)['text']);
        // pazaryeri siparişinde sipariş düzeyinde ikinci bir kargo SMS'i gitmez
        $this->assertSame(1, count(array_filter(array_column($this->sent, 'text'), fn($t) => str_contains($t, 'kargoya verildi'))));

        $rf = $app->container->get('refunds')->refund((int) $o['id'], 40.0, 'Kısmi iade', 'manual', 'test:1', 0);
        $app->container->get('refunds')->markDone((int) $rf['id'], 1);
        $this->assertContains('iade başlatıldı', end($this->sent)['text']);
    }

    public function testAdminSwitchAndCustomerOptOut(): void
    {
        $app = $this->app2();
        $a = $this->vendor($app, 'Satıcı A', '1111111111');
        $app->settings()->set('shop.sms_paid', '0');
        $this->order($app, [$this->product($app, $a, 'Ürün A', 100)]);
        $this->assertSame(0, count($this->sent), 'yönetim kapattı');
        $this->loginAsAdmin();
        $page = $this->request('GET', '/yonetim/ayarlar');
        $this->assertContains('SMS: Kargoya verildi', $page->body);
        $this->assertTrue((bool) preg_match('/name="shop__sms_shipped" value="1" checked/', $page->body), 'ayar yokken açık görünür');
        $this->request('POST', '/cikis');

        // üye müşteri hesabından kapatır
        $app->settings()->set('shop.sms_paid', '1');
        $this->request('POST', '/hesabim/kayit', ['first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'email' => 'ayse@test.local',
            'password' => 'gizli-sifre-1', 'password_confirm' => 'gizli-sifre-1', 'accept_kvkk' => '1']);
        $cid = (int) $app->db()->value("SELECT id FROM customers WHERE email = 'ayse@test.local'");
        $this->assertTrue($cid > 0);
        $this->assertContains('SMS ile de bildir', $this->request('GET', '/hesabim/bildirimler')->body);
        $this->request('POST', '/hesabim/bildirimler', []);
        $this->assertSame(0, (int) $app->db()->value('SELECT notify_order_sms FROM customers WHERE id = ?', [$cid]));
        $o = $this->order($app, [$this->product($app, $a, 'Ürün B', 100)]);
        $this->assertSame($cid, (int) $o['customer_id']);
        $this->assertSame(0, count($this->sent));
    }
}
