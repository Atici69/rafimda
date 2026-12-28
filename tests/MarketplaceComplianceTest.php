<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/TestGateway.php';

use Sp\Core\App;
use Sp\Modules\Shop\Payment\PaymentResult;
use Sp\Modules\Vendor\Delivery;
use Sp\Tests\Support\TestGateway;

/** Pazaryeri yükümlülükleri: satıcı kimliği, şikâyet, sıralama kuralları, kargoya veriliş ve tahmini teslim. */
final class MarketplaceComplianceTest extends TestCase
{
    private function app(): App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'shipping', 'vendor']);
        $app->events()->on('shop.payment_gateways', function (array $list) {
            $list[] = new TestGateway();
            return $list;
        });
        $app->settings()->set('mail.admin_to', 'yonetim@test.local');
        $app->settings()->set('vendor.two_factor', '0');
        return $app;
    }

    private function pdf(): array
    {
        $p = sys_get_temp_dir() . '/mc-' . bin2hex(random_bytes(4)) . '.pdf';
        file_put_contents($p, "%PDF-1.4\n%%EOF\n");
        return ['name' => 'b.pdf', 'type' => 'application/pdf', 'tmp_name' => $p, 'error' => UPLOAD_ERR_OK, 'size' => filesize($p)];
    }

    private function vendor(App $app, string $email = 'kimlik@satici.test'): int
    {
        $vendors = $app->container->get('vendors');
        $id = $vendors->apply(['name' => 'Kimlik Mağaza', 'type' => 'company', 'legal_name' => 'Kimlik Ticaret A.Ş.', 'tax_office' => 'Beşiktaş', 'tax_number' => '9876543210',
            'mersis' => '0123456789012345', 'kep' => 'kimlik@hs01.kep.tr', 'contact_name' => 'Ayşe', 'email' => $email, 'phone' => '0212', 'city' => 'İstanbul',
            'district' => 'Beşiktaş', 'address' => 'Barbaros Bulvarı 1', 'iban' => 'TR330006100519786457841326', 'iban_holder' => 'Kimlik Ticaret A.Ş.',
            'password' => 'satici-sifre-123'], ['tax_plate' => $this->pdf(), 'signature' => $this->pdf()], '127.0.0.1');
        $vendors->approve($id, 1);
        return $id;
    }

    private function product(App $app, int $vendorId, string $name = 'Kimlikli Ürün', array $extra = []): array
    {
        $id = $app->container->get('catalog')->save($extra + ['name' => $name, 'price' => 300, 'stock' => 5, 'active' => 1]);
        $app->db()->update('products', ['vendor_id' => $vendorId], ['id' => $id]);
        return $app->container->get('catalog')->find($id);
    }

    public function testSellerIdentityOnProductAndStorePagesAndRankingPage(): void
    {
        $app = $this->app();
        $vid = $this->vendor($app);
        $p = $this->product($app, $vid);
        $page = $this->request('GET', '/urun/' . $p['slug']);
        foreach (['Satıcı bilgileri', 'Kimlik Ticaret A.Ş.', 'Beşiktaş · 9876543210', '0123456789012345', 'kimlik@hs01.kep.tr', 'Barbaros Bulvarı 1', 'Tahmini teslim', 'Bu ürünü şikâyet et'] as $t) {
            $this->assertContains($t, $page->body, $t);
        }
        $store = $this->request('GET', '/magaza/' . $app->db()->value('SELECT slug FROM vendors WHERE id = ?', [$vid]));
        $this->assertContains('9876543210', $store->body);
        $rules = $this->request('GET', '/sayfa/siralama-kurallari');
        $this->assertSame(200, $rules->status);
        $this->assertContains('Önerilen sıralama', $rules->body);
        $this->assertContains('siralama-kurallari', $this->request('GET', '/')->body, 'altbilgide bağlantı');
    }

    public function testBusinessDaysAndDeliveryEstimate(): void
    {
        $app = $this->app();
        $mon = strtotime('2026-12-28 10:00:00');   // pazartesi
        $this->assertSame('2026-12-30', date('Y-m-d', Delivery::addBusinessDays($mon, 2)));
        $fri = strtotime('2027-01-01 10:00:00');   // cuma
        $this->assertSame('2027-01-04', date('Y-m-d', Delivery::addBusinessDays($fri, 1)), 'hafta sonu atlanır');
        $e = Delivery::estimate(2, $mon);
        $this->assertSame('2026-12-30', date('Y-m-d', $e['ship']));
        $this->assertSame('2026-12-31', date('Y-m-d', $e['from']));
        $this->assertSame('2027-01-04', date('Y-m-d', $e['to']));
        // 15.00'ten sonraki sipariş ertesi gün sayılır
        $this->assertSame('2026-12-31', date('Y-m-d', Delivery::estimate(2, strtotime('2026-12-28 16:30:00'))['ship']));
        $this->assertSame('31 Aralık – 4 Ocak', Delivery::range($e['from'], $e['to']));
        $this->assertSame('5-7 Ocak', Delivery::range(strtotime('2027-01-05'), strtotime('2027-01-07')));
        $this->assertSame(5, Delivery::shipDays(['ship_days' => 5], ['ship_days' => 2]));
        $this->assertSame(3, Delivery::shipDays(['ship_days' => 0], ['ship_days' => 3]));
    }

    public function testShipByDateSetOnPaymentAndLateWarning(): void
    {
        $app = $this->app();
        $vid = $this->vendor($app);
        $p = $this->product($app, $vid, 'Geç Kargo', ['ship_days' => 0]);
        $app->db()->update('products', ['ship_days' => 4], ['id' => $p['id']]);
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $p['id'], 'qty' => '1']);
        $this->request('POST', '/odeme', ['email' => 'm@test.local', 'bill_same' => '1', 'payment' => 'test', 'accept_terms' => '1',
            'ship' => ['full_name' => 'Ayşe Yılmaz', 'phone' => '0532 000 00 00', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Örnek Mah. Deneme Sok. 5', 'postcode' => '34000']]);
        $o = $app->db()->first('SELECT * FROM orders');
        $app->container->get('orders')->applyPayment(new PaymentResult($o['number'], true, 'T', (float) $o['grand_total']));
        $vo = $app->db()->first('SELECT * FROM vendor_orders');
        $this->assertSame(date('Y-m-d', Delivery::shipBy(4, time())), substr((string) $vo['ship_by'], 0, 10));
        $app->db()->update('vendor_orders', ['ship_by' => date('Y-m-d H:i:s', time() - 3600)], ['id' => $vo['id']]);
        $this->request('POST', '/satici-paneli/giris', ['email' => 'kimlik@satici.test', 'password' => 'satici-sifre-123']);
        $this->assertContains('son kargoya veriliş tarihi geçti', $this->request('GET', '/satici-paneli')->body);
        $this->assertContains('gecikti', $this->request('GET', '/satici-paneli/siparisler')->body);
    }

    public function testComplaintFlow(): void
    {
        $app = $this->app();
        $vid = $this->vendor($app);
        $p = $this->product($app, $vid, 'Taklit Saat');
        // eksik bilgiyle alınmaz
        $this->request('POST', '/urun/' . $p['id'] . '/sikayet', ['reason' => 'counterfeit', 'detail' => 'Kısa', 'email' => 'x']);
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM complaints'));
        $img = $this->fakeImage(300, 300, 'kanit.png');
        $r = $this->request('POST', '/urun/' . $p['id'] . '/sikayet', ['reason' => 'counterfeit', 'detail' => 'Bu ürün orijinal değil, logo farklı.', 'email' => 'bildiren@test.local', 'name' => 'Can'],
            [], '', ['file' => $img]);
        $this->assertSame(302, $r->status);
        $c = $app->db()->first('SELECT * FROM complaints');
        $this->assertSame('open', $c['status']);
        $this->assertSame($vid, (int) $c['vendor_id']);
        $this->assertSame('SK' . (10000 + (int) $c['id']), $c['number']);
        $this->assertSame(['bildiren@test.local', 'yonetim@test.local'], array_slice(array_column($app->mailer()->sent, 'to'), -2));

        // satıcı yeni şikâyeti göremez; yönetim iletince görür
        $this->request('POST', '/satici-paneli/giris', ['email' => 'kimlik@satici.test', 'password' => 'satici-sifre-123']);
        $this->assertSame(302, $this->request('GET', '/satici-paneli/sikayetler/' . $c['id'])->status);
        $this->loginAsAdmin();
        $this->assertContains($c['number'], $this->request('GET', '/yonetim/sikayetler')->body);
        $this->assertSame(200, $this->request('GET', '/yonetim/sikayetler/' . $c['id'] . '/dosya')->status);
        $this->request('POST', '/yonetim/sikayetler/' . $c['id'] . '/ilet', ['note' => 'Fatura gönderin']);
        $c = $app->container->get('vendor.complaints')->find((int) $c['id']);
        $this->assertSame('forwarded', $c['status']);
        $this->assertTrue(strtotime((string) $c['seller_due_at']) > time());
        $this->assertSame('kimlik@satici.test', end($app->mailer()->sent)['to']);
        $this->assertNotContains('bildiren@test.local', end($app->mailer()->sent)['html'], 'bildirenin e-postası satıcıya gitmez');

        $this->request('POST', '/satici-paneli/giris', ['email' => 'kimlik@satici.test', 'password' => 'satici-sifre-123']);
        $show = $this->request('GET', '/satici-paneli/sikayetler/' . $c['id']);
        $this->assertNotContains('bildiren@test.local', $show->body);
        $this->request('POST', '/satici-paneli/sikayetler/' . $c['id'], ['response' => 'Faturası ekte, distribütörden aldık.']);
        $this->assertSame('answered', $app->db()->value('SELECT status FROM complaints WHERE id = ?', [$c['id']]));

        $this->loginAsAdmin();
        $this->request('POST', '/yonetim/sikayetler/' . $c['id'] . '/karar', ['decision' => 'upheld', 'remove_product' => '1', 'note' => '']);
        $this->assertSame('answered', $app->db()->value('SELECT status FROM complaints WHERE id = ?', [$c['id']]), 'açıklama zorunlu');
        $this->request('POST', '/yonetim/sikayetler/' . $c['id'] . '/karar', ['decision' => 'upheld', 'remove_product' => '1', 'note' => 'Marka sahibi orijinal olmadığını doğruladı.']);
        $this->assertSame('resolved', $app->db()->value('SELECT status FROM complaints WHERE id = ?', [$c['id']]));
        $this->assertSame(0, (int) $app->db()->value('SELECT active FROM products WHERE id = ?', [$p['id']]));
        $this->assertSame('locked', $app->db()->value('SELECT approval_status FROM products WHERE id = ?', [$p['id']])); // şikâyetle kaldırılan ürün kilitlenir (PR kilitli ürünler)
        $to = array_slice(array_column($app->mailer()->sent, 'to'), -2);
        $this->assertSame(['bildiren@test.local', 'kimlik@satici.test'], $to);

        // Rafımda'nın kendi ürünü satıcıya iletilmez
        $own = $app->container->get('catalog')->save(['name' => 'Rafımda Ürünü', 'price' => 10, 'stock' => 1, 'active' => 1]);
        $cid = $app->container->get('vendor.complaints')->create($own, ['reason' => 'price', 'detail' => 'Fiyat sepette farklı çıktı.', 'email' => 'a@test.local'], null, 0, '1.1.1.1');
        $this->assertNotSame(null, $app->container->get('vendor.complaints')->forward((int) $cid, 1));
    }
}
