<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/TestGateway.php';

use Sp\Core\App;
use Sp\Core\Http\Client;
use Sp\Modules\Shop\Payment\PaymentResult;
use Sp\Tests\Support\TestGateway;

/** Para iadesi (elle ve iyzico/PayTR ile), müşteri ve satıcı kalem iptali, satıcı iade ekranı, iade edilemeyen kategori, kendiliğinden onay. */
final class ReturnsRefundsTest extends TestCase
{
    /** @var list<array{url: string, body: string}> */
    private array $calls = [];

    private function market(array $extra = []): App
    {
        $app = $this->installedApp(array_merge(['system', 'media', 'catalog', 'storefront', 'shop', 'shipping', 'vendor'], $extra));
        $app->events()->on('shop.payment_gateways', function (array $list) {
            $list[] = new TestGateway();
            return $list;
        });
        $s = $app->settings();
        $s->set('mail.admin_to', 'yonetim@test.local');
        $s->set('vendor.two_factor', '0');
        $s->set('store.free_shipping_limit', '0');
        $s->set('store.shipping_fee', '0');
        return $app;
    }

    private function pdf(): array
    {
        $p = sys_get_temp_dir() . '/rr-' . bin2hex(random_bytes(4)) . '.pdf';
        file_put_contents($p, "%PDF-1.4\n%%EOF\n");
        return ['name' => 'b.pdf', 'type' => 'application/pdf', 'tmp_name' => $p, 'error' => UPLOAD_ERR_OK, 'size' => filesize($p)];
    }

    private function vendor(App $app, string $name, string $tax): int
    {
        $v = $app->container->get('vendors');
        $id = $v->apply(['name' => $name, 'type' => 'company', 'legal_name' => $name . ' Ltd. Şti.', 'tax_office' => 'Kadıköy', 'tax_number' => $tax, 'contact_name' => 'Ali Veli',
            'email' => slugify($name) . '@satici.test', 'phone' => '0532 111 22 33', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Depo Sok. 7',
            'iban' => 'TR330006100519786457841326', 'iban_holder' => $name, 'password' => 'satici-sifre-123'], ['tax_plate' => $this->pdf(), 'signature' => $this->pdf()], '127.0.0.1');
        $v->approve($id, 1);
        return $id;
    }

    private function product(App $app, int $vid, string $name, float $price, int $cat = 0): int
    {
        $id = $app->container->get('catalog')->save(['name' => $name, 'price' => $price, 'stock' => 10, 'track_stock' => 1, 'active' => 1] + ($cat ? ['category_id' => $cat] : []));
        $app->db()->update('products', ['vendor_id' => $vid, 'approval_status' => 'approved'], ['id' => $id]);
        return $id;
    }

    /** @param list<int> $pids */
    private function order(App $app, array $pids, string $method = 'test'): array
    {
        foreach ($pids as $p) {
            $this->request('POST', '/sepet/ekle', ['product_id' => (string) $p, 'qty' => '1']);
        }
        $this->request('POST', '/odeme', ['email' => 'musteri@test.local', 'bill_same' => '1', 'payment' => 'test', 'accept_terms' => '1',
            'ship' => ['full_name' => 'Ayşe Yılmaz', 'phone' => '0532 000 00 00', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Örnek Mah. Deneme Sok. 5', 'postcode' => '34000']]);
        $o = $app->db()->first('SELECT * FROM orders ORDER BY id DESC LIMIT 1');
        $app->container->get('orders')->applyPayment(new PaymentResult($o['number'], true, 'T1', (float) $o['grand_total']));
        if ($method !== 'test') {
            $app->db()->update('orders', ['payment_method' => $method], ['id' => $o['id']]);
        }
        return $app->container->get('orders')->find((int) $o['id']);
    }

    private function http(App $app, callable $responder): void
    {
        $this->calls = [];
        $app->container->instance('http', new Client(function ($m, $url, $h, $body) use ($responder) {
            $this->calls[] = ['url' => $url, 'body' => $body];
            return $responder($url, $body);
        }));
    }

    public function testManualRefundCapAndIdempotency(): void
    {
        $app = $this->market();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $o = $this->order($app, [$this->product($app, $a, 'Ürün', 300)]);
        $refunds = $app->container->get('refunds');
        $this->assertSame(300.0, $refunds->remaining((int) $o['id']));
        $rf = $refunds->refund((int) $o['id'], 100, 'Deneme', 'admin', 'admin:1');
        $this->assertSame('pending', $rf['status'], 'test ödemesinin otomatik iadesi yok: elle yapılacak');
        $this->assertSame($rf['id'], $refunds->refund((int) $o['id'], 100, 'Deneme', 'admin', 'admin:1')['id'], 'aynı anahtarla ikinci iade yok');
        $this->assertSame(200.0, $refunds->remaining((int) $o['id']));
        $this->assertSame(200.0, (float) $refunds->refund((int) $o['id'], 999, 'Fazla', 'admin', 'admin:2')['amount'], 'ödenenden fazla iade yok');
        $this->assertSame(null, $refunds->refund((int) $o['id'], 10, 'Yok', 'admin', 'admin:3'));
        $this->loginAsAdmin();
        $this->assertContains('Yapılacak', $this->request('GET', '/yonetim/para-iadeleri')->body);
        $this->request('POST', '/yonetim/para-iadeleri/' . $rf['id'] . '/yapildi', ['note' => 'Havale 123']);
        $this->assertSame('partially_refunded', $app->db()->value('SELECT payment_status FROM orders WHERE id = ?', [$o['id']]));
        $this->assertContains('Para iadeniz yapıldı', end($app->mailer()->sent)['subject']);
    }

    public function testIyzicoAndPaytrRefunds(): void
    {
        $app = $this->market(['iyzico', 'paytr']);
        $s = $app->settings();
        $s->set('pay.iyzico.enabled', '1');
        $s->set('pay.iyzico.api_key', 'key');
        $s->setSecret('pay.iyzico.secret_key', 'secret');
        $s->set('pay.paytr.enabled', '1');
        $s->set('pay.paytr.merchant_id', '111');
        $s->setSecret('pay.paytr.merchant_key', 'mkey');
        $s->setSecret('pay.paytr.merchant_salt', 'msalt');
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $o = $this->order($app, [$this->product($app, $a, 'Bir', 100), $this->product($app, $a, 'İki', 50)], 'iyzico');
        $app->db()->update('orders', ['payment_ref' => 'PAY1', 'payment_data' => json_encode(['paymentId' => 'PAY1', 'tx' => [['id' => 'T1', 'paid' => 100], ['id' => 'T2', 'paid' => 50]]])], ['id' => $o['id']]);
        $this->http($app, fn() => ['status' => 200, 'body' => '{"status":"success","paymentId":"PAY1","refundHostReference":"R"}']);
        $rf = $app->container->get('refunds')->refund((int) $o['id'], 120, 'Kısmi', 'admin', 'admin:iyz');
        $this->assertSame('done', $rf['status']);
        $this->assertSame(2, count($this->calls), '120 TL iki ödeme kalemine dağıtılır');
        $b1 = json_decode($this->calls[0]['body'], true);
        $b2 = json_decode($this->calls[1]['body'], true);
        $this->assertContains('/payment/refund', $this->calls[0]['url']);
        $this->assertSame(['T1', '100.00'], [$b1['paymentTransactionId'], $b1['price']]);
        $this->assertSame(['T2', '20.00'], [$b2['paymentTransactionId'], $b2['price']]);
        $this->assertSame('partially_refunded', $app->db()->value('SELECT payment_status FROM orders WHERE id = ?', [$o['id']]));
        // kalem bilgisi yoksa V2 (paymentId)
        $app->db()->update('orders', ['payment_data' => json_encode(['paymentId' => 'PAY1'])], ['id' => $o['id']]);
        $this->calls = [];
        $app->container->get('refunds')->refund((int) $o['id'], 10, 'V2', 'admin', 'admin:iyz2');
        $this->assertContains('/v2/payment/refund', $this->calls[0]['url']);
        $this->assertSame('PAY1', json_decode($this->calls[0]['body'], true)['paymentId']);

        // PayTR: imzalı iade isteği, reddedilirse "reddetti" ve yönetime e-posta
        $o2 = $this->order($app, [$this->product($app, $a, 'Üç', 80)], 'paytr');
        $app->db()->update('orders', ['payment_ref' => 'SP' . $o2['id']], ['id' => $o2['id']]);
        $this->http($app, fn() => ['status' => 200, 'body' => '{"status":"error","err_no":"006","err_msg":"Toplam iade tutari odeme tutarini asiyor"}']);
        $rf = $app->container->get('refunds')->refund((int) $o2['id'], 80, 'İptal', 'admin', 'admin:ptr');
        $this->assertSame('failed', $rf['status']);
        $this->assertContains('006', $rf['message']);
        parse_str($this->calls[0]['body'], $p);
        $this->assertSame('https://www.paytr.com/odeme/iade', $this->calls[0]['url']);
        $this->assertSame('80.00', $p['return_amount']);
        $this->assertSame(base64_encode(hash_hmac('sha256', '111' . 'SP' . $o2['id'] . '80.00' . 'msalt', 'mkey', true)), $p['paytr_token']);
        $this->assertContains('Yapılacak para iadesi', end($app->mailer()->sent)['subject']);
        $this->http($app, fn() => ['status' => 200, 'body' => '{"status":"success","merchant_oid":"x","return_amount":"80.00"}']);
        $this->assertSame('done', $app->container->get('refunds')->attempt((int) $rf['id'])['status'], 'yeniden deneme');
    }

    public function testCustomerAndSellerItemCancel(): void
    {
        $app = $this->market();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $b = $this->vendor($app, 'Satıcı B', '3333333333');
        $p1 = $this->product($app, $a, 'A Bir', 100);
        $p2 = $this->product($app, $a, 'A İki', 60);
        $p3 = $this->product($app, $b, 'B Bir', 40);
        $o = $this->order($app, [$p1, $p2, $p3]);
        $items = [];
        foreach ($app->db()->all('SELECT id, name FROM order_items WHERE order_id = ?', [$o['id']]) as $i) {
            $items[$i['name']] = (int) $i['id'];
        }
        $page = $this->request('GET', '/siparis/' . $o['track_token']);
        $this->assertContains('Kargoya verilmemiş ürünleri iptal et', $page->body);
        // müşteri A paketinden bir ürünü iptal eder: kısmi iptal
        $this->request('POST', '/siparis/' . $o['track_token'] . '/iptal', ['items' => [(string) $items['A İki']], 'reason' => 'Vazgeçtim']);
        $voA = $app->db()->first('SELECT * FROM vendor_orders WHERE order_id = ? AND vendor_id = ?', [$o['id'], $a]);
        $this->assertSame('processing', $voA['status']);
        $this->assertSame(100.0, (float) $voA['items_total']);
        $this->assertSame(10, (int) $app->db()->value('SELECT stock FROM products WHERE id = ?', [$p2]), 'stok geri eklendi');
        $this->assertSame(60.0, (float) $app->db()->value("SELECT amount FROM refunds WHERE ref = ?", ['cancel:item:' . $items['A İki']]));
        $this->assertContains('Müşteri ürün iptal etti', implode(' ', array_column($app->mailer()->sent, 'subject')));
        // satıcı B kendi paketindeki tek ürünü iptal eder: paket iptal
        $voB = (int) $app->db()->value('SELECT id FROM vendor_orders WHERE order_id = ? AND vendor_id = ?', [$o['id'], $b]);
        $err = $app->container->get('vendor.cancel')->cancelItems((int) $o['id'], [$items['A Bir']], 'Stokta kalmadı', 'seller', $b);
        $this->assertSame('İptal edilecek ürün seçin.', $err, 'başka satıcının kalemi iptal edilemez');
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-b@satici.test', 'password' => 'satici-sifre-123']);
        $this->request('POST', '/satici-paneli/siparisler/' . $voB . '/kalem-iptal', ['items' => [(string) $items['B Bir']], 'reason' => 'Stokta kalmadı']);
        $this->assertSame('cancelled', $app->db()->value('SELECT status FROM vendor_orders WHERE id = ?', [$voB]));
        $this->assertSame(40.0, (float) $app->db()->value("SELECT amount FROM refunds WHERE ref = ?", ['package:' . $voB]));
        // kargodaki ürün iptal edilemez
        $app->container->get('vendor.split')->setStatus((int) $voA['id'], 'shipped', ['tracking_number' => 'K1']);
        $this->request('POST', '/siparis/' . $o['track_token'] . '/iptal', ['items' => [(string) $items['A Bir']], 'reason' => 'Vazgeçtim']);
        $this->assertSame(0, (int) $app->db()->value('SELECT cancelled FROM order_items WHERE id = ?', [$items['A Bir']]));
        $this->assertSame(100.0, $app->container->get('refunds')->remaining((int) $o['id']));
    }

    public function testSellerReturnFlowAndRules(): void
    {
        $app = $this->market();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $hyg = (int) $app->db()->value("SELECT id FROM categories WHERE parent_id > 0 ORDER BY id LIMIT 1");
        $app->db()->update('categories', ['no_return' => 1], ['id' => $hyg]);
        $p1 = $this->product($app, $a, 'Kulaklık', 500);
        $p2 = $this->product($app, $a, 'Diş fırçası', 50, $hyg);
        $o = $this->order($app, [$p1, $p2]);
        $vo = (int) $app->db()->value('SELECT id FROM vendor_orders WHERE order_id = ?', [$o['id']]);
        $split = $app->container->get('vendor.split');
        $split->setStatus($vo, 'shipped', ['tracking_number' => 'K1']);
        $split->setStatus($vo, 'delivered');
        $items = [];
        foreach ($app->db()->all('SELECT id, name FROM order_items WHERE order_id = ?', [$o['id']]) as $i) {
            $items[$i['name']] = (int) $i['id'];
        }
        // hijyen ürünü "vazgeçtim" ile iade edilemez
        $this->request('POST', '/siparis/' . $o['track_token'] . '/iade', ['items' => [$items['Diş fırçası'] => '1'], 'type' => 'return', 'reason' => 'Vazgeçtim']);
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM return_requests'));
        $this->request('POST', '/siparis/' . $o['track_token'] . '/iade', ['items' => [$items['Kulaklık'] => '1'], 'type' => 'return', 'reason' => 'Hasarlı / kusurlu geldi'],
            [], '', ['photos' => $this->fakeImage(300, 300, 'hasar.png')]);
        $rr = $app->db()->first('SELECT * FROM return_requests');
        $this->assertSame(1, count(json_decode($rr['photos'], true)));
        $this->assertContains('Yeni iade talebi', implode(' ', array_column($app->mailer()->sent, 'subject')), 'satıcıya bildirim');

        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        $list = $this->request('GET', '/satici-paneli/iadeler');
        $this->assertContains('Kulaklık', $list->body);
        $this->assertSame(200, $this->request('GET', '/satici-paneli/iadeler/' . $rr['id'] . '/foto/0')->status);
        $this->request('POST', '/satici-paneli/iadeler/' . $rr['id'], ['action' => 'reject']);
        $this->assertSame('requested', $app->db()->value('SELECT status FROM return_requests'), 'ret sebebi zorunlu');
        $this->request('POST', '/satici-paneli/iadeler/' . $rr['id'], ['action' => 'approve']);
        $this->assertSame('approved', $app->db()->value('SELECT status FROM return_requests'));
        $this->assertContains('Depo Sok. 7', end($app->mailer()->sent)['html'], 'müşteriye iade adresi');
        $this->request('POST', '/satici-paneli/iadeler/' . $rr['id'], ['action' => 'received']);
        $this->request('POST', '/satici-paneli/iadeler/' . $rr['id'], ['action' => 'complete']);
        $this->assertSame('refunded', $app->db()->value('SELECT status FROM return_requests'));
        $this->assertSame(500.0, (float) $app->db()->value("SELECT amount FROM refunds WHERE ref = ?", ['return:' . $rr['id']]));
        $this->assertSame(1, (int) $app->db()->value("SELECT COUNT(*) FROM vendor_ledger WHERE vendor_id = ? AND type = 'refund'", [$a]), 'hakedişten düşüm');

        // yanıtlanmayan talep 48 saat sonra kendiliğinden onaylanır
        $this->request('POST', '/siparis/' . $o['track_token'] . '/iade', ['items' => [$items['Diş fırçası'] => '1'], 'type' => 'return', 'reason' => 'Yanlış ürün geldi']);
        $id2 = (int) $app->db()->value("SELECT id FROM return_requests WHERE status = 'requested'");
        $this->assertTrue($id2 > 0, 'kusurlu/yanlış üründe hijyen ürünü de iade edilir');
        $app->db()->update('return_requests', ['created_at' => date('Y-m-d H:i:s', time() - 49 * 3600)], ['id' => $id2]);
        $this->assertSame(1, \Sp\Modules\Vendor\Module::autoApproveReturns($app));
        $this->assertSame(['approved', 'auto'], array_values($app->db()->first('SELECT status, decided_by FROM return_requests WHERE id = ?', [$id2])));
    }

    public function testAdminFullCancelRefundsRemaining(): void
    {
        $app = $this->market();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $o = $this->order($app, [$this->product($app, $a, 'Ürün', 250)]);
        $app->container->get('orders')->setStatus((int) $o['id'], 'cancelled', 'Müşteri aradı', true);
        $this->assertSame(250.0, (float) $app->db()->value('SELECT SUM(amount) FROM refunds WHERE order_id = ?', [$o['id']]));
        $this->assertSame(0.0, $app->container->get('refunds')->remaining((int) $o['id']));
    }
}
