<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\App;
use Sp\Tests\Support\MarketHelpers;

require_once __DIR__ . '/support/MarketHelpers.php';

/**
 * Tek ürün sayfasında çok satıcı (Yakup, 29 Aralık: "Tek sayfada çok satıcı"): aynı barkodlu ürünler birleşir, listede tek kart
 * görünür, ürün sayfasında bütün satıcıların teklifleri yan yana çıkar; öne çıkan teklif (Buybox) panelden ayarlanan kurala göre seçilir.
 */
final class BuyboxTest extends TestCase
{
    use MarketHelpers;

    /** @return array{0: App, 1: int, 2: int, 3: int} [app, kategori, A'nın ürünü (1000 TL, puan 9), B'nin ürünü (950 TL, puan 2)] */
    private function two(): array
    {
        $app = $this->market();
        $db = $app->db();
        $cat = (int) $db->value('SELECT c.id FROM categories c WHERE NOT EXISTS (SELECT 1 FROM categories k WHERE k.parent_id = c.id) ORDER BY c.id LIMIT 1');
        $a = $this->vendor($app, 'Guvenilir Satici', '1111111111');
        $b = $this->vendor($app, 'Ucuz Satici', '2222222222');
        $db->update('vendors', ['score' => 9.0, 'ship_days' => 1], ['id' => $a]);
        $db->update('vendors', ['score' => 2.0, 'ship_days' => 1], ['id' => $b]);
        $pa = $this->product($app, $a, 'Çelik Termos 1L', 1000, $cat);
        $pb = $this->product($app, $b, 'Çelik Termos 1L', 950, $cat);
        foreach ([$pa, $pb] as $id) {
            $db->update('products', ['barcode' => '8690000000024'], ['id' => $id]);
        }
        $app->container->get('vendor.buybox')->refreshAll();
        $app->container->get('catalog')->flush();
        return [$app, $cat, $pa, $pb];
    }

    private function slug(App $app, int $id): string
    {
        return (string) $app->db()->value('SELECT slug FROM products WHERE id = ?', [$id]);
    }

    public function testBalancedRuleWeighsSellerScoreAgainstPrice(): void
    {
        [$app, , $pa, $pb] = $this->two();
        // dengeli kural: B 50 TL ucuz ama puanı 2; puan farkı fiyattan ağır basar
        $this->assertSame($pa, $app->container->get('vendor.buybox')->winner($pb));
        $this->assertSame(1, (int) $app->db()->value('SELECT buybox FROM products WHERE id = ?', [$pa]));
        $this->assertSame(0, (int) $app->db()->value('SELECT buybox FROM products WHERE id = ?', [$pb]));
        // yalnızca fiyat kuralında en ucuz kazanır
        $app->settings()->set('vendor.buybox_rule', 'price');
        $app->container->get('vendor.buybox')->refreshAll();
        $this->assertSame($pb, $app->container->get('vendor.buybox')->winner($pa));
    }

    public function testOutOfStockOfferNeverWins(): void
    {
        [$app, , $pa, $pb] = $this->two();
        $app->container->get('catalog')->save(['stock' => 0], $pa);
        $this->assertSame($pb, $app->container->get('vendor.buybox')->winner($pa), 'stok değişince öne çıkan teklif yeniden seçilir');
        $this->assertSame(1, (int) $app->db()->value('SELECT buybox FROM products WHERE id = ?', [$pb]));
    }

    public function testListingShowsOneCardAndProductPageShowsAllOffers(): void
    {
        [$app, $cat, $pa, $pb] = $this->two();
        $catSlug = (string) $app->db()->value('SELECT slug FROM categories WHERE id = ?', [$cat]);
        $list = $this->request('GET', '/kategori/' . $catSlug)->body;
        $this->assertTrue(substr_count($list, '/urun/' . $this->slug($app, $pa) . '"') >= 1, 'kazanan teklif listede');
        $this->assertSame(0, substr_count($list, '/urun/' . $this->slug($app, $pb) . '"'), 'aynı ürünün ikinci kartı yok');
        $search = $this->request('GET', '/ara?q=Termos')->body;
        $this->assertSame(0, substr_count($search, '/urun/' . $this->slug($app, $pb) . '"'));

        foreach ([$pa, $pb] as $id) {
            $page = $this->request('GET', '/urun/' . $this->slug($app, $id))->body;
            $this->assertContains('Tüm satıcılar (2)', $page);
            $table = substr($page, (int) strpos($page, 'offers-table'), 6000);
            $this->assertContains('Guvenilir Satici', $table);
            $this->assertContains('Ucuz Satici', $table);
            $this->assertContains('Önerilen satıcı', $table);
            // tek adres: arama motoru için asıl sayfa kazanan teklif
            $this->assertContains('rel="canonical" href="' . url('/urun/' . $this->slug($app, $pa)) . '"', $page);
        }
        $loser = $this->request('GET', '/urun/' . $this->slug($app, $pb))->body;
        $this->assertContains('name="product_id" value="' . $pa . '"', substr($loser, (int) strpos($loser, 'offers-table'), 6000));
    }

    public function testDifferentBarcodesStaySeparate(): void
    {
        [$app, , $pa, $pb] = $this->two();
        $app->db()->update('products', ['barcode' => '8690000000031'], ['id' => $pb]);
        $app->container->get('vendor.buybox')->refreshAll();
        $this->assertSame(1, (int) $app->db()->value('SELECT buybox FROM products WHERE id = ?', [$pb]));
        $this->assertSame($pb, $app->container->get('vendor.buybox')->winner($pb));
        $this->assertNotContains('Tüm satıcılar', $this->request('GET', '/urun/' . $this->slug($app, $pa))->body);
    }

    public function testSellerAddsOfferToExistingProductByBarcode(): void
    {
        [$app, , $pa] = $this->two();
        $c = $this->vendor($app, 'Yeni Satici', '3333333333');
        $email = (string) $app->db()->value('SELECT email FROM vendor_users WHERE vendor_id = ?', [$c]);
        $r = $this->request('POST', '/satici-paneli/giris', ['email' => $email, 'password' => 'satici-sifre-123']);
        $this->assertSame(302, $r->status);
        $find = $this->request('GET', '/satici-paneli/urunler/teklif?barkod=8690000000024');
        $this->assertSame(200, $find->status);
        $this->assertContains('Çelik Termos 1L', $find->body);
        $r = $this->request('POST', '/satici-paneli/urunler/teklif', ['source_id' => (string) $pa, 'price' => '990', 'stock' => '7']);
        $this->assertSame(302, $r->status);
        $new = $app->db()->first('SELECT * FROM products WHERE vendor_id = ? ORDER BY id DESC LIMIT 1', [$c]);
        $this->assertSame('Çelik Termos 1L', $new['name']);
        $this->assertSame('8690000000024', $new['barcode']);
        $this->assertSame(990.0, (float) $new['price']);
        $this->assertSame(7, (int) $new['stock']);
        $this->assertSame((int) $app->db()->value('SELECT category_id FROM products WHERE id = ?', [$pa]), (int) $new['category_id']);
        $this->assertSame((int) $app->db()->value('SELECT COUNT(*) FROM product_images WHERE product_id = ?', [$pa]), (int) $app->db()->value('SELECT COUNT(*) FROM product_images WHERE product_id = ?', [(int) $new['id']]));
        // var olan ürüne teklif: içerik zaten onaylı, teklif fiyat ve stokla onaya gider (ayar açıkken)
        $this->assertSame('pending', $new['approval_status']);
    }

    public function testRulesAreAdminSettings(): void
    {
        $this->two();
        $this->loginAsAdmin();
        $page = $this->request('GET', '/yonetim/ayarlar')->body;
        foreach (['vendor__buybox_rule', 'vendor__buybox_score_weight', 'vendor__buybox_speed_weight', 'Yalnızca en düşük fiyat'] as $k) {
            $this->assertContains($k, $page, $k);
        }
    }
}
