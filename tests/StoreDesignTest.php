<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\App;

/**
 * Satıcının mağaza sayfası: renkli üst bant, logo, sekmeler (Ana sayfa, Tüm ürünler, Fırsat ürünleri), mağaza içi arama, satıcının kendi
 * slider ve bölümleri. Satıcı hiçbir şey yapmasa da sayfa dolu görünür; yönetim satıcının görsellerini kaldırabilir.
 */
final class StoreDesignTest extends TestCase
{
    private function app(): App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'shipping', 'vendor']);
        $app->settings()->set('vendor.two_factor', '0');
        return $app;
    }

    private function vendor(App $app, string $name, string $email): int
    {
        $vendors = $app->container->get('vendors');
        $res = $vendors->createByAdmin(['name' => $name, 'type' => 'company', 'legal_name' => $name . ' Ltd. Şti.', 'tax_office' => 'Kadıköy',
            'tax_number' => (string) random_int(1000000000, 9999999999), 'contact_name' => 'Ayşe Demir', 'email' => $email, 'phone' => '0532 111 22 33',
            'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Deneme Mah. 1', 'iban' => 'TR33 0006 1005 1978 6457 8413 26',
            'iban_holder' => $name . ' Ltd. Şti.', 'password' => 'satici-sifre-123', 'main_category_id' => '0'], 1);
        $this->assertSame([], $res['errors']);
        $app->db()->update('vendors', ['contract_version' => '1'], ['id' => $res['id']]);
        return (int) $res['id'];
    }

    private function product(App $app, int $vendorId, string $name, float $price, float $compare = 0, int $sold = 0): int
    {
        $c = $app->container->get('catalog');
        $id = $c->save(['name' => $name, 'price' => $price, 'compare_price' => $compare, 'stock' => 5, 'track_stock' => 1, 'active' => 1]);
        $app->db()->update('products', ['vendor_id' => $vendorId, 'sold_count' => $sold], ['id' => $id]);
        $c->flush();
        return $id;
    }

    private function slug(App $app, int $id): string
    {
        return (string) $app->db()->value('SELECT slug FROM vendors WHERE id = ?', [$id]);
    }

    public function testDefaultStoreHomeTabsAndSearch(): void
    {
        $app = $this->app();
        $v = $this->vendor($app, 'Delta Mağaza', 'delta@satici.test');
        $this->product($app, $v, 'Delta Termos', 300, 0, 40);
        $this->product($app, $v, 'Delta Kupa', 150, 200, 2);
        $this->product($app, $v, 'Delta Tabak', 90);
        $other = $this->vendor($app, 'Başka Mağaza', 'baska@satici.test');
        $this->product($app, $other, 'Başka Termos', 280);
        $slug = $this->slug($app, $v);

        $home = $this->request('GET', '/magaza/' . $slug);
        $this->assertSame(200, $home->status);
        $b = $home->body;
        $this->assertContains('store-band', $b);
        $this->assertContains('Ana sayfa', $b);
        $this->assertContains('Tüm ürünler', $b);
        $this->assertContains('Fırsat ürünleri', $b);
        $this->assertContains('Çok satanlar', $b);
        $this->assertContains('Delta Termos', $b);
        $this->assertNotContains('Başka Termos', $b, 'başka satıcının ürünü yok');
        $this->assertContains('Mağazada ara', $b);

        $all = $this->request('GET', '/magaza/' . $slug . '?sekme=urunler')->body;
        foreach (['Delta Termos', 'Delta Kupa', 'Delta Tabak'] as $n) {
            $this->assertContains($n, $all);
        }
        $deal = $this->request('GET', '/magaza/' . $slug . '?sekme=firsat')->body;
        $this->assertContains('Delta Kupa', $deal);
        $this->assertNotContains('Delta Tabak', $deal, 'fırsat sekmesinde yalnız indirimliler');
        $found = $this->request('GET', '/magaza/' . $slug . '?sekme=urunler&q=termos')->body;
        $this->assertContains('Delta Termos', $found);
        $this->assertNotContains('Başka Termos', $found, 'mağaza içi arama yalnız bu mağazada');
        $this->assertNotContains('Delta Kupa', $found);
    }

    private function flash(App $app): string
    {
        return implode(' ', array_column($app->session()->takeFlash(), 'message'));
    }

    public function testSellerDesignsOwnStorePage(): void
    {
        $app = $this->app();
        $db = $app->db();
        $v = $this->vendor($app, 'Epsilon Ev', 'epsilon@satici.test');
        $mine = $this->product($app, $v, 'Epsilon Bardak', 120);
        $this->product($app, $v, 'Epsilon Çaydanlık', 450);
        $other = $this->vendor($app, 'Zeta Ev', 'zeta@satici.test');
        $theirs = $this->product($app, $other, 'Zeta Bardak', 110);

        $this->request('POST', '/satici-paneli/giris', ['email' => 'epsilon@satici.test', 'password' => 'satici-sifre-123']);
        $page = $this->request('GET', '/satici-paneli/magaza/tasarim');
        $this->assertSame(200, $page->status);
        $this->assertContains('Mağaza tasarımı', $page->body);

        $res = $this->request('POST', '/satici-paneli/magaza/tasarim', [
            'color' => '#7a1f3d',
            'new' => ['type' => 'slide', 'title' => 'Kış indirimi', 'link' => '/magaza/' . $this->slug($app, $v) . '?sekme=firsat', 'sort' => '1', 'active' => '1'],
        ], [], '', ['new_image' => $this->fakeImage(1200, 400, 'slayt.png')]);
        $this->assertSame(302, $res->status);
        $this->assertSame('#7a1f3d', (string) $db->value('SELECT store_color FROM vendors WHERE id = ?', [$v]));
        $slide = $db->first("SELECT * FROM vendor_store_blocks WHERE vendor_id = ? AND type = 'slide'", [$v]);
        $this->assertTrue((int) $slide['media_id'] > 0, 'slayt görseli yüklendi');

        $this->request('POST', '/satici-paneli/magaza/tasarim', ['color' => '#7a1f3d',
            'new' => ['type' => 'products', 'title' => 'Editörün seçtikleri', 'source' => 'selected', 'value' => $mine . ',' . $theirs, 'sort' => '2', 'active' => '1']]);
        $block = $db->first("SELECT * FROM vendor_store_blocks WHERE vendor_id = ? AND type = 'products'", [$v]);
        $this->assertSame((string) $mine, (string) $block['value'], 'başka satıcının ürünü seçilemez');

        $bad = $this->request('POST', '/satici-paneli/magaza/tasarim', ['color' => '#7a1f3d',
            'new' => ['type' => 'banner', 'title' => 'Dış', 'link' => 'https://kotu.example/giris', 'sort' => '3', 'active' => '1']], [], '', ['new_image' => $this->fakeImage(1200, 300)]);
        $this->assertSame(0, (int) $db->value("SELECT COUNT(*) FROM vendor_store_blocks WHERE vendor_id = ? AND type = 'banner'", [$v]), 'site dışı bağlantı kabul edilmez');
        $this->assertContains('Rafımda içindeki', $this->flash($app), 'hata söylenir');

        $store = $this->request('GET', '/magaza/' . $this->slug($app, $v))->body;
        $this->assertContains('#7a1f3d', $store);
        $this->assertContains('Kış indirimi', $store);
        $this->assertContains('Editörün seçtikleri', $store);
        $this->assertTrue(strpos($store, 'Kış indirimi') < strpos($store, 'Editörün seçtikleri'), 'sırayla');
        $this->assertNotContains('Zeta Bardak', $store);

        // satıcı başka satıcının bölümünü değiştiremez
        $this->request('POST', '/satici-paneli/cikis');
        $this->request('POST', '/satici-paneli/giris', ['email' => 'zeta@satici.test', 'password' => 'satici-sifre-123']);
        $this->request('POST', '/satici-paneli/magaza/tasarim', ['color' => '', 'blocks' => [$block['id'] => ['delete' => '1']]]);
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM vendor_store_blocks WHERE id = ?', [$block['id']]));
    }

    public function testAdminRemovesSellerImage(): void
    {
        $app = $this->app();
        $db = $app->db();
        $v = $this->vendor($app, 'Eta Moda', 'eta@satici.test');
        $this->request('POST', '/satici-paneli/giris', ['email' => 'eta@satici.test', 'password' => 'satici-sifre-123']);
        $this->request('POST', '/satici-paneli/magaza/tasarim', ['color' => '',
            'new' => ['type' => 'slide', 'title' => 'Uygunsuz', 'link' => '', 'sort' => '1', 'active' => '1']], [], '', ['new_image' => $this->fakeImage(1200, 400)]);
        $block = (int) $db->value("SELECT id FROM vendor_store_blocks WHERE vendor_id = ?", [$v]);
        $this->assertTrue($block > 0);
        $this->request('POST', '/satici-paneli/cikis');

        $this->loginAsAdmin();
        $page = $this->request('GET', '/yonetim/saticilar/' . $v)->body;
        $this->assertContains('Mağaza görselleri', $page);
        $res = $this->request('POST', '/yonetim/saticilar/' . $v . '/magaza-gorseli', ['block' => (string) $block, 'reason' => 'Uygunsuz görsel']);
        $this->assertSame(302, $res->status);
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM vendor_store_blocks WHERE id = ?', [$block]));
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM activity_log WHERE action = 'vendor.store_image_removed'"));
        $this->assertNotContains('Uygunsuz', $this->request('GET', '/magaza/' . $this->slug($app, $v))->body);
    }
}
