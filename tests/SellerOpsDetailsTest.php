<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

final class SellerOpsDetailsTest extends TestCase
{
    use Support\MarketHelpers;

    public function testMaxQtyPerOrderInCartAndProductPage(): void
    {
        $app = $this->market();
        $a = $this->vendor($app, 'Satıcı A', '1111111111');
        $pid = $this->product($app, $a, 'Sınırlı Ürün', 100);
        $app->db()->update('products', ['max_qty' => 2, 'barcode' => '8690000000017'], ['id' => $pid]);
        $app->container->get('catalog')->flush();
        $cart = $app->container->get('cart');
        $this->assertSame(null, $cart->add($pid, 0, 2));
        $this->assertSame('Bu üründen bir siparişte en fazla 2 adet alabilirsiniz.', $cart->add($pid, 0, 1));
        $item = (int) $app->db()->value('SELECT id FROM cart_items WHERE product_id = ?', [$pid]);
        $this->assertContains('en fazla 2 adet', (string) $cart->setQty($item, 5));
        $this->assertSame(2, (int) $app->db()->value('SELECT qty FROM cart_items WHERE id = ?', [$item]));

        $url = (string) parse_url(\Sp\Modules\Catalog\Catalog::productUrl($app->container->get('catalog')->find($pid)), PHP_URL_PATH);
        $page = $this->request('GET', $url)->body;
        $this->assertContains('Bir siparişte en fazla 2 adet', $page);
        $this->assertContains('<th>Barkod</th><td>8690000000017</td>', $page);
    }

    public function testShipNoteAndSeparateReturnAddressUsedForReturns(): void
    {
        $app = $this->market();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        $this->request('POST', '/satici-paneli/magaza', ['phone' => '0212 000 00 00', 'city' => 'İstanbul', 'district' => 'Şişli', 'address' => 'Merkez Ofis Cad. 1',
            'ship_note' => 'Saat 14:00e kadar verilen siparişler aynı gün kargoda', 'return_name' => 'Depo Sorumlusu', 'return_phone' => '0262 111 22 33',
            'return_city' => 'Kocaeli', 'return_district' => 'Gebze', 'return_address' => 'Lojistik Merkezi B Blok']);
        $v = $app->db()->first('SELECT * FROM vendors WHERE id = ?', [$a]);
        $this->assertSame('Lojistik Merkezi B Blok', $v['return_address']);
        $pid = $this->product($app, $a, 'Notlu Ürün', 300);
        $url = (string) parse_url(\Sp\Modules\Catalog\Catalog::productUrl($app->container->get('catalog')->find($pid)), PHP_URL_PATH);
        $this->assertContains('Satıcının notu:', $this->request('GET', $url)->body);

        // iade onayında müşteriye ayrı iade adresi gider
        $this->request('POST', '/satici-paneli/cikis');
        $o = $this->order($app, [$pid]);
        $vo = (int) $app->db()->value('SELECT id FROM vendor_orders WHERE order_id = ?', [$o['id']]);
        $split = $app->container->get('vendor.split');
        $split->setStatus($vo, 'shipped', ['tracking_number' => 'K1']);
        $split->setStatus($vo, 'delivered');
        $item = (int) $app->db()->value('SELECT id FROM order_items WHERE order_id = ?', [$o['id']]);
        $this->request('POST', '/siparis/' . $o['track_token'] . '/iade', ['items' => [$item => '1'], 'type' => 'return', 'reason' => 'Vazgeçtim']);
        $rr = (int) $app->db()->value('SELECT id FROM return_requests');
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        $this->request('POST', '/satici-paneli/iadeler/' . $rr, ['action' => 'approve']);
        $html = (string) end($app->mailer()->sent)['html'];
        $this->assertContains('Lojistik Merkezi B Blok', $html);
        $this->assertContains('Depo Sorumlusu', $html);
        $this->assertNotContains('Merkez Ofis Cad. 1', $html);
    }

    public function testSellerOrderTabsAwaitingLateUndelivered(): void
    {
        $app = $this->market();
        $a = $this->vendor($app, 'Satıcı A', '3333333333');
        $o = $this->order($app, [$this->product($app, $a, 'Sekme Ürünü', 100)]);
        $vo = (int) $app->db()->value('SELECT id FROM vendor_orders WHERE order_id = ?', [$o['id']]);
        $app->db()->update('vendor_orders', ['status' => 'processing', 'ship_by' => date('Y-m-d H:i:s', time() - 3600)], ['id' => $vo]);
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        $list = $this->request('GET', '/satici-paneli/siparisler')->body;
        $this->assertContains('Ödemesi beklenen (0)', $list);
        $this->assertContains('Geciken (1)', $list);
        $this->assertContains('Teslim edilemeyen (0)', $list);
        $late = $this->request('GET', '/satici-paneli/siparisler?durum=geciken')->body;
        $number = (string) $app->db()->value('SELECT number FROM vendor_orders WHERE id = ?', [$vo]);
        $this->assertContains($number, $late);
        $this->assertNotContains($number, $this->request('GET', '/satici-paneli/siparisler?durum=teslim-edilemedi')->body);
        $app->db()->update('vendor_orders', ['status' => 'pending'], ['id' => $vo]);
        $this->assertContains($number, $this->request('GET', '/satici-paneli/siparisler?durum=pending')->body);
        $this->assertNotContains($number, $this->request('GET', '/satici-paneli/siparisler')->body, 'ödemesi beklenen tümünde görünmez');
    }
}
