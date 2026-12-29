<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

use Sp\Tests\Support\MarketHelpers;

/** Talimat madde 3: 14 bölümlük ana sayfa, her bölüm panelden yönetilir; sahte iddia yok; sana özel öneriler gerçek gezinmeden. */
final class HomeShowcaseTest extends TestCase
{
    use MarketHelpers;

    public const ORDER = ['hero', 'catstrip', 'deal', 'products', 'products', 'stores', 'foryou', 'brands', 'banners', 'trust', 'newsletter'];

    /** Talimattaki 14 parça bu sırayla bulunur; aralarında ek slider ve vitrinler olabilir (29 Aralık "bol slider, bol ürün"). @param list<mixed> $need @param list<mixed> $have */
    public static function assertSubsequence(array $need, array $have): void
    {
        $i = 0;
        foreach ($have as $h) {
            if ($i < count($need) && $h === $need[$i]) {
                $i++;
            }
        }
        if ($i !== count($need)) {
            throw new \RuntimeException('Sıra bulunamadı: ' . json_encode($need) . ' içinde ' . json_encode($have));
        }
    }

    /** Bir bölümün HTML'i: işaretin geçtiği yerden bölümün sonuna kadar. */
    private function sectionOf(string $html, string $marker): string
    {
        $i = strpos($html, $marker);
        $this->assertTrue($i !== false, $marker . ' sayfada yok');
        $end = strpos($html, '</section>', (int) $i);
        return substr($html, (int) $i, ($end === false ? strlen($html) : $end) - (int) $i);
    }

    public function testFreshInstallHasFourteenPartOrder(): void
    {
        $app = $this->market(['marketing']);
        $rows = $app->db()->all('SELECT type, title, config FROM home_sections WHERE active = 1 ORDER BY sort, id');
        self::assertSubsequence(self::ORDER, array_column($rows, 'type'));
        $titles = array_column($rows, 'title');
        foreach (['Popüler kategoriler', 'Günün fırsatları', 'Çok satanlar', 'Yeni gelenler', 'Öne çıkan mağazalar', 'Sana özel öneriler', 'Markalar', 'Kampanyalar ve avantajlar', 'Güvenli alışveriş'] as $t) {
            $this->assertTrue(in_array($t, $titles, true), $t);
        }
        $filters = array_map(fn($r) => (json_decode($r['config'], true) ?: [])['filter'] ?? null, array_values(array_filter($rows, fn($r) => $r['type'] === 'products')));
        self::assertSubsequence(['cok-satan', 'yeni'], $filters);
    }

    public function testEmptySiteMakesNoFalseClaimsAndShowsSloganOnce(): void
    {
        $this->market(['marketing']);
        $home = $this->request('GET', '/')->body;
        $this->assertNotContains('Binlerce', $home);
        $this->assertNotContains('binlerce', $home);
        $body = substr($home, (int) strpos($home, '<body'));
        $this->assertSame(1, substr_count($body, 'Rafında yoksa, Rafımda var!'), 'slogan sayfada bir kez, başlıkta');
        $this->assertNotContains('/ikinci-el"', $home, 'Süpürgeci ikinci el kutusu kalktı');
        $this->assertContains('/satici-ol', $home, 'satıcı çağrısı');
        $this->assertContains('cs-ico', $home, 'ana kategorilerde simge (harf değil)');
        $this->assertNotContains('Sana özel öneriler', $home, 'gezinme yokken öneri bölümü görünmez');
    }

    public function testPanelPicksProductsCategoriesAndStores(): void
    {
        $app = $this->market(['marketing']);
        $db = $app->db();
        $leaf = (int) $db->value('SELECT c.id FROM categories c WHERE NOT EXISTS (SELECT 1 FROM categories k WHERE k.parent_id = c.id) ORDER BY c.id LIMIT 1');
        $v = $this->vendor($app, 'Vitrin Satici', '3333333333');
        $w = $this->vendor($app, 'Diger Satici', '4444444444');
        $p1 = $this->product($app, $v, 'Seçilen Lamba', 150, $leaf);
        $p2 = $this->product($app, $w, 'Seçilmeyen Masa', 90, $leaf);
        $db->update('products', ['sold_count' => 50], ['id' => $p2]);
        $app->container->get('catalog')->flush();
        $sec = $db->first("SELECT id FROM home_sections WHERE type = 'products' ORDER BY sort LIMIT 1");
        $stores = $db->first("SELECT id FROM home_sections WHERE type = 'stores'");
        $cats = $db->first("SELECT id FROM home_sections WHERE type = 'catstrip'");
        $root = $db->insert('categories', ['parent_id' => 0, 'name' => 'Elektronik', 'slug' => 'elektronik-test', 'description' => '', 'sort' => 99, 'active' => 1, 'in_menu' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $this->loginAsAdmin();
        $r = $this->request('POST', '/yonetim/vitrin/bolumler', ['sections' => [
            $sec['id'] => ['title' => 'Editörün seçtikleri', 'sort' => '3', 'active' => '1', 'limit' => '8', 'source' => 'manual', 'products' => (string) $p1],
            $stores['id'] => ['title' => 'Öne çıkan mağazalar', 'sort' => '5', 'active' => '1', 'vendors' => [(string) $w]],
            $cats['id'] => ['title' => 'Popüler kategoriler', 'sort' => '1', 'active' => '1', 'limit' => '12', 'categories' => [(string) $root]],
        ]]);
        $this->assertSame(302, $r->status);
        $page = $this->request('GET', '/yonetim/vitrin');
        $this->assertSame(200, $page->status);
        $this->assertContains('Elle seçilen ürünler', $page->body);
        $this->assertContains('Gösterilecek mağazalar', $page->body);
        $this->assertContains('Gösterilecek kategoriler', $page->body);
        $cfg = json_decode((string) $db->value('SELECT config FROM home_sections WHERE id = ?', [$sec['id']]), true);
        $this->assertSame(['filter' => 'manual', 'ids' => [$p1]], array_intersect_key($cfg, ['filter' => 1, 'ids' => 1]));
        $this->logout();
        $home = $this->request('GET', '/')->body;
        $this->assertContains('Editörün seçtikleri', $home);
        $part = $this->sectionOf($home, 'Editörün seçtikleri');
        $this->assertContains('Seçilen Lamba', $part);
        $this->assertNotContains('Seçilmeyen Masa', $part, 'elle seçilen bölümde yalnızca seçilen ürün');
        $storePart = $this->sectionOf($home, 'Öne çıkan mağazalar');
        $this->assertContains('Diger Satici', $storePart);
        $this->assertNotContains('Vitrin Satici', $storePart);
        $catPart = $this->sectionOf($home, 'catstrip-row');
        $this->assertContains('Elektronik', $catPart);
        $this->assertSame(1, substr_count($catPart, 'cs-name'), 'yalnızca seçilen kategori');
    }

    public function testForYouUsesRealBrowsingOnly(): void
    {
        $app = $this->market(['marketing']);
        $leaf = (int) $app->db()->value('SELECT c.id FROM categories c WHERE NOT EXISTS (SELECT 1 FROM categories k WHERE k.parent_id = c.id) ORDER BY c.id LIMIT 1');
        $other = (int) $app->db()->value('SELECT c.id FROM categories c WHERE NOT EXISTS (SELECT 1 FROM categories k WHERE k.parent_id = c.id) ORDER BY c.id DESC LIMIT 1');
        $v = $this->vendor($app, 'Oneri Satici', '5555555555');
        $seen = $this->product($app, $v, 'Gezilen Kupa', 40, $leaf);
        $this->product($app, $v, 'Benzer Kupa', 45, $leaf);
        $this->product($app, $v, 'Alakasız Halı', 300, $other);
        $app->container->get('catalog')->flush();
        $this->assertNotContains('Sana özel öneriler', $this->request('GET', '/')->body);
        $slug = (string) $app->db()->value('SELECT slug FROM products WHERE id = ?', [$seen]);
        $this->request('GET', '/urun/' . $slug);
        $home = $this->request('GET', '/')->body;
        $this->assertContains('Sana özel öneriler', $home);
        $part = $this->sectionOf($home, 'Sana özel öneriler');
        $this->assertContains('Benzer Kupa', $part, 'gezdiği kategoriden');
        $this->assertNotContains('Gezilen Kupa', $part, 'zaten gezdiğini önermez');
        $this->assertNotContains('Alakasız Halı', $part);
    }

    public function testUntouchedMarketplaceHomeMovesToNewOrderButEditedHomeStays(): void
    {
        $app = $this->market(['marketing']);
        $db = $app->db();
        // bir önceki sürümün varsayılan düzeni (canlı kurulumdaki gibi)
        $db->query('DELETE FROM home_sections');
        $i = 0;
        foreach (['hero', 'catstrip', 'deal', 'products', 'popular', 'stores', 'banners', 'categories', 'brands', 'trust', 'newsletter', 'why', 'faq'] as $t) {
            $db->insert('home_sections', ['type' => $t, 'title' => $t, 'config' => $t === 'products' ? '{"tabs":{"cok-satan":"Çok satanlar","yeni":"Yeni gelenler"}}' : '{}', 'sort' => $i++, 'active' => in_array($t, ['why', 'faq'], true) ? 0 : 1]);
        }
        $m = require dirname(__DIR__) . '/modules/storefront/migrations/2026_12_29_100001_home_fourteen.php';
        $m['up'](new \Sp\Core\Database\Schema($db));
        $types = array_column($db->all('SELECT type FROM home_sections WHERE active = 1 ORDER BY sort, id'), 'type');
        $this->assertSame(self::ORDER, $types);
        // elle değiştirilmiş düzene dokunulmaz
        $db->update('home_sections', ['title' => 'Benim başlığım'], ['type' => 'hero']);
        $before = $db->all('SELECT id, type, title, sort, active FROM home_sections ORDER BY id');
        $m['up'](new \Sp\Core\Database\Schema($db));
        $this->assertSame($before, $db->all('SELECT id, type, title, sort, active FROM home_sections ORDER BY id'));
    }
}
