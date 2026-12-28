<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

final class SellerBadgesTest extends TestCase
{
    use Support\MarketHelpers;

    public function testBadgesFollowButtonTopSellerFilterAndPopularBrands(): void
    {
        $app = $this->market();
        $db = $app->db();
        $a = $this->vendor($app, 'Satıcı A', '1111111111');
        $b = $this->vendor($app, 'Satıcı B', '2222222222');
        $brand = (int) $db->insert('brands', ['name' => 'Zeta Marka', 'slug' => 'zeta-marka', 'description' => '', 'active' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $brand2 = (int) $db->insert('brands', ['name' => 'Alfa Marka', 'slug' => 'alfa-marka', 'description' => '', 'active' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $pa = $this->product($app, $a, 'Rozet Ürünü A', 100);
        $pb = $this->product($app, $b, 'Rozet Ürünü B', 100);
        $pc = $this->product($app, $b, 'Rozet Ürünü C', 100);
        $db->update('products', ['brand_id' => $brand], ['id' => $pa]);
        $db->update('products', ['brand_id' => $brand], ['id' => $pb]);
        $db->update('products', ['brand_id' => $brand2], ['id' => $pc]);
        $db->insert('brand_authorizations', ['vendor_id' => $a, 'brand_id' => $brand, 'role' => 'authorized', 'status' => 'approved', 'document_path' => '', 'document_mime' => '',
            'expires_at' => null, 'note' => '', 'reason' => '', 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        // A başarılı satıcı: yüksek puan ve yeterli teslim
        $app->settings()->set('vendor.top_min_orders', '1');
        $db->update('vendors', ['score' => 9.5], ['id' => $a]);
        $db->update('vendors', ['score' => 6.0], ['id' => $b]);
        $o = $this->order($app, [$pa]);
        $vo = (int) $db->value('SELECT id FROM vendor_orders WHERE order_id = ?', [$o['id']]);
        $app->container->get('vendor.split')->setStatus($vo, 'shipped', ['tracking_number' => 'K1']);
        $app->container->get('vendor.split')->setStatus($vo, 'delivered');
        $app->container->get('catalog')->flush();

        $badges = array_column($app->container->get('vendors')->badges($app->container->get('vendors')->find($a), $brand), 'label');
        $this->assertSame(['Yetkili satıcı', 'Başarılı satıcı'], $badges);
        $this->assertSame([], $app->container->get('vendors')->badges($app->container->get('vendors')->find($b), $brand));

        $url = (string) parse_url(\Sp\Modules\Catalog\Catalog::productUrl($app->container->get('catalog')->find($pa)), PHP_URL_PATH);
        $page = $this->request('GET', $url)->body;
        $this->assertContains('Yetkili satıcı', $page);
        $this->assertContains('Takip et', $page);

        // ürün sayfasından takip: giriş yapınca takip edilir ve ürüne dönülür
        $this->request('POST', '/hesabim/kayit', ['first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'email' => 'ayse@test.local',
            'password' => 'gizli-sifre-1', 'password_confirm' => 'gizli-sifre-1', 'accept_kvkk' => '1']);
        $slug = (string) $db->value('SELECT slug FROM vendors WHERE id = ?', [$a]);
        $res = $this->request('POST', '/magaza/' . $slug . '/takip', ['geri' => 'urun'], ['HTTP_REFERER' => 'http://test.local' . $url]);
        $this->assertContains($url, (string) ($res->headers['Location'] ?? ''));
        $this->assertContains('Takiptesin', $this->request('GET', $url)->body);

        // satıcı tipi filtresi: yalnızca başarılı satıcıların ürünleri
        $list = $this->request('GET', '/ara?q=Rozet&basarili=1')->body;
        $this->assertContains('Rozet Ürünü A', $list);
        $this->assertNotContains('Rozet Ürünü B', $list);
        $this->assertContains('Başarılı satıcılar', $list);

        // marka filtresi: çok ürünlü marka üstte, sayıyla
        $all = $this->request('GET', '/ara?q=Rozet')->body;
        $this->assertTrue(strpos($all, 'Zeta Marka') < strpos($all, 'Alfa Marka'), 'popüler marka üstte');
        $this->assertContains('Zeta Marka <span class="muted">(2)</span>', $all);
    }
}
