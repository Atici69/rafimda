<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

final class BrandRequestsAlertsTest extends TestCase
{
    use Support\MarketHelpers;

    private function sellerProductWithBrand(\Sp\Core\App $app, string $brand): int
    {
        $cat = (int) $app->db()->value('SELECT c.id FROM categories c WHERE NOT EXISTS (SELECT 1 FROM categories x WHERE x.parent_id = c.id) ORDER BY c.id LIMIT 1');
        $this->request('POST', '/satici-paneli/urunler/yeni', ['name' => 'Markalı Ürün ' . $brand, 'category_id' => (string) $cat, 'price' => '250', 'stock' => '5', 'brand' => $brand,
            'description' => 'Açıklama metni', 'barcode' => '869' . random_int(1000000000, 9999999999)]);
        return (int) $app->db()->value('SELECT id FROM products WHERE name = ?', ['Markalı Ürün ' . $brand]);
    }

    public function testNewSellerBrandWaitsAndAdminApprovesMergesRejects(): void
    {
        $app = $this->market();
        $app->settings()->set('vendor.product_approval', '0');
        $this->vendor($app, 'Satıcı A', '1111111111');
        $existing = (int) $app->db()->insert('brands', ['name' => 'Bilinen Marka', 'slug' => 'bilinen-marka', 'description' => '', 'active' => 1, 'created_at' => $app->db()->now(), 'updated_at' => $app->db()->now()]);
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        $p1 = $this->sellerProductWithBrand($app, 'Yeni Marka Bir');
        $p2 = $this->sellerProductWithBrand($app, 'Bilinen Markaa');
        $p3 = $this->sellerProductWithBrand($app, 'Sahte Marka');
        $this->assertTrue($p1 > 0 && $p2 > 0 && $p3 > 0, 'ürünler kaydedildi');
        $b1 = (int) $app->db()->value('SELECT brand_id FROM products WHERE id = ?', [$p1]);
        $this->assertSame(0, (int) $app->db()->value('SELECT active FROM brands WHERE id = ?', [$b1]), 'yeni marka onay bekler');
        $this->assertSame(3, (int) $app->db()->value('SELECT COUNT(*) FROM brands WHERE requested_by > 0 AND active = 0'));
        // bilinen marka yazılınca onay gerekmez
        $p4 = $this->sellerProductWithBrand($app, 'Bilinen Marka');
        $this->assertSame($existing, (int) $app->db()->value('SELECT brand_id FROM products WHERE id = ?', [$p4]));

        $this->request('POST', '/satici-paneli/cikis');
        $this->loginAsAdmin();
        $page = $this->request('GET', '/yonetim/marka-talepleri')->body;
        $this->assertContains('Yeni Marka Bir', $page);
        $b2 = (int) $app->db()->value('SELECT brand_id FROM products WHERE id = ?', [$p2]);
        $b3 = (int) $app->db()->value('SELECT brand_id FROM products WHERE id = ?', [$p3]);
        $this->request('POST', '/yonetim/marka-talepleri/' . $b1, ['islem' => 'approve']);
        $this->request('POST', '/yonetim/marka-talepleri/' . $b2, ['islem' => 'merge', 'target_id' => (string) $existing]);
        $this->request('POST', '/yonetim/marka-talepleri/' . $b3, ['islem' => 'reject', 'note' => '']);
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM brands WHERE id = ?', [$b3]), 'gerekçesiz ret olmaz');
        $this->request('POST', '/yonetim/marka-talepleri/' . $b3, ['islem' => 'reject', 'note' => 'Marka tescili bulunamadı.']);
        $this->assertSame(1, (int) $app->db()->value('SELECT active FROM brands WHERE id = ?', [$b1]));
        $this->assertSame($existing, (int) $app->db()->value('SELECT brand_id FROM products WHERE id = ?', [$p2]));
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM brands WHERE id IN (?, ?)', [$b2, $b3]));
        $this->assertSame(0, (int) $app->db()->value('SELECT brand_id FROM products WHERE id = ?', [$p3]));
        $this->assertContains('Marka talebiniz sonuçlandı', implode(' | ', array_column($app->mailer()->sent, 'subject')));
    }

    public function testPriceDropAndFastGrowthAlerts(): void
    {
        $app = $this->market();
        $platform = $app->container->get('vendors')->platformId();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $pid = $this->product($app, $a, 'Fiyatı Düşen', 1000);
        $own = $this->product($app, $platform, 'Rafımda Ürünü', 1000);
        $catalog = $app->container->get('catalog');
        $catalog->save(['price' => 700], $pid);
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM vendor_alerts'), '%30 düşüş sınırın altında');
        $catalog->save(['price' => 300], $pid);
        $catalog->save(['price' => 100], $own);
        $this->assertSame(1, (int) $app->db()->value("SELECT COUNT(*) FROM vendor_alerts WHERE kind = 'price_drop' AND product_id = ?", [$pid]));
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM vendor_alerts WHERE product_id = ?', [$own]), 'Rafımda ürünü uyarı vermez');
        $catalog->save(['price' => 100], $pid);
        $this->assertSame(1, (int) $app->db()->value("SELECT COUNT(*) FROM vendor_alerts WHERE kind = 'price_drop'"), 'açık uyarı tekrarlanmaz');

        // hızlı büyüme: yeni mağaza, 7 günde sınırı aşan satış
        $app->settings()->set('vendor.alert_new_seller_sales', '500');
        $big = $this->product($app, $a, 'Çok Satan', 600);
        $this->order($app, [$big]);
        $alerts = $app->container->get('vendor.alerts');
        $this->assertSame(1, $alerts->scanGrowth());
        $this->assertSame(0, $alerts->scanGrowth(), 'ikinci taramada tekrar yok');

        $this->loginAsAdmin();
        $page = $this->request('GET', '/yonetim/risk-uyarilari')->body;
        $this->assertContains('Ani fiyat düşüşü', $page);
        $this->assertContains('Hızlı büyüyen yeni mağaza', $page);
        $id = (int) $app->db()->value("SELECT id FROM vendor_alerts WHERE kind = 'price_drop'");
        $this->request('POST', '/yonetim/risk-uyarilari/' . $id . '/kapat');
        $this->assertSame('closed', $app->db()->value('SELECT status FROM vendor_alerts WHERE id = ?', [$id]));
    }
}
