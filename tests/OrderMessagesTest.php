<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\App;
use Sp\Tests\Support\MarketHelpers;

require_once __DIR__ . '/support/MarketHelpers.php';

/** Müşteri-satıcı mesajlaşması: sipariş paketi üzerinden, iletişim bilgisi gizlenerek, yönetimin görebildiği yazışma. */
final class OrderMessagesTest extends TestCase
{
    use MarketHelpers;

    /** @return array{0: App, 1: array, 2: int, 3: int} [app, sipariş, paket, satıcı] */
    private function setup2(): array
    {
        $app = $this->market();
        $vid = $this->vendor($app, 'Mesaj Satici', '6666666666');
        $pid = $this->product($app, $vid, 'Bambu Tabak', 150);
        $o = $this->order($app, [$pid]);
        $vo = (int) $app->db()->value('SELECT id FROM vendor_orders WHERE order_id = ? AND vendor_id = ?', [(int) $o['id'], $vid]);
        return [$app, $o, $vo, $vid];
    }

    private function sellerLogin(App $app, int $vid): void
    {
        $email = (string) $app->db()->value('SELECT email FROM vendor_users WHERE vendor_id = ?', [$vid]);
        $this->assertSame(302, $this->request('POST', '/satici-paneli/giris', ['email' => $email, 'password' => 'satici-sifre-123'])->status);
    }

    public function testCustomerAndSellerExchangeMessages(): void
    {
        [$app, $o, $vo, $vid] = $this->setup2();
        $page = $this->request('GET', '/siparis/' . $o['track_token'])->body;
        $this->assertContains('Satıcıya mesaj yaz', $page);
        $r = $this->request('POST', '/siparis/' . $o['track_token'] . '/mesaj/' . $vo, ['body' => 'Merhaba, hediye paketi yapabilir misiniz?']);
        $this->assertSame(302, $r->status);
        $this->assertSame(1, (int) $app->db()->value("SELECT COUNT(*) FROM order_messages WHERE vendor_order_id = ? AND sender = 'customer'", [$vo]));

        $this->sellerLogin($app, $vid);
        $list = $this->request('GET', '/satici-paneli/mesajlar')->body;
        $this->assertContains('hediye paketi', $list);
        $this->assertContains('okunmamış', $list);
        $this->assertSame(302, $this->request('POST', '/satici-paneli/mesajlar/' . $vo, ['body' => 'Elbette, ücretsiz hediye paketi yapıyoruz.'])->status);
        $this->assertSame(0, (int) $app->db()->value("SELECT COUNT(*) FROM order_messages WHERE vendor_order_id = ? AND sender = 'customer' AND read_at IS NULL", [$vo]));

        $page = $this->request('GET', '/siparis/' . $o['track_token'])->body;
        $this->assertContains('ücretsiz hediye paketi', $page);
    }

    public function testContactDetailsAreHidden(): void
    {
        [$app, $o, $vo] = $this->setup2();
        $this->request('POST', '/siparis/' . $o['track_token'] . '/mesaj/' . $vo, ['body' => 'Beni 0532 123 45 67 numaradan arayın ya da ali.veli@ornek.com adresine yazın, www.ucuzsite.com da var']);
        $body = (string) $app->db()->value('SELECT body FROM order_messages WHERE vendor_order_id = ?', [$vo]);
        foreach (['0532', '123 45 67', 'ali.veli@ornek.com', 'ucuzsite'] as $t) {
            $this->assertNotContains($t, $body, $t);
        }
        $this->assertContains('[gizlendi]', $body);
    }

    public function testOtherSellerCannotReadAndAdminCanReview(): void
    {
        [$app, $o, $vo] = $this->setup2();
        $this->request('POST', '/siparis/' . $o['track_token'] . '/mesaj/' . $vo, ['body' => 'Kargo ne zaman çıkar acaba?']);
        $other = $this->vendor($app, 'Diger Satici', '7777777777');
        $this->sellerLogin($app, $other);
        $this->assertNotContains('Kargo ne zaman', $this->request('GET', '/satici-paneli/mesajlar')->body);
        $this->assertTrue($this->request('GET', '/satici-paneli/mesajlar/' . $vo)->status !== 200);
        $this->request('POST', '/satici-paneli/mesajlar/' . $vo, ['body' => 'Başkasının siparişine yazıyorum.']);
        $this->assertSame(0, (int) $app->db()->value("SELECT COUNT(*) FROM order_messages WHERE sender = 'seller'"));
        // müşteri de başka siparişin paketine yazamaz
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM order_messages'));

        $this->loginAsAdmin();
        $this->assertContains('Kargo ne zaman', $this->request('GET', '/yonetim/satici-mesajlari')->body);
    }
}
