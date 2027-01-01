<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/TestGateway.php';

use Sp\Core\App;
use Sp\Modules\Shop\Payment\PaymentResult;
use Sp\Tests\Support\TestGateway;

/** Yönetimden satıcı ekleme ve satıcı silme (işlem kaydı yoksa tamamen, varsa kapatıp arşivleme). */
final class VendorAdminManageTest extends TestCase
{
    private function marketApp(): App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'shipping', 'vendor']);
        $app->events()->on('shop.payment_gateways', function (array $list) {
            $list[] = new TestGateway();
            return $list;
        });
        $s = $app->settings();
        $s->set('vendor.two_factor', '0');
        $s->set('vendor.cargo_cost', '30');
        $s->set('vendor.cargo_code', 'RAF-1');
        $s->set('mail.admin_to', 'yonetim@test.local');
        return $app;
    }

    /** @return array<string, string> */
    private function form(array $extra = []): array
    {
        return $extra + ['name' => 'Gama Elektronik', 'type' => 'company', 'legal_name' => 'Gama Elektronik Ltd. Şti.', 'tax_office' => 'Kadıköy', 'tax_number' => '3333333333',
            'contact_name' => 'Ayşe Demir', 'email' => 'gama@satici.test', 'phone' => '0532 111 22 33', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Deneme Mah. 1',
            'iban' => 'TR33 0006 1005 1978 6457 8413 26', 'iban_holder' => 'Gama Elektronik Ltd. Şti.', 'password' => '', 'main_category_id' => '0'];
    }

    private function pdf(): array
    {
        $path = sys_get_temp_dir() . '/vm-' . bin2hex(random_bytes(4)) . '.pdf';
        file_put_contents($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
        return ['name' => 'b.pdf', 'type' => 'application/pdf', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => filesize($path)];
    }

    private function appliedVendor(App $app, string $name, string $tax, string $email): int
    {
        $vendors = $app->container->get('vendors');
        $in = $this->form(['name' => $name, 'tax_number' => $tax, 'email' => $email, 'password' => 'satici-sifre-123', 'password_confirm' => 'satici-sifre-123',
            'accept_contract' => '1', 'accept_kvkk' => '1']);
        $id = $vendors->apply($in, ['tax_plate' => $this->pdf(), 'signature' => $this->pdf()], '127.0.0.1');
        $this->assertSame(null, $vendors->approve($id, 1));
        return $id;
    }

    public function testAdminCreatesApprovedVendorAndSellerAcceptsContract(): void
    {
        $app = $this->marketApp();
        $db = $app->db();
        $this->loginAsAdmin();
        $list = $this->request('GET', '/yonetim/saticilar');
        $this->assertContains('/yonetim/saticilar/yeni', $list->body);
        $this->assertSame(200, $this->request('GET', '/yonetim/saticilar/yeni')->status);

        $bad = $this->request('POST', '/yonetim/saticilar/yeni', $this->form(['iban' => 'TR12']));
        $this->assertSame(422, $bad->status);
        $this->assertContains('IBAN geçersiz', $bad->body);
        $this->assertContains('Gama Elektronik', $bad->body, 'girilenler formda kalır');

        $ok = $this->request('POST', '/yonetim/saticilar/yeni', $this->form(['send_mail' => '1']));
        $this->assertSame(302, $ok->status);
        $v = $db->first("SELECT * FROM vendors WHERE email = 'gama@satici.test'");
        $this->assertSame('approved', $v['status']);
        $this->assertSame('bekliyor', $v['contract_version'], 'sözleşmeyi satıcı kendisi onaylayacak');
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM vendor_users WHERE vendor_id = ? AND role = ?', [$v['id'], 'owner']));
        $detail = $this->request('GET', '/yonetim/saticilar/' . $v['id']);
        $this->assertContains('Giriş şifresi', $detail->body);
        $this->assertTrue((bool) preg_match('/Giriş şifresi \(yalnızca şimdi gösteriliyor, not alın\): ([A-Za-z0-9]{14})/', $detail->body, $m), 'üretilen şifre bir kez gösterilir');
        $mail = array_values(array_filter($app->mailer()->sent, fn($x) => $x['to'] === 'gama@satici.test'));
        $this->assertContains('Rafımda satıcı hesabınız açıldı', $mail[0]['subject']);
        $this->assertContains('/satici-paneli/sifre-yenile/', $mail[0]['html']);
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM activity_log WHERE action = 'vendor.created_by_admin'"));
        // aynı vergi numarasıyla ikinci kez eklenemez
        $dup = $this->request('POST', '/yonetim/saticilar/yeni', $this->form(['email' => 'baska@satici.test']));
        $this->assertSame(422, $dup->status);

        // satıcı üretilen şifreyle girer, önce sözleşmeyi onaylar
        $this->assertSame(302, $this->request('POST', '/satici-paneli/giris', ['email' => 'gama@satici.test', 'password' => $m[1]])->status);
        $dash = $this->request('GET', '/satici-paneli');
        $this->assertSame(302, $dash->status);
        $this->assertContains('/satici-paneli/sozlesme', (string) ($dash->headers['Location'] ?? ''));
        $this->assertSame(302, $this->request('GET', '/satici-paneli/urunler')->status, 'sözleşmesiz ürün eklenemez');
        $this->assertContains('iki kutuyu', $this->request('POST', '/satici-paneli/sozlesme', ['accept_contract' => '1'])->body);
        $this->assertSame(302, $this->request('POST', '/satici-paneli/sozlesme', ['accept_contract' => '1', 'accept_kvkk' => '1'])->status);
        $this->assertSame('1', (string) $db->value('SELECT contract_version FROM vendors WHERE id = ?', [$v['id']]));
        $this->assertNotSame(null, $db->value('SELECT contract_accepted_at FROM vendors WHERE id = ?', [$v['id']]));
        $this->assertSame(200, $this->request('GET', '/satici-paneli')->status);
    }

    public function testVendorWithoutActivityIsDeletedCompletely(): void
    {
        $app = $this->marketApp();
        $db = $app->db();
        $id = $this->appliedVendor($app, 'Delta Mağaza', '4444444444', 'delta@satici.test');
        $pid = $app->container->get('catalog')->save(['name' => 'Delta Ürün', 'price' => 50, 'stock' => 3, 'active' => 1]);
        $db->update('products', ['vendor_id' => $id], ['id' => $pid]);
        $docs = $db->all('SELECT * FROM vendor_documents WHERE vendor_id = ?', [$id]);
        $paths = array_map(fn($d) => (string) $app->container->get('vendors')->documentPath($d), $docs);
        $this->assertTrue(is_file($paths[0]));
        $this->assertSame('delete', $app->container->get('vendors')->deletionPlan($id)['mode']);

        $this->loginAsAdmin();
        $page = $this->request('GET', '/yonetim/saticilar/' . $id);
        $this->assertContains('Satıcıyı sil', $page->body);
        $this->assertContains('tamamen silinir', $page->body);
        $wrong = $this->request('POST', "/yonetim/saticilar/$id/sil", ['confirm' => 'evet']);
        $this->assertSame(302, $wrong->status);
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM vendors WHERE id = ?', [$id]), 'onaysız silinmez');

        $ok = $this->request('POST', "/yonetim/saticilar/$id/sil", ['confirm' => 'sil', 'reason' => 'Deneme kaydı']);
        $this->assertSame(302, $ok->status);
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM vendors WHERE id = ?', [$id]), 'satıcı silinir: ' . (string) ($ok->headers['Location'] ?? '') . ' ' . json_encode($app->session()->get('_flash')));
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM vendor_users WHERE vendor_id = ?', [$id]));
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM vendor_documents WHERE vendor_id = ?', [$id]));
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM products WHERE id = ?', [$pid]));
        foreach ($paths as $p) {
            $this->assertFalse(is_file($p), 'belge dosyası silinir');
        }
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM activity_log WHERE action = 'vendor.deleted'"));
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM vendors WHERE is_platform = 1'), 'Rafımda mağazası yerinde');
        $platform = (int) $db->value('SELECT id FROM vendors WHERE is_platform = 1');
        $this->assertSame('none', $app->container->get('vendors')->deletionPlan($platform)['mode'], 'Rafımda mağazası silinemez');
    }

    public function testVendorWithSalesIsDeletedCompletelyOnlyAfterOpenWorkIsClosed(): void
    {
        $app = $this->marketApp();
        $db = $app->db();
        $id = $this->appliedVendor($app, 'Epsilon Mağaza', '5555555555', 'epsilon@satici.test');
        $pid = $app->container->get('catalog')->save(['name' => 'Epsilon Ürün', 'price' => 200, 'stock' => 5, 'track_stock' => 1, 'active' => 1]);
        $db->update('products', ['vendor_id' => $id], ['id' => $pid]);
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $pid, 'qty' => '1']);
        $this->request('POST', '/odeme', ['email' => 'musteri@test.local', 'bill_same' => '1', 'payment' => 'test', 'accept_terms' => '1',
            'ship' => ['full_name' => 'Ayşe Yılmaz', 'phone' => '0532 000 00 00', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Örnek Mah. 5', 'postcode' => '34000']]);
        $o = $db->first('SELECT * FROM orders ORDER BY id DESC LIMIT 1');
        $app->container->get('orders')->applyPayment(new PaymentResult($o['number'], true, 'TX1', (float) $o['grand_total']));
        $vendors = $app->container->get('vendors');

        $plan = $vendors->deletionPlan($id);
        $this->assertSame('delete', $plan['mode']);
        $this->assertContains('açık sipariş', implode(' ', $plan['blockers']));
        $this->loginAsAdmin();
        $page = $this->request('GET', '/yonetim/saticilar/' . $id);
        $this->assertContains('Önce kapanması gerekenler', $page->body);
        $this->request('POST', "/yonetim/saticilar/$id/sil", ['confirm' => 'SİL']);
        $this->assertSame('approved', (string) $db->value('SELECT status FROM vendors WHERE id = ?', [$id]), 'açık sipariş varken silinmez');

        // paket teslim edilir, hakediş ödenir: bakiye sıfır
        $vo = $db->first('SELECT * FROM vendor_orders WHERE vendor_id = ?', [$id]);
        $app->container->get('vendor.split')->setStatus((int) $vo['id'], 'shipped');
        $app->container->get('vendor.split')->setStatus((int) $vo['id'], 'delivered');
        $bal = $app->container->get('vendor.ledger')->balance($id);
        $this->assertTrue(abs($bal['total']) > 0);
        $this->assertContains('bakiye', implode(' ', $vendors->deletionPlan($id)['blockers']));
        $app->container->get('vendor.ledger')->record($id, 'payout', -$bal['total'], 'TEST-ODEME', 'Son ödeme');
        $this->assertSame([], $vendors->deletionPlan($id)['blockers']);

        $slug = (string) $db->value('SELECT slug FROM vendors WHERE id = ?', [$id]);
        $this->assertContains('geçmiş kayıtları da silinecek', $this->request('GET', '/yonetim/saticilar/' . $id)->body);
        $ok = $this->request('POST', "/yonetim/saticilar/$id/sil", ['confirm' => 'SİL', 'reason' => 'Satıcı ayrıldı']);
        $this->assertSame(302, $ok->status);
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM vendors WHERE id = ?', [$id]), 'tamamen silinir');
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM products WHERE id = ?', [$pid]));
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM vendor_users WHERE vendor_id = ?', [$id]));
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM vendor_orders WHERE vendor_id = ?', [$id]), 'paket kaydı silinir');
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM vendor_ledger WHERE vendor_id = ?', [$id]), 'cüzdan defteri silinir');
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM orders WHERE id = ?', [$o['id']]), 'müşterinin siparişi kalır');
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM order_items WHERE order_id = ? AND vendor_id <> 0', [$o['id']]));
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM activity_log WHERE action = 'vendor.deleted'"));
        $this->assertSame(404, $this->request('GET', '/magaza/' . $slug)->status);
        $login = $this->request('POST', '/satici-paneli/giris', ['email' => 'epsilon@satici.test', 'password' => 'satici-sifre-123']);
        $this->assertNotSame('/satici-paneli', parse_url((string) ($login->headers['Location'] ?? ''), PHP_URL_PATH), 'girişi kapanır');
        $this->assertSame(200, $this->request('GET', '/siparis/' . $o['track_token'])->status, 'müşteri eski siparişini görür');
    }
}
