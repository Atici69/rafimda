<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/TestGateway.php';

use Sp\Core\App;
use Sp\Modules\Shop\Payment\PaymentResult;
use Sp\Modules\Vendor\CargoRates;
use Sp\Tests\Support\TestGateway;

/** Desi tablosu, satıcı girişinde doğrulama kodu, IBAN değişikliği onayı ve günlük mutabakat. */
final class SellerSecurityTest extends TestCase
{
    private function app(): App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'shipping', 'vendor']);
        $app->events()->on('shop.payment_gateways', function (array $list) {
            $list[] = new TestGateway();
            return $list;
        });
        $app->settings()->set('mail.admin_to', 'yonetim@test.local');
        return $app;
    }

    private function pdf(): array
    {
        $p = sys_get_temp_dir() . '/ss-' . bin2hex(random_bytes(4)) . '.pdf';
        file_put_contents($p, "%PDF-1.4\n%%EOF\n");
        return ['name' => 'b.pdf', 'type' => 'application/pdf', 'tmp_name' => $p, 'error' => UPLOAD_ERR_OK, 'size' => filesize($p)];
    }

    private function vendor(App $app, string $email = 'guvenli@satici.test'): int
    {
        $vendors = $app->container->get('vendors');
        $id = $vendors->apply(['name' => 'Güvenli Mağaza', 'type' => 'company', 'legal_name' => 'Güvenli Ticaret Ltd. Şti.', 'tax_office' => 'Kadıköy', 'tax_number' => '1234567890',
            'contact_name' => 'Ali Veli', 'email' => $email, 'phone' => '0532 111 22 33', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Deneme Mah. 1',
            'iban' => 'TR330006100519786457841326', 'iban_holder' => 'Güvenli Ticaret Ltd. Şti.', 'password' => 'satici-sifre-123'], ['tax_plate' => $this->pdf(), 'signature' => $this->pdf()], '127.0.0.1');
        $this->assertSame(null, $vendors->approve($id, 1));
        return $id;
    }

    private function code(App $app): string
    {
        $mail = end($app->mailer()->sent);
        $this->assertContains('giriş kodunuz', $mail['subject']);
        preg_match('/>(\d{6})</', $mail['html'], $m);
        return $m[1] ?? '';
    }

    public function testDesiTableCost(): void
    {
        $app = $this->app();
        $app->settings()->set('vendor.cargo_cost', '40');
        $this->assertSame(40.0, CargoRates::cost(7.0), 'tablo yokken sabit bedel');
        CargoRates::save([['max' => '3', 'price' => '59,90'], ['max' => '1', 'price' => '49.90'], ['max' => '10', 'price' => '89.90'], ['max' => '', 'price' => '5']], 6.0);
        $this->assertSame([1.0, 3.0, 10.0], array_column(CargoRates::table(), 'max'), 'boş satır atılır, sıralanır');
        $this->assertSame(49.9, CargoRates::cost(0.2), 'desi en az 1');
        $this->assertSame(59.9, CargoRates::cost(2.5));
        $this->assertSame(89.9, CargoRates::cost(10.0));
        $this->assertSame(101.9, CargoRates::cost(11.2), 'son satırı aşan her desi için ek bedel (2 desi)');
    }

    public function testPackageCargoCostComesFromDesi(): void
    {
        $app = $this->app();
        CargoRates::save([['max' => '2', 'price' => '50'], ['max' => '10', 'price' => '80']], 0);
        $vid = $this->vendor($app);
        $pid = $app->container->get('catalog')->save(['name' => 'Ağır Ürün', 'price' => 1000, 'stock' => 5, 'track_stock' => 1, 'active' => 1, 'desi' => 3]);
        $app->db()->update('products', ['vendor_id' => $vid], ['id' => $pid]);
        $this->request('POST', '/sepet/ekle', ['product_id' => $pid, 'qty' => 2]);
        $r = $this->request('POST', '/odeme', ['email' => 'musteri@test.local', 'bill_same' => '1', 'payment' => 'test', 'accept_terms' => '1',
            'ship' => ['full_name' => 'Ayşe Yılmaz', 'phone' => '0532 000 00 00', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Örnek Mah. Deneme Sok. 5', 'postcode' => '34000']]);
        $this->assertSame(302, $r->status);
        $vo = $app->db()->first('SELECT * FROM vendor_orders WHERE vendor_id = ?', [$vid]);
        $this->assertSame(6.0, (float) $vo['desi']);
        $this->assertSame(80.0, (float) $vo['cargo_cost']);
    }

    public function testSellerLoginNeedsCode(): void
    {
        $app = $this->app();
        $this->vendor($app);
        $r = $this->request('POST', '/satici-paneli/giris', ['email' => 'guvenli@satici.test', 'password' => 'satici-sifre-123']);
        $this->assertSame(302, $r->status);
        $this->assertContains('/satici-paneli/dogrulama', $r->headers['Location'] ?? '');
        $this->assertSame(302, $this->request('GET', '/satici-paneli')->status, 'kod girilmeden panel açılmaz');
        $code = $this->code($app);
        $this->assertSame(6, strlen($code), 'SMS bağlı değilken kod e-postayla gelir');
        $wrong = $this->request('POST', '/satici-paneli/dogrulama', ['code' => $code === '111111' ? '222222' : '111111']);
        $this->assertContains('/satici-paneli/dogrulama', $wrong->headers['Location'] ?? '');
        $this->assertSame(302, $this->request('GET', '/satici-paneli')->status);
        $ok = $this->request('POST', '/satici-paneli/dogrulama', ['code' => $code]);
        $this->assertSame(302, $ok->status);
        $this->assertSame(200, $this->request('GET', '/satici-paneli')->status);
        // kod bir kez kullanılır
        $this->request('POST', '/satici-paneli/cikis');
        $this->assertContains('/satici-paneli/giris', $this->request('POST', '/satici-paneli/dogrulama', ['code' => $code])->headers['Location'] ?? '');

        // SMS firması bağlıysa kod telefona gider
        $sent = [];
        $app->events()->on('vendor.sms_send', function ($r, array $msg) use (&$sent) {
            $sent[] = $msg;
            return true;
        });
        $mails = count($app->mailer()->sent);
        $this->request('POST', '/satici-paneli/giris', ['email' => 'guvenli@satici.test', 'password' => 'satici-sifre-123']);
        $this->assertSame(1, count($sent));
        $this->assertSame('0532 111 22 33', $sent[0]['phone'], 'mağaza sahibinde başvurudaki telefon');
        $this->assertSame($mails, count($app->mailer()->sent), 'SMS gidince e-posta gitmez');

        // 5 hatalı denemeden sonra kod geçersiz olur
        for ($i = 0; $i < 5; $i++) {
            $this->request('POST', '/satici-paneli/dogrulama', ['code' => '000000']);
        }
        preg_match('/kodunuz: (\d{6})/', $sent[0]['text'], $m);
        $this->assertContains('/satici-paneli/giris', $this->request('POST', '/satici-paneli/dogrulama', ['code' => $m[1]])->headers['Location'] ?? '');
    }

    public function testIbanChangeNeedsApproval(): void
    {
        $app = $this->app();
        $app->settings()->set('vendor.two_factor', '0');
        $vid = $this->vendor($app);
        $this->request('POST', '/satici-paneli/giris', ['email' => 'guvenli@satici.test', 'password' => 'satici-sifre-123']);
        $this->assertContains('IBAN değiştir', $this->request('GET', '/satici-paneli/finans')->body);
        $noDoc = $this->request('POST', '/satici-paneli/finans/iban', ['iban' => 'TR32 0010 0099 9990 1234 5678 90', 'iban_holder' => 'Güvenli Ticaret Ltd. Şti.']);
        $this->assertSame(302, $noDoc->status);
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM vendor_change_requests'), 'belge olmadan talep alınmaz');
        $new = 'TR320010009999901234567890';
        $this->assertSame(null, \Sp\Modules\Vendor\Vendors::normalizeIban($new) === null ? 'x' : null, 'test IBAN geçerli olmalı');
        $before = count($app->mailer()->sent);
        $this->request('POST', '/satici-paneli/finans/iban', ['iban' => $new, 'iban_holder' => 'Güvenli Ticaret Ltd. Şti.'], [], '', ['document' => $this->pdf()]);
        $req = $app->db()->first('SELECT * FROM vendor_change_requests');
        $this->assertSame('pending', $req['status']);
        $this->assertSame('TR330006100519786457841326', $app->db()->value('SELECT iban FROM vendors WHERE id = ?', [$vid]), 'onaysız değişmez');
        $this->assertSame(['guvenli@satici.test', 'yonetim@test.local'], array_column(array_slice($app->mailer()->sent, $before), 'to'), 'kayıtlı adrese güvenlik uyarısı');
        $this->assertContains('inceleniyor', $this->request('GET', '/satici-paneli/finans')->body);

        $this->loginAsAdmin();
        $this->assertContains('IBAN değişikliği talebi', $this->request('GET', '/yonetim/saticilar/' . $vid)->body);
        $this->assertSame(200, $this->request('POST', '/yonetim/saticilar/iban-talebi/' . $req['id'], ['islem' => 'belge'])->status);
        $this->request('POST', '/yonetim/saticilar/iban-talebi/' . $req['id'], ['islem' => 'reddet', 'note' => '']);
        $this->assertSame('pending', $app->db()->value('SELECT status FROM vendor_change_requests'), 'ret sebebi zorunlu');
        $this->request('POST', '/yonetim/saticilar/iban-talebi/' . $req['id'], ['islem' => 'onayla']);
        $this->assertSame($new, $app->db()->value('SELECT iban FROM vendors WHERE id = ?', [$vid]));
        $this->assertSame('approved', $app->db()->value('SELECT status FROM vendor_change_requests'));
        $this->assertContains('onaylandı', end($app->mailer()->sent)['subject']);
    }

    public function testDailyReconciliation(): void
    {
        $app = $this->app();
        $rec = $app->container->get('vendor.reconciliation');
        $pid = $app->container->get('catalog')->save(['name' => 'Rafımda Ürünü', 'price' => 600, 'stock' => 5, 'track_stock' => 1, 'active' => 1]);
        $this->request('POST', '/sepet/ekle', ['product_id' => $pid, 'qty' => 1]);
        $this->request('POST', '/odeme', ['email' => 'musteri@test.local', 'bill_same' => '1', 'payment' => 'test', 'accept_terms' => '1',
            'ship' => ['full_name' => 'Ayşe Yılmaz', 'phone' => '0532 000 00 00', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Örnek Mah. Deneme Sok. 5', 'postcode' => '34000']]);
        $o = $app->db()->first('SELECT * FROM orders ORDER BY id DESC LIMIT 1');
        $app->container->get('orders')->applyPayment(new PaymentResult($o['number'], true, 'TX1', (float) $o['grand_total']));
        $total = (float) $app->db()->value('SELECT grand_total FROM orders WHERE id = ?', [$o['id']]);
        $today = date('Y-m-d');
        $row = $rec->daily(7)[0];
        $this->assertSame($today, $row['day']);
        $this->assertSame($total, $row['collected']);
        $this->assertSame($total, $row['diff'], 'yatan tutar girilmeden fark tahsilat kadar');
        $this->assertSame('İleri tarihli kayıt girilemez.', $rec->addSettlement(date('Y-m-d', strtotime('+3 days')), 'iyzico', 10, 0, '', 1));
        $this->loginAsAdmin();
        $this->request('POST', '/yonetim/mutabakat', ['day' => $today, 'provider' => 'iyzico', 'amount' => number_format($total - 15, 2, ',', ''), 'fee' => '15']);
        $row = $rec->daily(7)[0];
        $this->assertSame($total - 15, $row['settled']);
        $this->assertSame(0.0, $row['diff'], 'yatan + kesinti = tahsilat');
        $page = $this->request('GET', '/yonetim/mutabakat');
        $this->assertSame(200, $page->status);
        $this->assertContains('iyzico', $page->body);
        $this->assertSame(200, $this->request('GET', '/yonetim/desi-tablosu')->status);
        $this->request('POST', '/yonetim/desi-tablosu', ['max' => ['1', '5', ''], 'price' => ['45', '70', ''], 'extra' => '8']);
        $this->assertSame(70.0, CargoRates::cost(4.0));
    }
}
