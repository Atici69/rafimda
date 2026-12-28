<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

use Sp\Tests\Support\MarketHelpers;

/** Vitrin: 3 seviyeli mega menü, aramada kategori/marka/mağaza önerisi, popüler markalar ve kategoriler, öne çıkan mağazalar, mağaza listesi. */
final class StorefrontNavigationTest extends TestCase
{
    use MarketHelpers;

    /** @return array{0: int, 1: int, 2: int} kök, 2. seviye, 3. seviye kategori */
    private function tree(\Sp\Core\App $app): array
    {
        $db = $app->db();
        $cat = fn(string $name, int $parent = 0) => $db->insert('categories', ['parent_id' => $parent, 'name' => $name, 'slug' => slugify($name),
            'description' => '', 'sort' => 0, 'active' => 1, 'in_menu' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $l1 = $cat('Ev ve Mutfak Test');
        $l2 = $cat('Sofra Gereçleri Test', $l1);
        $l3 = $cat('Kase Takımları Test', $l2);
        return [$l1, $l2, $l3];
    }

    public function testMegaMenuSuggestPopularAndStores(): void
    {
        $app = $this->market();
        $db = $app->db();
        [$l1, $l2, $l3] = $this->tree($app);
        $a = $this->vendor($app, 'Kuzey Mağaza', '2222222222');
        $b = $this->vendor($app, 'Güney Mağaza', '3333333333');
        $brand = $db->insert('brands', ['name' => 'Zeytinbrand', 'slug' => 'zeytinbrand', 'description' => '', 'active' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $pa = $this->product($app, $a, 'Zeytin Kasesi', 100, $l3);
        $db->update('products', ['brand_id' => $brand], ['id' => $pa]);
        $this->product($app, $b, 'Güney Ürünü', 50, $l3);
        $app->container->get('catalog')->flush();
        $app->cache()->flush();

        $home = $this->request('GET', '/')->body;
        $names = $db->first('SELECT (SELECT name FROM categories WHERE id = ?) AS n1, (SELECT name FROM categories WHERE id = ?) AS n2, (SELECT name FROM categories WHERE id = ?) AS n3', [$l1, $l2, $l3]);
        $this->assertContains('data-mega-panel', $home);
        $this->assertContains(e($names['n1']), $home);
        $this->assertContains(e($names['n2']), $home, '2. seviye sütun başlığı');
        $this->assertContains(e($names['n3']), $home, '3. seviye bağlantı');
        $this->assertContains('/magazalar', $home);

        $s = json_decode($this->request('GET', '/ara/oneri?q=zeytin', [], ['HTTP_ACCEPT' => 'application/json'])->body, true);
        $this->assertSame('Zeytin Kasesi', $s['items'][0]['name']);
        $this->assertSame(['Zeytinbrand'], array_column($s['brands'], 'name'));
        $s2 = json_decode($this->request('GET', '/ara/oneri?q=kuzey', [], ['HTTP_ACCEPT' => 'application/json'])->body, true);
        $this->assertSame(['Kuzey Mağaza'], array_column($s2['stores'], 'name'));
        $s3 = json_decode($this->request('GET', '/ara/oneri?q=' . urlencode(mb_substr($names['n3'], 0, 5)), [], ['HTTP_ACCEPT' => 'application/json'])->body, true);
        $this->assertTrue(in_array($names['n3'], array_column($s3['categories'], 'name'), true), 'kategori önerisi');

        $pop = $app->container->get('storefront')->popular(12);
        $this->assertSame(['Zeytinbrand'], array_column($pop['brands'], 'name'));
        $this->assertSame([$l3], array_map('intval', array_column($pop['categories'], 'id')));

        $q = new \Sp\Modules\Vendor\StoreQuery($app);
        $this->assertSame(2, count($q->stores()));
        $this->assertSame([], $q->stores(8, true), 'seçilmiş mağaza yok');
        $this->loginAsAdmin();
        $this->request('POST', '/yonetim/saticilar/' . $b . '/one-cikar', ['featured' => '1']);
        $this->assertSame(['Güney Mağaza'], array_column($q->stores(8, true), 'name'));
        $this->assertSame('Güney Mağaza', $q->stores()[0]['name'], 'öne çıkan önce');
        $list = $this->request('GET', '/magazalar');
        $this->assertSame(200, $list->status);
        $this->assertContains('Kuzey Mağaza', $list->body);
        $this->assertNotContains('Kuzey Mağaza', $this->request('GET', '/magazalar?q=g%C3%BCney')->body);
        // ana sayfa bölümleri
        $db->insert('home_sections', ['type' => 'stores', 'title' => 'Öne çıkan mağazalar', 'config' => '{}', 'sort' => 90, 'active' => 1]);
        $db->insert('home_sections', ['type' => 'popular', 'title' => 'Popüler', 'config' => '{}', 'sort' => 91, 'active' => 1]);
        $home = $this->request('GET', '/')->body;
        $this->assertContains('store-card', $home);
        $this->assertContains('Popüler kategoriler', $home);
    }
}
