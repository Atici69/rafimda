<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

use Sp\Tests\Support\MarketHelpers;

/** Ana sayfada bol slider ve bol ürün vitrini (Yakup, 29 Aralık): ara sliderlar, kategori vitrinleri; site boşken boş bölüm görünmez. */
final class HomeRichTest extends TestCase
{
    use MarketHelpers;

    private function slide(\Sp\Core\App $app, string $position, string $title): void
    {
        $db = $app->db();
        $media = $app->container->get('media')->storeUpload($this->fakeImage(1750, 500, 's.png'), 1, $title);
        $db->insert('sliders', ['position' => $position, 'title' => $title, 'subtitle' => '', 'button_text' => '', 'link' => '/urunler', 'media_id' => (int) $media['id'],
            'mobile_media_id' => 0, 'theme' => 'dark', 'show_text' => 1, 'sort' => 0, 'active' => 1, 'starts_at' => null, 'ends_at' => null, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
    }

    public function testFreshInstallHasManySlidersAndShowcases(): void
    {
        $app = $this->market(['marketing']);
        $rows = $app->db()->all('SELECT type, config FROM home_sections WHERE active = 1 ORDER BY sort, id');
        $types = array_column($rows, 'type');
        $this->assertSame(3, count(array_keys($types, 'carousel', true)), 'üç ara slider');
        $this->assertTrue(count(array_keys($types, 'products', true)) >= 8, 'en az sekiz ürün vitrini: ' . count(array_keys($types, 'products', true)));
        $filters = array_map(fn($r) => (json_decode($r['config'], true) ?: [])['filter'] ?? '', array_filter($rows, fn($r) => $r['type'] === 'products'));
        foreach (['cok-satan', 'yeni', 'firsat', 'one-cikan', 'kategori'] as $f) {
            $this->assertTrue(in_array($f, $filters, true), $f);
        }
        $this->assertSame('hero', $types[0]);
    }

    public function testEmptySiteShowsNoEmptyBlocks(): void
    {
        $this->market(['marketing']);
        $home = $this->request('GET', '/')->body;
        $this->assertNotContains('class="container section carousel', $home, 'görsel yokken ara slider görünmez');
        $this->assertNotContains('class="grid"></div>', $home, 'boş ürün ızgarası yok');
        $this->assertNotContains('Kadın ürünleri', $home, 'ürünü olmayan kategori vitrini görünmez');
    }

    public function testCarouselsAndCategoryShowcasesFillFromPanelContent(): void
    {
        $app = $this->market(['marketing']);
        $db = $app->db();
        $this->slide($app, 'band1', 'Kış indirimi');
        $this->slide($app, 'band1', 'Okula dönüş');
        $this->slide($app, 'band2', 'Elektronik haftası');
        $kadin = (int) $db->value("SELECT id FROM categories WHERE slug = 'kadin'") ?: $db->insert('categories', ['parent_id' => 0, 'name' => 'Kadın', 'slug' => 'kadin', 'description' => '', 'sort' => 0, 'active' => 1, 'in_menu' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $leaf = $db->insert('categories', ['parent_id' => $kadin, 'name' => 'Elbise Test', 'slug' => 'elbise-test', 'description' => '', 'sort' => 0, 'active' => 1, 'in_menu' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $v = $this->vendor($app, 'Bol Satici', '9191919191');
        $this->product($app, $v, 'Çiçekli Elbise', 450, $leaf);
        $app->container->get('catalog')->flush();
        // kategori vitrini yoksa ekle (test ağacında "kadin" kökü sonradan açılmış olabilir)
        if (!$db->value("SELECT id FROM home_sections WHERE type = 'products' AND config LIKE ?", ['%"category":' . $kadin . '%'])) {
            $db->insert('home_sections', ['type' => 'products', 'title' => 'Kadın ürünleri', 'config' => json_encode(['filter' => 'kategori', 'category' => $kadin, 'limit' => 12]), 'sort' => 50, 'active' => 1]);
        }
        $app->cache()->flush('storefront.');
        $home = $this->request('GET', '/')->body;
        $this->assertSame(2, substr_count($home, 'class="container section carousel'), 'dolu iki ara slider');
        $this->assertContains('Kış indirimi', $home);
        $this->assertContains('Okula dönüş', $home);
        $this->assertContains('Elektronik haftası', $home);
        $this->assertContains('Kadın ürünleri', $home);
        $i = strpos($home, 'Kadın ürünleri');
        $part = substr($home, (int) $i, (int) strpos($home, '</section>', (int) $i) - (int) $i);
        $this->assertContains('Çiçekli Elbise', $part);
        $this->assertContains('/kategori/kadin', $part, 'tümünü gör kategoriye gider');
    }

    public function testPanelChoosesCategoryAndCarouselPosition(): void
    {
        $app = $this->market(['marketing']);
        $db = $app->db();
        $sec = (int) $db->value("SELECT id FROM home_sections WHERE type = 'products' ORDER BY sort LIMIT 1");
        $car = (int) $db->value("SELECT id FROM home_sections WHERE type = 'carousel' ORDER BY sort LIMIT 1");
        $cat = (int) $db->value('SELECT id FROM categories WHERE parent_id = 0 ORDER BY id LIMIT 1');
        $this->loginAsAdmin();
        $page = $this->request('GET', '/yonetim/vitrin')->body;
        $this->assertContains('Bir kategorinin ürünleri', $page);
        $this->assertContains('Ara slider 2', $page);
        $this->request('POST', '/yonetim/vitrin/bolumler', ['sections' => [
            $sec => ['title' => 'Seçili kategori', 'sort' => '1', 'active' => '1', 'limit' => '10', 'source' => 'kategori', 'category' => (string) $cat],
            $car => ['title' => 'Ara slider', 'sort' => '2', 'active' => '1', 'position' => 'band3'],
        ]]);
        $cfg = json_decode((string) $db->value('SELECT config FROM home_sections WHERE id = ?', [$sec]), true);
        $this->assertSame(['kategori', $cat], [$cfg['filter'], $cfg['category']]);
        $this->assertSame('band3', json_decode((string) $db->value('SELECT config FROM home_sections WHERE id = ?', [$car]), true)['position']);
        $this->assertContains('Ara slider 3', $this->request('GET', '/yonetim/vitrin/slider/yeni')->body, 'slider formunda yeni yerler');
    }

    public function testUntouchedFourteenPartHomeGetsRicherButEditedStays(): void
    {
        $app = $this->market(['marketing']);
        $db = $app->db();
        $db->query('DELETE FROM home_sections');
        $old = [['hero', 'Kampanyalar', [], 1], ['catstrip', 'Popüler kategoriler', ['limit' => 12], 1], ['deal', 'Günün fırsatları', [], 1],
            ['products', 'Çok satanlar', ['filter' => 'cok-satan', 'limit' => 12], 1], ['products', 'Yeni gelenler', ['filter' => 'yeni', 'limit' => 12], 1],
            ['stores', 'Öne çıkan mağazalar', [], 1], ['foryou', 'Sana özel öneriler', ['limit' => 12], 1], ['brands', 'Markalar', [], 1],
            ['banners', 'Kampanyalar ve avantajlar', [], 1], ['trust', 'Güvenli alışveriş', [], 1], ['newsletter', 'E-bülten', [], 1],
            ['why', 'Neden Rafımda?', [], 0], ['faq', 'Sık sorulan sorular', [], 0]];
        foreach ($old as $i => [$t, $title, $cfg, $on]) {
            $db->insert('home_sections', ['type' => $t, 'title' => $title, 'config' => json_encode((object) $cfg), 'sort' => $i, 'active' => $on]);
        }
        $m = require dirname(__DIR__) . '/modules/storefront/migrations/2026_12_29_130001_home_rich.php';
        $m['up'](new \Sp\Core\Database\Schema($db));
        $this->assertSame(3, (int) $db->value("SELECT COUNT(*) FROM home_sections WHERE type = 'carousel'"));
        $this->assertTrue((int) $db->value("SELECT COUNT(*) FROM home_sections WHERE type = 'products'") >= 8);
        // ikinci çalıştırma ve elle değiştirilmiş düzen: dokunulmaz
        $before = $db->all('SELECT id, type, title, sort, active FROM home_sections ORDER BY id');
        $m['up'](new \Sp\Core\Database\Schema($db));
        $this->assertSame($before, $db->all('SELECT id, type, title, sort, active FROM home_sections ORDER BY id'));
    }
}
