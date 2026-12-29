<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/TestGateway.php';

use Sp\Core\App;
use Sp\Modules\Shop\Payment\PaymentResult;
use Sp\Tests\Support\TestGateway;

final class VendorTest extends TestCase
{
    private const IBAN = 'TR330006100519786457841326';

    private function marketApp(): App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'shipping', 'vendor']);
        $app->events()->on('shop.payment_gateways', function (array $list) {
            $list[] = new TestGateway();
            return $list;
        });
        $s = $app->settings();
        $s->set('store.free_shipping_limit', '500');
        $s->set('store.shipping_fee', '50');
        $s->set('mail.admin_to', 'yonetim@test.local');
        $s->set('vendor.two_factor', '0');
        $s->set('vendor.cargo_cost', '30');
        $s->set('vendor.cargo_carrier', 'aras');
        $s->set('vendor.cargo_code', 'RAF-ARAS-123');
        return $app;
    }

    private function pdf(string $name = 'belge.pdf'): array
    {
        $path = sys_get_temp_dir() . '/vt-' . bin2hex(random_bytes(4)) . '.pdf';
        file_put_contents($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
        return ['name' => $name, 'type' => 'application/pdf', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => filesize($path)];
    }

    /** @return array<string, string> */
    private function application(string $name, string $email, string $tax, array $extra = []): array
    {
        return $extra + ['name' => $name, 'type' => 'company', 'legal_name' => $name . ' Ticaret Ltd. Şti.', 'tax_office' => 'Kadıköy', 'tax_number' => $tax,
            'contact_name' => 'Ali Veli', 'email' => $email, 'phone' => '0532 111 22 33', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Deneme Mah. 1',
            'iban' => 'TR33 0006 1005 1978 6457 8413 26', 'iban_holder' => $name . ' Ticaret Ltd. Şti.', 'password' => 'satici-sifre-123', 'password_confirm' => 'satici-sifre-123',
            'accept_contract' => '1', 'accept_kvkk' => '1'];
    }

    /** Onaylı satıcı oluştur. */
    private function vendor(App $app, string $name, string $tax, array $extra = []): int
    {
        $vendors = $app->container->get('vendors');
        $in = $this->application($name, slugify($name, 'satici') . '@satici.test', $tax, $extra);
        $this->assertSame([], $vendors->validateApplication($in, ['tax_plate' => $this->pdf(), 'signature' => $this->pdf()]));
        $id = $vendors->apply($in, ['tax_plate' => $this->pdf(), 'signature' => $this->pdf()], '127.0.0.1');
        $this->assertSame(null, $vendors->approve($id, 1));
        return $id;
    }

    private function product(App $app, int $vendorId, string $name, float $price, int $stock = 10, array $extra = []): int
    {
        $id = $app->container->get('catalog')->save($extra + ['name' => $name, 'price' => $price, 'stock' => $stock, 'track_stock' => 1, 'active' => 1]);
        $app->db()->update('products', ['vendor_id' => $vendorId], ['id' => $id]);
        return $id;
    }

    private function checkout(App $app): array
    {
        $r = $this->request('POST', '/odeme', ['email' => 'musteri@test.local', 'bill_same' => '1', 'payment' => 'test', 'accept_terms' => '1',
            'ship' => ['full_name' => 'Ayşe Yılmaz', 'phone' => '0532 000 00 00', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Örnek Mah. Deneme Sok. 5', 'postcode' => '34000']]);
        $this->assertSame(302, $r->status, 'sipariş oluşmalı');
        $o = $app->db()->first('SELECT * FROM orders ORDER BY id DESC LIMIT 1');
        $app->container->get('orders')->applyPayment(new PaymentResult($o['number'], true, 'TX1', (float) $o['grand_total']));
        return $app->container->get('orders')->find((int) $o['id']);
    }

    public function testIbanAndTaxValidation(): void
    {
        $this->assertSame(self::IBAN, \Sp\Modules\Vendor\Vendors::normalizeIban('tr33 0006 1005 1978 6457 8413 26'));
        $this->assertSame(null, \Sp\Modules\Vendor\Vendors::normalizeIban('TR330006100519786457841327'));
        $this->assertTrue(\Sp\Modules\Vendor\Vendors::validTaxNumber('1234567890'));
        $this->assertTrue(\Sp\Modules\Vendor\Vendors::validTaxNumber('12345678901'));
        $this->assertFalse(\Sp\Modules\Vendor\Vendors::validTaxNumber('12345'));
    }

    public function testApplicationReviewApprovalAndSellerLogin(): void
    {
        $app = $this->marketApp();
        $this->assertSame(200, $this->request('GET', '/satici-ol')->status);
        // zorunlu belge eksik, IBAN geçersiz: başvuru alınmaz
        $bad = $this->request('POST', '/satici-ol', $this->application('Deneme Mağaza', 'deneme@satici.test', '1234567890', ['iban' => 'TR12']), [], '', ['tax_plate' => $this->pdf()]);
        $this->assertSame(422, $bad->status);
        $this->assertContains('IBAN geçersiz', $bad->body);
        $this->assertContains('İmza sirküleri', $bad->body);
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM vendors'), 'yalnızca Rafımda mağazası');

        $ok = $this->request('POST', '/satici-ol', $this->application('Deneme Mağaza', 'deneme@satici.test', '1234567890'), [], '',
            ['tax_plate' => $this->pdf('vergi.pdf'), 'signature' => $this->pdf('imza.pdf')]);
        $this->assertSame(200, $ok->status);
        $this->assertContains('Başvurunuz alındı', $ok->body);
        $v = $app->db()->first("SELECT * FROM vendors WHERE is_platform = 0");
        $this->assertSame('pending', $v['status']);
        $this->assertSame(self::IBAN, $v['iban']);
        $this->assertSame('1', $v['contract_version']);
        $this->assertSame(2, (int) $app->db()->value('SELECT COUNT(*) FROM vendor_documents WHERE vendor_id = ?', [$v['id']]));
        $doc = $app->db()->first('SELECT * FROM vendor_documents WHERE vendor_id = ?', [$v['id']]);
        $this->assertTrue(is_file((string) $app->container->get('vendors')->documentPath($doc)), 'belge gizli klasörde');
        $this->assertSame(['deneme@satici.test', 'yonetim@test.local'], array_column($app->mailer()->sent, 'to'));
        // aynı vergi numarasıyla ikinci başvuru alınmaz
        $dup = $app->container->get('vendors')->validateApplication($this->application('Başka', 'baska@satici.test', '1234567890'), ['tax_plate' => $this->pdf(), 'signature' => $this->pdf()]);
        $this->assertTrue(isset($dup['tax_number']));

        // satıcı onay beklerken giriş yapar, ürün ekleyemez
        $login = $this->request('POST', '/satici-paneli/giris', ['email' => 'deneme@satici.test', 'password' => 'satici-sifre-123']);
        $this->assertSame(302, $login->status);
        $dash = $this->request('GET', '/satici-paneli');
        $this->assertSame(200, $dash->status);
        $this->assertContains('Başvurunuz inceleniyor', $dash->body);
        $this->assertSame(403, $this->request('GET', '/satici-paneli/urunler')->status);
        // satıcı oturumu yönetim paneline giremez
        $this->assertSame(302, $this->request('GET', '/yonetim/saticilar')->status);

        // yönetici belgeyi açar ve onaylar
        $this->loginAsAdmin();
        $this->assertContains('Deneme Mağaza', $this->request('GET', '/yonetim/saticilar?durum=pending')->body);
        $page = $this->request('GET', '/yonetim/saticilar/' . $v['id']);
        $this->assertContains('Vergi levhası', $page->body);
        $file = $this->request('GET', '/yonetim/saticilar/' . $v['id'] . '/belge/' . $doc['id']);
        $this->assertSame(200, $file->status);
        $this->assertContains('%PDF', $file->body);
        $this->assertSame(302, $this->request('POST', '/yonetim/saticilar/' . $v['id'] . '/onayla')->status);
        $this->assertSame('approved', $app->db()->value('SELECT status FROM vendors WHERE id = ?', [$v['id']]));
        $this->assertContains('onaylandı', end($app->mailer()->sent)['subject']);
        $this->assertSame(200, $this->request('GET', '/satici-paneli/urunler')->status);
        $this->assertSame(200, $this->request('GET', '/magaza/' . $v['slug'])->status);

        // ret yalnızca bekleyen başvuruda, sebep zorunlu
        $this->assertNotSame(null, $app->container->get('vendors')->reject((int) $v['id'], 'Belge eksik', 1));
    }

    public function testSellerProductApprovalStorePageAndOtherSellers(): void
    {
        $app = $this->marketApp();
        $vid = $this->vendor($app, 'Teknoloji Dükkanı', '1111111111');
        $platform = $app->container->get('vendors')->platformId();
        $cat = (int) $app->db()->value('SELECT c.id FROM categories c WHERE NOT EXISTS (SELECT 1 FROM categories x WHERE x.parent_id = c.id) ORDER BY c.id LIMIT 1');
        // Rafımda'nın kendi ürünü (yönetimden eklenen ürün kendiliğinden Rafımda mağazasına bağlanır)
        $own = $app->container->get('catalog')->save(['name' => 'Kulaklık X1', 'price' => 900, 'stock' => 5, 'barcode' => '8690000000011', 'category_id' => $cat, 'active' => 1]);
        $this->assertSame($platform, (int) $app->db()->value('SELECT vendor_id FROM products WHERE id = ?', [$own]));

        $this->request('POST', '/satici-paneli/giris', ['email' => 'teknoloji-dukkani@satici.test', 'password' => 'satici-sifre-123']);
        $r = $this->request('POST', '/satici-paneli/urunler/yeni', ['name' => 'Kulaklık X1 Siyah', 'category_id' => (string) $cat, 'price' => '849,90', 'stock' => '7',
            'barcode' => '8690000000011', 'brand' => 'Sesmarka', 'seller_sku' => 'TD-1', 'vat_rate' => '20', 'description' => '<p>Kablosuz</p>'], [], '', ['images' => $this->fakeImage()]);
        $this->assertSame(302, $r->status);
        $p = $app->db()->first('SELECT * FROM products WHERE seller_sku = ?', ['TD-1']);
        $this->assertSame($vid, (int) $p['vendor_id']);
        $this->assertSame('pending', $p['approval_status']);
        $this->assertSame(0, (int) $p['active'], 'onaydan önce yayında değil');
        $this->assertSame(849.9, (float) $p['price']);
        $this->assertSame(404, $this->request('GET', '/urun/' . $p['slug'])->status);
        // satıcı başkasının ürününü açamaz
        $this->assertContains('/satici-paneli/urunler', $this->request('GET', '/satici-paneli/urunler/' . $own)->headers['Location'] ?? '');
        $this->assertContains('Kulaklık X1 Siyah', $this->request('GET', '/satici-paneli/urunler?durum=pending')->body);

        $this->loginAsAdmin();
        $this->assertContains('Kulaklık X1 Siyah', $this->request('GET', '/yonetim/satici-urunleri')->body);
        $this->request('POST', '/yonetim/satici-urunleri/' . $p['id'] . '/onayla');
        $this->assertSame(1, (int) $app->db()->value('SELECT active FROM products WHERE id = ?', [$p['id']]));

        $slug = $app->db()->value('SELECT slug FROM vendors WHERE id = ?', [$vid]);
        $store = $this->request('GET', '/magaza/' . $slug);
        $this->assertContains('Kulaklık X1 Siyah', $store->body);
        $this->assertNotContains('Kulaklık X1</', $store->body);
        // ürün sayfasında satıcı adı ve aynı barkodla satan bütün satıcılar (tek sayfada çok satıcı)
        $page = $this->request('GET', '/urun/' . $p['slug']);
        $this->assertContains('Teknoloji Dükkanı', $page->body);
        $this->assertContains('Tüm satıcılar (2)', $page->body);
        $this->assertContains('/urun/' . $app->db()->value('SELECT slug FROM products WHERE id = ?', [$own]), $page->body);

        // askıya alınan mağazanın ürünleri vitrinden kalkar, açılınca döner
        $this->assertSame(null, $app->container->get('vendors')->suspend($vid, 'Geciken kargolar', 1));
        $this->assertSame(0, (int) $app->db()->value('SELECT active FROM products WHERE id = ?', [$p['id']]));
        $this->assertSame(404, $this->request('GET', '/magaza/' . $slug)->status);
        $this->assertSame(null, $app->container->get('vendors')->approve($vid, 1));
        $this->assertSame(1, (int) $app->db()->value('SELECT active FROM products WHERE id = ?', [$p['id']]));
    }

    public function testCartSplitsShippingPerSellerAndOrderIntoPackages(): void
    {
        $app = $this->marketApp();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $b = $this->vendor($app, 'Satıcı B', '3333333333');
        $platform = $app->container->get('vendors')->platformId();
        $pa = $this->product($app, $a, 'A Ürünü', 600);          // 500 üstü: A paketi kargo bedava
        $pb = $this->product($app, $b, 'B Ürünü', 100);          // B paketi 50 TL kargo
        $pr = $this->product($app, $platform, 'Rafımda Ürünü', 200);
        foreach ([$pa, $pb, $pr] as $pid) {
            $this->request('POST', '/sepet/ekle', ['product_id' => (string) $pid, 'qty' => '1']);
        }
        $t = $app->container->get('cart')->totals();
        $this->assertSame(900.0, $t['subtotal']);
        $this->assertSame(100.0, $t['shipping'], 'B ve Rafımda paketleri ayrı kargo');
        $cart = $this->request('GET', '/sepet');
        $this->assertContains('3 satıcıdan ayrı paketlerle', $cart->body);

        $o = $this->checkout($app);
        $this->assertSame(1000.0, (float) $o['grand_total']);
        $subs = $app->container->get('vendor.split')->forOrder((int) $o['id']);
        $this->assertSame(3, count($subs));
        $byVendor = [];
        foreach ($subs as $s) {
            $byVendor[(int) $s['vendor_id']] = $s;
        }
        $this->assertSame('processing', $byVendor[$a]['status'], 'ödeme alınınca hazırlanacak');
        $this->assertSame($o['number'] . '-1', $subs[0]['number']);
        $this->assertSame(0.0, (float) $byVendor[$a]['shipping_total']);
        $this->assertSame(50.0, (float) $byVendor[$b]['shipping_total']);
        // varsayılan komisyon %10, kargoya komisyon yok, Rafımda'dan komisyon yok
        $this->assertSame(60.0, (float) $byVendor[$a]['commission_total']);
        $this->assertSame(10.0, (float) $byVendor[$b]['commission_total']);
        $this->assertSame(0.0, (float) $byVendor[$platform]['commission_total']);
        $this->assertSame(510.0, (float) $byVendor[$a]['net_total'], '600 - 60 komisyon - 30 kargo bedeli');
        $this->assertSame(110.0, (float) $byVendor[$b]['net_total'], '100 + 50 kargo - 10 - 30');
        // satıcılara yeni sipariş e-postası
        $to = array_column($app->mailer()->sent, 'to');
        $this->assertTrue(in_array('satici-a@satici.test', $to, true) || in_array('satici-b@satici.test', $to, true));
    }

    public function testCategoryAndProductCommissionRules(): void
    {
        $app = $this->marketApp();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $cats = $app->db()->all('SELECT id, parent_id FROM categories WHERE parent_id > 0 ORDER BY id LIMIT 1');
        $child = (int) $cats[0]['id'];
        $root = (int) $cats[0]['parent_id'];
        $com = $app->container->get('vendor.commission');
        $com->setRule($root, 15);
        $p = ['vendor_id' => $a, 'category_id' => $child, 'commission_rate' => -1];
        $this->assertSame(15.0, $com->rateFor($p), 'ana kategorinin oranı alt kategoriye geçer');
        $com->setRule($child, 12.5);
        $this->assertSame(12.5, $com->rateFor($p));
        $this->assertSame(8.0, $com->rateFor(['commission_rate' => 8] + $p), 'ürüne özel oran önce gelir');
        $this->assertSame(0.0, $com->rateFor(['vendor_id' => $app->container->get('vendors')->platformId()] + $p));

        $this->loginAsAdmin();
        $this->request('POST', '/yonetim/komisyon', ['default_rate' => '9,5', 'on_shipping' => '1']);
        $this->assertSame(9.5, \Sp\Modules\Vendor\Commission::defaultRate());
        $this->assertTrue(\Sp\Modules\Vendor\Commission::onShipping());
        $this->assertContains('%12,5', $this->request('GET', '/yonetim/komisyon')->body);
    }

    public function testShippingDeliveryLedgerHoldPayoutAndRefund(): void
    {
        $app = $this->marketApp();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $b = $this->vendor($app, 'Satıcı B', '3333333333');
        $pa = $this->product($app, $a, 'A Ürünü', 600);
        $pb = $this->product($app, $b, 'B Ürünü', 100);
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $pa, 'qty' => '1']);
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $pb, 'qty' => '1']);
        $o = $this->checkout($app);
        $split = $app->container->get('vendor.split');
        $vos = [];
        foreach ($split->forOrder((int) $o['id']) as $s) {
            $vos[(int) $s['vendor_id']] = (int) $s['id'];
        }

        // satıcı A panelden kargoya verir: takip numarası zorunlu, Rafımda kargo kodu yazılır
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        $show = $this->request('GET', '/satici-paneli/siparisler/' . $vos[$a]);
        $this->assertContains('RAF-ARAS-123', $show->body);
        $this->assertSame(302, $this->request('GET', '/satici-paneli/siparisler/' . $vos[$b])->status, 'başka satıcının paketi açılmaz');
        $this->request('POST', '/satici-paneli/siparisler/' . $vos[$a], ['action' => 'ship', 'tracking_number' => '']);
        $this->assertSame('processing', $app->db()->value('SELECT status FROM vendor_orders WHERE id = ?', [$vos[$a]]));
        $this->request('POST', '/satici-paneli/siparisler/' . $vos[$a], ['action' => 'ship', 'tracking_number' => 'ARS123']);
        $voA = $split->find($vos[$a]);
        $this->assertSame('shipped', $voA['status']);
        $this->assertSame('RAF-ARAS-123', $voA['cargo_code']);
        $this->assertSame('processing', $app->db()->value('SELECT status FROM orders WHERE id = ?', [$o['id']]), 'diğer paket hazırlanıyor');
        $this->assertContains('A Ürünü', '' . implode(' ', array_column($app->mailer()->sent, 'html')));

        // B kargoya verilince ana sipariş kargoda, ikisi teslim edilince teslim edildi
        $split->setStatus($vos[$b], 'shipped', ['tracking_number' => 'ARS456']);
        $this->assertSame('shipped', $app->db()->value('SELECT status FROM orders WHERE id = ?', [$o['id']]));
        $split->setStatus($vos[$a], 'delivered');
        $split->setStatus($vos[$b], 'delivered');
        $this->assertSame('delivered', $app->db()->value('SELECT status FROM orders WHERE id = ?', [$o['id']]));

        // teslimde hakediş yazılır, 15 gün bekler
        $ledger = $app->container->get('vendor.ledger');
        $bal = $ledger->balance($a);
        $this->assertSame(0.0, $bal['available']);
        $this->assertSame(510.0, $bal['pending']);
        $at = (string) $app->db()->value("SELECT available_at FROM vendor_ledger WHERE ref = ?", ['vo:' . $vos[$a] . ':sale']);
        $this->assertSame(15, (int) round((strtotime($at) - time()) / 86400));
        // aynı paket ikinci kez teslim edilse de kayıt bir kez
        $ledger->credit($split->find($vos[$a]));
        $this->assertSame(4, (int) $app->db()->value('SELECT COUNT(*) FROM vendor_ledger WHERE vendor_order_id = ?', [$vos[$a]]) + 1, 'satış, komisyon, kargo bedeli (kargo geliri 0)');

        // ödeme: bekleme süresi dolmadan ödenmez
        $this->assertNotSame(null, $ledger->payout($a, 100, 'DEKONT1', 1));
        $app->db()->query('UPDATE vendor_ledger SET available_at = ? WHERE vendor_id = ?', [date('Y-m-d H:i:s', time() - 60), $a]);   // 15 gün geçmiş gibi
        $this->assertSame(510.0, $ledger->balance($a)['available']);
        $this->loginAsAdmin();
        $this->assertContains('Satıcı A', $this->request('GET', '/yonetim/hakedisler')->body);
        $csv = $this->request('GET', '/yonetim/hakedisler/disa-aktar');
        $this->assertContains(self::IBAN, $csv->body);
        $this->assertNotSame(null, $ledger->payout($a, 600, 'DEKONT1', 1), 'bakiyeyi aşamaz');
        $this->request('POST', '/yonetim/hakedisler/satici/' . $a . '/ode', ['amount' => '500', 'reference' => 'DEKONT-1']);
        $this->assertSame(10.0, $ledger->balance($a)['available']);
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM vendor_payouts WHERE vendor_id = ?', [$a]));

        // teslimden sonra iade: satış ve komisyon ters kayıtla düşer, kargo bedeli satıcıda kalır
        $split->setStatus($vos[$a], 'refunded');
        $this->assertSame(10.0 - 540.0, $ledger->balance($a)['available'], '600 iade, 60 komisyon geri: satıcı 530 borçlu');
        $this->assertSame('delivered', $app->db()->value('SELECT status FROM orders WHERE id = ?', [$o['id']]), 'B paketi teslim edildiği için sipariş teslim edildi kalır');
        $sum = $this->request('GET', '/yonetim/hakedisler');
        $this->assertContains('Mutabakat', $sum->body);
    }

    public function testPackageCancelRestocksOnceAndParentCancelCascades(): void
    {
        $app = $this->marketApp();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $b = $this->vendor($app, 'Satıcı B', '3333333333');
        $pa = $this->product($app, $a, 'A Ürünü', 100, 5);
        $pb = $this->product($app, $b, 'B Ürünü', 100, 5);
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $pa, 'qty' => '2']);
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $pb, 'qty' => '1']);
        $o = $this->checkout($app);
        $this->assertSame(3, (int) $app->db()->value('SELECT stock FROM products WHERE id = ?', [$pa]));
        $split = $app->container->get('vendor.split');
        $vos = [];
        foreach ($split->forOrder((int) $o['id']) as $s) {
            $vos[(int) $s['vendor_id']] = (int) $s['id'];
        }
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        $this->request('POST', '/satici-paneli/siparisler/' . $vos[$a], ['action' => 'cancel', 'note' => '']);
        $this->assertSame('processing', $app->db()->value('SELECT status FROM vendor_orders WHERE id = ?', [$vos[$a]]), 'sebep zorunlu');
        $this->request('POST', '/satici-paneli/siparisler/' . $vos[$a], ['action' => 'cancel', 'note' => 'Stok yok']);
        $this->assertSame('cancelled', $app->db()->value('SELECT status FROM vendor_orders WHERE id = ?', [$vos[$a]]));
        $this->assertSame(5, (int) $app->db()->value('SELECT stock FROM products WHERE id = ?', [$pa]), 'stok geri eklendi');
        $this->assertSame('processing', $app->db()->value('SELECT status FROM orders WHERE id = ?', [$o['id']]));
        $this->assertContains('iade başlatıldı', (string) $app->db()->value("SELECT note FROM order_history WHERE order_id = ? AND note LIKE '%paketi%' ORDER BY id DESC LIMIT 1", [$o['id']]));
        $this->assertSame(1, (int) $app->db()->value("SELECT COUNT(*) FROM refunds WHERE order_id = ? AND ref LIKE 'package:%'", [$o['id']]), 'paket iptalinde para iadesi kaydı');

        // yönetim bütün siparişi iptal eder: B paketi de iptal, A'nın stoğu ikinci kez eklenmez
        $app->container->get('orders')->setStatus((int) $o['id'], 'cancelled', 'Müşteri vazgeçti', false);
        $this->assertSame('cancelled', $app->db()->value('SELECT status FROM vendor_orders WHERE id = ?', [$vos[$b]]));
        $this->assertSame(5, (int) $app->db()->value('SELECT stock FROM products WHERE id = ?', [$pa]));
        $this->assertSame(5, (int) $app->db()->value('SELECT stock FROM products WHERE id = ?', [$pb]));
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM vendor_ledger'), 'teslim öncesi iptalde defter kaydı yok');
    }

    public function testInviteLinkShareAndDiscount(): void
    {
        $app = $this->marketApp();
        $a = $this->vendor($app, 'Davet Eden', '4444444444');
        $code = $app->container->get('vendor.invites')->codeFor($a);
        $form = $this->request('GET', '/satici-ol?davet=' . strtolower($code));
        $this->assertContains('Davet Eden', $form->body);
        $this->assertContains($code, $form->body);
        // geçersiz kod başvuruyu durdurur
        $err = $app->container->get('vendors')->validateApplication($this->application('Yeni', 'yeni@satici.test', '5555555555', ['invite' => 'YOKBOYLE']), ['tax_plate' => $this->pdf(), 'signature' => $this->pdf()]);
        $this->assertTrue(isset($err['invite']));

        $b = $this->vendor($app, 'Davetli', '5555555555', ['invite' => $code]);
        $this->assertSame($a, (int) $app->db()->value('SELECT invited_by FROM vendors WHERE id = ?', [$b]));
        // davetliye ilk 12 ay 2 puan indirim: %10 → %8
        $this->assertSame(8.0, $app->container->get('vendor.commission')->rateFor(['vendor_id' => $b, 'category_id' => 0, 'commission_rate' => -1]));
        $pb = $this->product($app, $b, 'Davetli Ürünü', 1000);
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $pb, 'qty' => '1']);
        $o = $this->checkout($app);
        $vo = $app->container->get('vendor.split')->forOrder((int) $o['id'])[0];
        $this->assertSame(80.0, (float) $vo['commission_total']);
        $app->container->get('vendor.split')->setStatus((int) $vo['id'], 'delivered');
        // davet edene satışın %2'si (Rafımda'nın komisyonundan), davetlinin hakedişinden düşülmez
        $this->assertSame(20.0, (float) $app->db()->value("SELECT SUM(amount) FROM vendor_ledger WHERE vendor_id = ? AND type = 'invite_reward'", [$a]));
        $this->assertSame(890.0, $app->container->get('vendor.ledger')->balance($b)['pending'], '1000 - 80 komisyon - 30 kargo');
        // 12 ay geçince pay ve indirim biter
        $app->db()->update('vendors', ['approved_at' => date('Y-m-d H:i:s', time() - 366 * 86400)], ['id' => $b]);
        $this->assertSame(10.0, $app->container->get('vendor.commission')->rateFor(['vendor_id' => $b, 'category_id' => 0, 'commission_rate' => -1]));
        // iade edilen paketin davet payı geri alınır
        $app->container->get('vendor.split')->setStatus((int) $vo['id'], 'refunded');
        $this->assertSame(0.0, (float) $app->db()->value("SELECT SUM(amount) FROM vendor_ledger WHERE vendor_id = ? AND type = 'invite_reward'", [$a]));

        $this->loginAsAdmin();
        $rep = $this->request('GET', '/yonetim/satici-davetleri');
        $this->assertContains('Davet Eden', $rep->body);
        $this->request('POST', '/satici-paneli/giris', ['email' => 'davet-eden@satici.test', 'password' => 'satici-sifre-123']);
        $this->assertContains($code, $this->request('GET', '/satici-paneli/davet')->body);
    }

    public function testStaffRolesAndPasswordReset(): void
    {
        $app = $this->marketApp();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        $this->request('POST', '/satici-paneli/personel', ['name' => 'Kargocu', 'email' => 'kargo@satici.test', 'role' => 'orders', 'password' => 'kargo-sifre-12']);
        $this->assertSame('orders', $app->db()->value('SELECT role FROM vendor_users WHERE email = ?', ['kargo@satici.test']));
        $this->request('POST', '/satici-paneli/cikis');
        $this->request('POST', '/satici-paneli/giris', ['email' => 'kargo@satici.test', 'password' => 'kargo-sifre-12']);
        $this->assertSame(200, $this->request('GET', '/satici-paneli/siparisler')->status);
        $this->assertSame(403, $this->request('GET', '/satici-paneli/urunler')->status);
        $this->assertSame(403, $this->request('GET', '/satici-paneli/finans')->status);
        $this->assertSame(403, $this->request('GET', '/satici-paneli/personel')->status);

        // şifre yenileme: bilinmeyen e-postada da aynı yanıt
        $this->request('POST', '/satici-paneli/cikis');
        $n = count($app->mailer()->sent);
        $this->request('POST', '/satici-paneli/sifremi-unuttum', ['email' => 'yok@satici.test']);
        $this->assertSame($n, count($app->mailer()->sent));
        $this->request('POST', '/satici-paneli/sifremi-unuttum', ['email' => 'kargo@satici.test']);
        preg_match('~/satici-paneli/sifre-yenile/([a-f0-9]{48})~', end($app->mailer()->sent)['html'], $m);
        $this->assertTrue(isset($m[1]));
        $this->request('POST', '/satici-paneli/sifre-yenile/' . $m[1], ['password' => 'yeni-kargo-sifre', 'password_confirm' => 'yeni-kargo-sifre']);
        $this->assertSame(302, $this->request('POST', '/satici-paneli/giris', ['email' => 'kargo@satici.test', 'password' => 'yeni-kargo-sifre'])->status);
        $this->assertSame(200, $this->request('GET', '/satici-paneli/siparisler')->status);
    }

    public function testPanelAndAdminPagesRender(): void
    {
        $app = $this->marketApp();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $pa = $this->product($app, $a, 'A Ürünü', 300);
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $pa, 'qty' => '1']);
        $o = $this->checkout($app);
        $vo = $app->container->get('vendor.split')->forOrder((int) $o['id'])[0];
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        foreach (['/satici-paneli', '/satici-paneli/urunler', '/satici-paneli/urunler/yeni', '/satici-paneli/urunler/' . $pa, '/satici-paneli/siparisler',
            '/satici-paneli/siparisler/' . $vo['id'], '/satici-paneli/finans', '/satici-paneli/magaza', '/satici-paneli/personel', '/satici-paneli/davet'] as $u) {
            $this->assertSame(200, $this->request('GET', $u)->status, $u);
        }
        $this->request('POST', '/satici-paneli/magaza', ['about' => 'Orijinal ürünler', 'free_shipping_limit' => '250', 'phone' => '0212']);
        $this->assertSame(250.0, (float) $app->db()->value('SELECT free_shipping_limit FROM vendors WHERE id = ?', [$a]));
        $this->request('POST', '/satici-paneli/urunler/' . $pa . '/stok-fiyat', ['price' => '279,90', 'stock' => '4']);
        $this->assertSame(279.9, (float) $app->db()->value('SELECT price FROM products WHERE id = ?', [$pa]));
        $this->loginAsAdmin();
        $order = $this->request('GET', '/yonetim/siparisler/' . $o['id']);
        $this->assertContains('Satıcı paketleri', $order->body);
        $form = $this->request('GET', '/yonetim/urunler/' . $pa);
        $this->assertContains('Bu ürüne özel komisyon', $form->body);
        // yönetim paketi kargoya verip kargo bedelini düzeltir
        $this->request('POST', '/yonetim/paketler/' . $vo['id'], ['status' => 'processing', 'cargo_cost' => '42,50']);
        $this->assertSame(42.5, (float) $app->db()->value('SELECT cargo_cost FROM vendor_orders WHERE id = ?', [$vo['id']]));
        $this->request('POST', '/yonetim/paketler/' . $vo['id'], ['status' => 'shipped', 'tracking_number' => 'YK1', 'carrier' => 'aras']);
        $this->assertSame('shipped', $app->db()->value('SELECT status FROM orders WHERE id = ?', [$o['id']]));
        $this->assertSame('YK1', $app->db()->value('SELECT tracking_number FROM orders WHERE id = ?', [$o['id']]), 'tek paketli siparişte takip no ana siparişe geçer');
        foreach (['/yonetim/saticilar/' . $a, '/yonetim/hakedisler/satici/' . $a, '/yonetim/satici-urunleri?durum=all'] as $u) {
            $this->assertSame(200, $this->request('GET', $u)->status, $u);
        }
    }
}
