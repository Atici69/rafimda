<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\App;

/**
 * Süpürgeci, Rafımda'da bir satıcı mağazası: yalnızca robot ve dikey süpürgeler, Süpürgeci sitesindeki fiyatla,
 * Süpürgeci'nin ürün beslemesinden (/feed/urunler.xml, gerçek stok adediyle) günlük aktarılır. 1 Ocak 2027'den beri robot ve dikey süpürge
 * yedek parçaları ve temizlik malzemeleri de gelir (ikisi de yönetimden ayrı ayrı kapatılabilir).
 */
final class SupurgeciStoreTest extends TestCase
{
    private function app(): App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'shipping', 'vendor', 'importer', 'feeds']);
        $db = $app->db();
        $db->query('DELETE FROM categories');
        $db->insert('categories', ['parent_id' => 0, 'name' => 'Robot Süpürge', 'slug' => 'eski-robot-supurge', 'active' => 1]);   // aynı adlı başka kategori
        $cat = fn(string $n, int $p) => $db->insert('categories', ['parent_id' => $p, 'name' => $n, 'slug' => $app->container->get('catalog')->uniqueSlug('categories', slugify($n)), 'active' => 1]);
        $el = $cat('Elektronik', 0);
        $ev = $cat('Elektrikli Ev Aletleri', $el);
        $robot = $cat('Robot Süpürge', $ev);
        foreach (['Moplu Robot Süpürge', 'Haritalamalı Robot Süpürge', 'İstasyonlu Robot Süpürge', 'Robot Süpürge Yedek Parça', 'Robot Süpürge Temizlik Malzemeleri'] as $n) {
            $cat($n, $robot);
        }
        $cat('Dikey Süpürge', $ev);
        $cat('Süpürge Yedek Parça', $cat('Süpürge', $ev));
        $app->container->get('catalog')->flush();
        return $app;
    }

    /** Süpürgeci'nin /feed/urunler.xml biçimi (gerçek stok adedi taşır) */
    private function feed(): string
    {
        $item = fn(string $id, string $name, string $cat, string $price, string $old, string $stock, string $barcode) => '<product><id>' . $id . '</id><name>' . $name . '</name>'
            . '<url>https://www.supurgeci.com.tr/urun/' . $id . '</url><image>https://www.supurgeci.com.tr/img/' . $id . '.jpg</image><price>' . $price . '</price>'
            . ($old !== '' ? '<old_price>' . $old . '</old_price>' : '') . '<currency>TRY</currency><brand>Roborock</brand><category>' . $cat . '</category>'
            . '<barcode>' . $barcode . '</barcode><model></model><stock>' . $stock . '</stock><in_stock>' . ($stock === '0' ? '0' : '1') . '</in_stock><condition>new</condition>'
            . '<shipping_price>0.00</shipping_price><description>' . $name . ' açıklaması</description></product>';
        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n<products>\n"
            . $item('SPG-R1', 'Roborock Q7 Max Robot Süpürge', 'Robot Süpürgeler', '14999.00', '15999.00', '4', '6970995780001')
            . $item('SPG-R2', 'Süpürgeci Roborock S8 Pro Robot Süpürge', 'Robot Süpürgeler &gt; İstasyonlu Robot Süpürge', '32999.00', '', '2', '6970995780002')
            . $item('SPG-D1', 'Roborock H60 Dikey Süpürge', 'Dikey Süpürgeler', '8999.00', '', '6', '6970995780003')
            . $item('SPG-P1', 'Roborock S7 Ana Fırça', 'Robot Süpürge Yedek Parçaları &gt; Roborock', '249.90', '', '30', '6970995780004')
            . $item('SPG-P2', 'Dikey Süpürge Filtre', 'Dikey Süpürge Yedek Parçaları', '199.90', '', '10', '6970995780005')
            . $item('SPG-T1', 'Robot Süpürge Temizlik Sıvısı', 'Robot Süpürge Temizlik Malzemeleri', '149.90', '', '9', '6970995780006')
            . '</products>';
    }

    public function testSupurgeciStoreIsReadyAfterInstall(): void
    {
        $app = $this->app();
        $v = $app->db()->first("SELECT * FROM vendors WHERE slug = 'supurgeci'");
        $this->assertTrue($v !== null, 'Süpürgeci mağazası kurulmalı');
        $this->assertSame('approved', $v['status']);
        $this->assertSame(1, (int) $v['auto_approve']);
        $s = $app->db()->first('SELECT * FROM import_sources WHERE vendor_id = ?', [(int) $v['id']]);
        $this->assertTrue($s !== null, 'Süpürgeci aktarımı tanımlı olmalı');
        $this->assertSame('https://www.supurgeci.com.tr/feed/urunler.xml', $s['url']);
        $this->assertSame(1440, (int) $s['schedule_minutes']);
        // kurulumda ürün yok, aktarım zamanlanmış görevle gelir
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM products WHERE vendor_id = ?', [(int) $v['id']]));
    }

    public function testVacuumsAndSparePartsAreImportedAtSitePrices(): void
    {
        $app = $this->app();
        $db = $app->db();
        [$vid, $sid] = $this->source($app);
        $res = $app->container->get('importer')->runNow($sid);

        $rows = $db->all('SELECT p.name, p.price, p.compare_price, p.stock, p.active, p.approval_status, c.name AS cat FROM products p JOIN categories c ON c.id = p.category_id WHERE p.vendor_id = ? ORDER BY p.name', [$vid]);
        $by = array_column($rows, null, 'name');
        $this->assertSame(['Dikey Süpürge Filtre', 'Roborock H60 Dikey Süpürge', 'Roborock Q7 Max Robot Süpürge', 'Roborock S7 Ana Fırça', 'Roborock S8 Pro Robot Süpürge',
            'Robot Süpürge Temizlik Sıvısı'], array_column($rows, 'name'));
        $this->assertSame('Robot Süpürge Temizlik Malzemeleri', $by['Robot Süpürge Temizlik Sıvısı']['cat']);
        $this->assertSame(149.9, (float) $by['Robot Süpürge Temizlik Sıvısı']['price']);
        $this->assertSame('Dikey Süpürge', $by['Roborock H60 Dikey Süpürge']['cat']);
        $this->assertSame('İstasyonlu Robot Süpürge', $by['Roborock S8 Pro Robot Süpürge']['cat']);
        $this->assertSame('Haritalamalı Robot Süpürge', $by['Roborock Q7 Max Robot Süpürge']['cat']);
        // yedek parçalar kendi yedek parça kategorilerinde
        $this->assertSame('Robot Süpürge Yedek Parça', $by['Roborock S7 Ana Fırça']['cat']);
        $this->assertSame('Süpürge Yedek Parça', $by['Dikey Süpürge Filtre']['cat']);
        // Süpürgeci'deki satış fiyatı aynen; indirimdeyse eski fiyat üstü çizili
        $this->assertSame(14999.0, (float) $by['Roborock Q7 Max Robot Süpürge']['price']);
        $this->assertSame(15999.0, (float) $by['Roborock Q7 Max Robot Süpürge']['compare_price']);
        $this->assertSame(32999.0, (float) $by['Roborock S8 Pro Robot Süpürge']['price']);
        $this->assertSame(249.9, (float) $by['Roborock S7 Ana Fırça']['price']);
        $this->assertSame(6, (int) $by['Roborock H60 Dikey Süpürge']['stock']);
        $this->assertSame(30, (int) $by['Roborock S7 Ana Fırça']['stock']);
        foreach ($rows as $r) {
            $this->assertSame('approved', $r['approval_status']);
            $this->assertSame(1, (int) $r['active']);
        }
        $this->assertSame(6, (int) $res['created']);
        $this->assertSame(0, (int) $res['skipped']);
        $this->assertSame(6, (int) $db->value("SELECT COUNT(*) FROM jobs WHERE type = 'importer.images'"));
    }

    /** Yakup, 2 Ocak 2027: toplu silinen Süpürgeci ürünleri aktarım "bir daha getirmesin"; öteki ürünler stoksuz ya da kapalı kalmasın. */
    public function testPurgedProductsAreNotImportedAgain(): void
    {
        $app = $this->app();
        $db = $app->db();
        [$vid, $sid] = $this->source($app);
        $imp = $app->container->get('importer');
        $imp->runNow($sid);
        $parts = [(int) $db->value("SELECT id FROM categories WHERE name = 'Robot Süpürge Yedek Parça'"), (int) $db->value("SELECT id FROM categories WHERE name = 'Süpürge Yedek Parça'")];
        $purge = $app->container->get('catalog.purge');
        $this->assertSame(2, $purge->count($parts));
        $this->assertSame([['name' => 'Süpürgeci', 'n' => 2]], $purge->byVendor($parts), 'önizlemede satıcı adı');
        $res = $purge->step($parts);
        $this->assertSame(['deleted' => 2, 'remaining' => 0], $res);
        $db->update('import_sources', ['last_run_at' => null], ['id' => $sid]);
        $run = $imp->runNow($sid);
        $this->assertSame('done', $run['status'], (string) $run['message']);
        $this->assertSame(0, (int) $run['created']);
        $this->assertSame(2, (int) $run['skipped']);
        $this->assertSame(0, $purge->count($parts), 'silinen parçalar geri gelmedi');
        $this->assertSame(4, (int) $db->value('SELECT COUNT(*) FROM products WHERE vendor_id = ? AND active = 1 AND stock > 0', [$vid]), 'öteki ürünler açık ve stoklu');
    }

    public function testSparePartsCanBeSwitchedOffAndBackOn(): void
    {
        $app = $this->app();
        $db = $app->db();
        [$vid, $sid] = $this->source($app);
        $app->container->get('importer')->runNow($sid);
        $this->loginAsAdmin();
        $active = fn() => array_column($db->all('SELECT name, active FROM products WHERE vendor_id = ? ORDER BY name', [$vid]), 'active', 'name');

        // kapat: parçalar satışa kapanır, süpürgeler kalır
        $this->request('POST', '/yonetim/ayarlar', ['feeds__max_items' => '50000']);
        $this->assertSame('0', setting('feeds.parts'));
        $a = $active();
        $this->assertSame(0, (int) $a['Roborock S7 Ana Fırça']);
        $this->assertSame(0, (int) $a['Dikey Süpürge Filtre']);
        $this->assertSame(1, (int) $a['Roborock Q7 Max Robot Süpürge']);
        // kapalıyken aktarım parçaları açmaz; süpürgelerin stok koruması bozulmaz
        $app->container->get('importer')->runNow($sid);
        $this->assertSame(0, (int) $active()['Roborock S7 Ana Fırça']);
        // yönetimin elle kapattığı bir parça açınca da kapalı kalır
        $db->update('products', ['source_hidden' => 0], ['name' => 'Dikey Süpürge Filtre']);

        // aç: yalnızca bu yüzden kapananlar geri gelir
        $this->request('POST', '/yonetim/ayarlar', ['feeds__max_items' => '50000', 'feeds__parts' => '1']);
        $a = $active();
        $this->assertSame(1, (int) $a['Roborock S7 Ana Fırça']);
        $this->assertSame(0, (int) $a['Dikey Süpürge Filtre']);
        $this->assertSame(0, (int) $a['Robot Süpürge Temizlik Sıvısı'], 'temizlik malzemeleri kendi ayarıyla kapalı kalır');
        $this->request('POST', '/yonetim/ayarlar', ['feeds__max_items' => '50000', 'feeds__parts' => '1', 'feeds__supplies' => '1']);
        $this->assertSame(1, (int) $active()['Robot Süpürge Temizlik Sıvısı']);
    }

    public function testPartsDoNotCrowdHomeShowcases(): void
    {
        $app = $this->app();
        [$vid, $sid] = $this->source($app);
        $app->container->get('importer')->runNow($sid);
        $db = $app->db();
        foreach ($db->all('SELECT id FROM products WHERE vendor_id = ?', [$vid]) as $p) {
            $f = $this->fakeImage();
            $m = $app->container->get('media')->storeFile($f['tmp_name'], 'urun.png');
            $app->container->get('catalog')->attachImage((int) $p['id'], (int) $m['id'], 'ürün');
        }
        // parçalar en yeni olsa da genel "yeni gelenler" vitrininde önce süpürgeler gelir
        $db->query("UPDATE products SET created_at = '2030-01-01 00:00:00' WHERE name LIKE '%Fırça%' OR name LIKE '%Filtre%' OR name LIKE '%Sıvısı%'");
        $app->container->get('catalog')->flush();
        $names = array_column($app->container->get('storefront')->products('yeni', 3), 'name');
        sort($names);
        $this->assertSame(['Roborock H60 Dikey Süpürge', 'Roborock Q7 Max Robot Süpürge', 'Roborock S8 Pro Robot Süpürge'], $names);
        // vitrin doldurulamazsa parçalar da girer; temizlik malzemeleri ana sayfada hiç görünmez
        $all = array_column($app->container->get('storefront')->products('yeni', 10), 'name');
        $this->assertSame(5, count($all));
        $this->assertNotContains('Sıvısı', implode('|', $all));
        $this->assertNotContains('Temizlik Sıvısı', $this->request('GET', '/')->body);
        // kategori sayfasında ve aramada görünür
        $this->assertContains('Robot Süpürge Temizlik Sıvısı', $this->request('GET', '/ara?q=temizlik')->body);
    }

    public function testSearchTreatsDottedAndDotlessIAlike(): void
    {
        $app = $this->app();
        $id = $app->container->get('catalog')->save(['name' => 'MIOJI Mio 8 Plus', 'price' => 100, 'stock' => 1, 'track_stock' => 1, 'active' => 1]);
        foreach (['mioji', 'MIOJI', 'mıojı', 'Mioji mio'] as $q) {
            $this->assertSame([$id], array_map('intval', array_column($app->container->get('catalog')->query(['q' => $q])['rows'], 'id')), $q);
        }
    }

    /** @return array{0: int, 1: int} */
    private function source(App $app): array
    {
        $db = $app->db();
        $vid = (int) $db->value("SELECT id FROM vendors WHERE slug = 'supurgeci'");
        $sid = (int) $db->value('SELECT id FROM import_sources WHERE vendor_id = ?', [$vid]);
        $body = $this->feed();
        $app->container->instance('importer.downloader', fn($u, $dest) => file_put_contents($dest, $body));
        return [$vid, $sid];
    }

    public function testAutoApproveIsAnAdminToggle(): void
    {
        $app = $this->app();
        $this->loginAsAdmin();
        $vid = (int) $app->db()->value("SELECT id FROM vendors WHERE slug = 'supurgeci'");
        $page = $this->request('GET', "/yonetim/saticilar/$vid")->body;
        $this->assertContains('Ürünleri onaysız yayınlansın', $page);
        $r = $this->request('POST', "/yonetim/saticilar/$vid/onaysiz", ['auto' => '0']);
        $this->assertSame(302, $r->status);
        $this->assertSame(0, (int) $app->db()->value('SELECT auto_approve FROM vendors WHERE id = ?', [$vid]));
    }
}
