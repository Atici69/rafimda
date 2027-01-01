<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/TestGateway.php';

use Sp\Core\App;
use Sp\Modules\Shop\Payment\PaymentResult;
use Sp\Tests\Support\TestGateway;

/** Satıcı paneli ürün analizi ve yönetimde satıcı / kategori kırılımı. */
final class SellerAnalyticsTest extends TestCase
{
    private function marketApp(): App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'shipping', 'vendor', 'analytics']);
        $app->events()->on('shop.payment_gateways', function (array $list) {
            $list[] = new TestGateway();
            return $list;
        });
        $s = $app->settings();
        $s->set('vendor.two_factor', '0');
        $s->set('vendor.cargo_cost', '30');
        $s->set('vendor.cargo_code', 'RAF-1');
        return $app;
    }

    private function pdf(): array
    {
        $path = sys_get_temp_dir() . '/sa-' . bin2hex(random_bytes(4)) . '.pdf';
        file_put_contents($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
        return ['name' => 'b.pdf', 'type' => 'application/pdf', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => filesize($path)];
    }

    private function vendor(App $app, string $name, string $tax, string $email): int
    {
        $vendors = $app->container->get('vendors');
        $in = ['name' => $name, 'type' => 'company', 'legal_name' => $name . ' Ltd. Şti.', 'tax_office' => 'Kadıköy', 'tax_number' => $tax,
            'contact_name' => 'Ali Veli', 'email' => $email, 'phone' => '0532 111 22 33', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Deneme Mah. 1',
            'iban' => 'TR33 0006 1005 1978 6457 8413 26', 'iban_holder' => $name, 'password' => 'satici-sifre-123', 'password_confirm' => 'satici-sifre-123',
            'accept_contract' => '1', 'accept_kvkk' => '1'];
        $id = $vendors->apply($in, ['tax_plate' => $this->pdf(), 'signature' => $this->pdf()], '127.0.0.1');
        $this->assertSame(null, $vendors->approve($id, 1));
        return $id;
    }

    private function product(App $app, int $vendorId, string $name, int $categoryId = 0): int
    {
        $id = $app->container->get('catalog')->save(['name' => $name, 'price' => 100, 'stock' => 10, 'track_stock' => 1, 'active' => 1]);
        $app->db()->update('products', ['vendor_id' => $vendorId, 'category_id' => $categoryId], ['id' => $id]);
        return $id;
    }

    private function session(App $app, string $medium, string $source, string $device, string $region = 'İstanbul'): int
    {
        $db = $app->db();
        return $db->insert('visitor_sessions', ['visitor_id' => bin2hex(random_bytes(16)), 'customer_id' => 0, 'started_at' => $db->now(), 'last_seen_at' => $db->now(),
            'landing_path' => '/', 'exit_path' => '/', 'referrer_host' => '', 'source' => $source, 'medium' => $medium, 'campaign' => '', 'term' => '',
            'device' => $device, 'os' => 'iOS', 'browser' => 'Safari', 'country' => 'TR', 'region' => $region, 'city' => 'Kadıköy', 'is_new' => 1,
            'pageviews' => 3, 'product_views' => 1, 'cart_adds' => 0, 'favorites' => 0, 'checkout' => 0, 'order_id' => 0, 'revenue' => 0]);
    }

    private function event(App $app, int $session, string $type, int $product, int $qty = 1): void
    {
        $db = $app->db();
        $db->insert('visitor_events', ['session_id' => $session, 'type' => $type, 'path' => '/urun/x', 'product_id' => $product, 'qty' => $qty, 'value' => 0,
            'meta' => '', 'created_at' => $db->now()]);
    }

    /** @return array{0: App, 1: int, 2: int, 3: int, 4: int} app, satıcı A, satıcı B, A ürünü, B ürünü */
    private function scenario(): array
    {
        $app = $this->marketApp();
        $db = $app->db();
        $root = $db->insert('categories', ['name' => 'Deneme Ana', 'slug' => 'deneme-ana-t', 'parent_id' => 0, 'active' => 1]);
        $leaf = $db->insert('categories', ['name' => 'Deneme Alt', 'slug' => 'deneme-alt-t', 'parent_id' => $root, 'active' => 1]);
        $other = $db->insert('categories', ['name' => 'Deneme Mutfak', 'slug' => 'deneme-mutfak-t', 'parent_id' => 0, 'active' => 1]);
        $app->container->get('catalog')->flush();
        $a = $this->vendor($app, 'Alfa Mağaza', '1111111111', 'alfa@satici.test');
        $b = $this->vendor($app, 'Beta Mağaza', '2222222222', 'beta@satici.test');
        $pa = $this->product($app, $a, 'Alfa Robot', $leaf);
        $pb = $this->product($app, $b, 'Beta Tencere', $other);
        // Ziyaret 1: Google, mobil; Alfa ürününe iki kez bakıp sepete 2 adet ekliyor ve sipariş veriyor
        $s1 = $this->session($app, 'organik', 'google', 'mobil');
        $this->event($app, $s1, 'view_item', $pa);
        $this->event($app, $s1, 'view_item', $pa);
        $this->event($app, $s1, 'add_to_cart', $pa, 2);
        // Ziyaret 2: Instagram; iki ürüne bakıyor, Beta ürününü favoriye ekliyor
        $s2 = $this->session($app, 'sosyal', 'instagram', 'masaüstü', 'Ankara');
        $this->event($app, $s2, 'view_item', $pa);
        $this->event($app, $s2, 'view_item', $pb);
        $this->event($app, $s2, 'favorite_add', $pb);
        // Alfa ürünü için gerçek sipariş (ödeme alınır, satıcı paketine bölünür)
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $pa, 'qty' => '1']);
        $r = $this->request('POST', '/odeme', ['email' => 'musteri@test.local', 'bill_same' => '1', 'payment' => 'test', 'accept_terms' => '1',
            'ship' => ['full_name' => 'Ayşe Yılmaz', 'phone' => '0532 000 00 00', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Örnek Mah. 5', 'postcode' => '34000']]);
        $this->assertSame(302, $r->status, 'sipariş oluşmalı');
        $o = $db->first('SELECT * FROM orders ORDER BY id DESC LIMIT 1');
        $app->container->get('orders')->applyPayment(new PaymentResult($o['number'], true, 'TX1', (float) $o['grand_total']));
        $db->update('visitor_sessions', ['order_id' => $o['id']], ['id' => $s1]);
        return [$app, $a, $b, $pa, $pb];
    }

    public function testSellerSeesOnlyOwnProductStatsWithoutVisitorDetails(): void
    {
        [$app, $a, $b, $pa, $pb] = $this->scenario();
        $rep = $app->container->get('vendor.analytics')->report($a, '', '');
        $t = $rep['totals'];
        $this->assertSame(3, $t['views'], 'yalnızca Alfa ürününün 3 görüntülenmesi');
        $this->assertSame(2, $t['viewers']);
        $this->assertSame(1, $t['carters']);
        $this->assertSame(2, $t['cart_qty']);
        $this->assertSame(0, $t['favorites'], 'Beta ürününün favorisi sayılmaz');
        $this->assertSame(1, $t['orders']);
        $this->assertSame(1, $t['converted']);
        $this->assertSame(50.0, $t['conversion']);
        $sources = array_column($rep['sources'], 'sessions', 'label');
        ksort($sources);
        $this->assertSame(['google' => 1, 'instagram' => 1], $sources);
        $channels = array_column($rep['channels'], null, 'label');
        $this->assertSame(1, $channels['organik']['ordered']);
        $this->assertSame(0, $channels['sosyal']['ordered']);
        $this->assertSame([$pa], array_map(fn($x) => (int) $x['product_id'], $rep['products']));
        $this->assertSame(1, $rep['products'][0]['sold']);

        $rb = $app->container->get('vendor.analytics')->report($b, '', '');
        $this->assertSame(1, $rb['totals']['views']);
        $this->assertSame(1, $rb['totals']['favorites']);
        $this->assertSame(0, $rb['totals']['orders']);
        $this->assertSame([$pb], array_map(fn($x) => (int) $x['product_id'], $rb['products']));

        // Satıcı panelinde sayfa: kendi ürünü var, başkasınınki, il ve ziyaret ayrıntısı yok
        $this->assertSame(302, $this->request('POST', '/satici-paneli/giris', ['email' => 'alfa@satici.test', 'password' => 'satici-sifre-123'])->status);
        $page = $this->request('GET', '/satici-paneli/analiz');
        $this->assertSame(200, $page->status);
        $this->assertContains('Alfa Robot', $page->body);
        $this->assertContains('Trafik kaynağı', $page->body);
        $this->assertContains('Arama (organik)', $page->body);
        $this->assertNotContains('Beta Tencere', $page->body);
        $this->assertNotContains('Ankara', $page->body);
        $this->assertNotContains('Kadıköy', strip_tags(substr($page->body, (int) strpos($page->body, 'stat-grid'))), 'ilçe gösterilmez');
        $this->assertContains('/satici-paneli/analiz', $this->request('GET', '/satici-paneli')->body, 'menüde');
    }

    public function testAdminBreakdownByVendorAndCategory(): void
    {
        [$app, $a, $b, $pa, $pb] = $this->scenario();
        $rep = $app->container->get('analytics.reports');
        $today = date('Y-m-d');
        $byVendor = array_column($rep->groups('vendor', $today, $today), null, 'name');
        $this->assertSame(3, $byVendor['Alfa Mağaza']['views']);
        $this->assertSame(1, $byVendor['Alfa Mağaza']['sold']);
        $this->assertSame(1, $byVendor['Beta Mağaza']['favorites']);
        $byRoot = array_column($rep->groups('category', $today, $today), null, 'name');
        $this->assertSame(3, $byRoot['Deneme Ana']['views'], 'alt kategori ana kategoriye toplanır');
        $this->assertSame(1, $byRoot['Deneme Mutfak']['views']);
        $byLeaf = array_column($rep->groups('leaf', $today, $today), null, 'name');
        $this->assertTrue(isset($byLeaf['Deneme Ana › Deneme Alt']));
        // ürün listesi satıcıya ve kategoriye göre süzülür
        $this->assertSame([$pa], array_map(fn($x) => (int) $x['product_id'], $rep->products($today, $today, 'views', 100, ['vendor' => $a])));
        $root = (int) $app->db()->value("SELECT id FROM categories WHERE name = 'Deneme Ana'");
        $this->assertSame([$pa], array_map(fn($x) => (int) $x['product_id'], $rep->products($today, $today, 'views', 100, ['category' => $root])));

        $this->loginAsAdmin();
        $page = $this->request('GET', '/yonetim/ziyaretci-analizi?sekme=dagilim');
        $this->assertSame(200, $page->status);
        $this->assertContains('Satıcılara göre', $page->body);
        $this->assertContains('Alfa Mağaza', $page->body);
        $this->assertContains('Kategorilere göre', $page->body);
        $this->assertContains('Deneme Ana', $page->body);
        $this->assertSame(200, $this->request('GET', '/yonetim/ziyaretci-analizi?sekme=dagilim&seviye=alt')->status);
        $filtered = $this->request('GET', '/yonetim/ziyaretci-analizi?sekme=urunler&satici=' . $b);
        $this->assertContains('Satıcı: Beta Mağaza', $filtered->body);
        $this->assertContains('Beta Tencere', $filtered->body);
        $this->assertNotContains('Alfa Robot', $filtered->body);
    }

    public function testSellerPageWorksWithoutAnalyticsModule(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'shipping', 'vendor']);
        $app->settings()->set('vendor.two_factor', '0');
        $a = $this->vendor($app, 'Alfa Mağaza', '1111111111', 'alfa@satici.test');
        $rep = $app->container->get('vendor.analytics')->report($a, '', '');
        $this->assertFalse($rep['available']);
        $this->request('POST', '/satici-paneli/giris', ['email' => 'alfa@satici.test', 'password' => 'satici-sifre-123']);
        $page = $this->request('GET', '/satici-paneli/analiz');
        $this->assertSame(200, $page->status);
        $this->assertContains('Ziyaretçi sayımı bu sitede kapalı', $page->body);
    }
}
