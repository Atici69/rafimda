<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

use Sp\Tests\Support\MarketHelpers;

/** Pazaryeri ana sayfası: Trendyol tarzı bölüm sırası, yuvarlak kategori şeridi, Süpürgeci yazılarının kalkması, onaysız ürünün listelenmemesi. */
final class MarketplaceHomeTest extends TestCase
{
    use MarketHelpers;

    public function testFreshInstallUsesMarketplaceHomeAndHidesNeverApprovedProducts(): void
    {
        $app = $this->market(['marketing']);
        $db = $app->db();
        $types = array_column($db->all('SELECT type FROM home_sections WHERE active = 1 ORDER BY sort, id'), 'type');
        $this->assertSame(['hero', 'catstrip', 'deal', 'products', 'popular', 'stores', 'banners', 'categories', 'brands', 'trust', 'newsletter'], $types);
        $this->assertSame(2, (int) $db->value("SELECT COUNT(*) FROM home_sections WHERE type IN ('why','faq') AND active = 0"), 'kapatılır, silinmez');

        $root = $db->insert('categories', ['parent_id' => 0, 'name' => 'Ev Yaşam Test', 'slug' => 'ev-yasam-test', 'description' => '', 'sort' => 0, 'active' => 1, 'in_menu' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $ok = $this->product($app, $a, 'Onaylı Vazo', 100, $root);
        $bad = $this->product($app, $a, 'Onaysız Vazo', 100, $root);
        $db->update('products', ['approval_status' => 'pending', 'approved_at' => null], ['id' => $bad]);   // yayında görünse bile hiç onaylanmamış
        $app->container->get('catalog')->flush();
        $home = $this->request('GET', '/')->body;
        $this->assertContains('catstrip-row', $home);
        $this->assertContains('Ev Yaşam Test', $home);
        $this->assertNotContains('doğru parçayı', $home, 'Süpürgeci yazısı kalktı');
        $this->assertNotContains('Robot Süpürgeler', $home, 'süpürge büyük kartları yok');
        $list = $this->request('GET', '/kategori/ev-yasam-test')->body;
        $this->assertContains('Onaylı Vazo', $list);
        $this->assertNotContains('Onaysız Vazo', $list);
        $this->assertSame(1, $app->container->get('catalog')->query(['category' => $root], 1, 10)['total']);
        $this->assertSame(2, $app->container->get('catalog')->query(['category' => $root, 'active' => null], 1, 10)['total'], 'yönetim listesi hepsini görür');
        $this->assertNotContains('Model adını', (string) file_get_contents(dirname(__DIR__) . '/themes/rafimda/assets/js/store.js'));
    }

    public function testEditedHomeIsNotTouched(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront']);
        $types = array_column($app->db()->all('SELECT type FROM home_sections ORDER BY sort, id'), 'type');
        $this->assertTrue(in_array('catstrip', $types, true), 'ilk kurulumda pazaryeri düzeni');
        // yönetici bölüm silip eklediyse ikinci çalıştırma dokunmaz
        $m = require dirname(__DIR__) . '/modules/storefront/migrations/2026_12_28_270001_marketplace_home.php';
        $before = $app->db()->all('SELECT id, type, sort, active FROM home_sections ORDER BY id');
        $m["up"](new \Sp\Core\Database\Schema($app->db()));
        $this->assertSame($before, $app->db()->all('SELECT id, type, sort, active FROM home_sections ORDER BY id'));
    }
}
