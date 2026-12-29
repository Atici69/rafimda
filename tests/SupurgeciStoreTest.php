<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\App;

/**
 * Süpürgeci, Rafımda'da bir satıcı mağazası: yalnızca robot ve dikey süpürgeler, Süpürgeci sitesindeki fiyatla,
 * Süpürgeci'nin ürün beslemesinden (/feed/urunler.xml, gerçek stok adediyle) günlük aktarılır. Yedek parça ve aksesuar aktarılmaz.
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
        foreach (['Moplu Robot Süpürge', 'Haritalamalı Robot Süpürge', 'İstasyonlu Robot Süpürge', 'Robot Süpürge Yedek Parça'] as $n) {
            $cat($n, $robot);
        }
        $cat('Dikey Süpürge', $ev);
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

    public function testOnlyRobotAndStickVacuumsAreImportedAtSitePrices(): void
    {
        $app = $this->app();
        $db = $app->db();
        $vid = (int) $db->value("SELECT id FROM vendors WHERE slug = 'supurgeci'");
        $sid = (int) $db->value('SELECT id FROM import_sources WHERE vendor_id = ?', [$vid]);
        $body = $this->feed();
        $app->container->instance('importer.downloader', fn($u, $dest) => file_put_contents($dest, $body));
        $res = $app->container->get('importer')->runNow($sid);

        $rows = $db->all('SELECT p.name, p.price, p.compare_price, p.stock, p.active, p.approval_status, c.name AS cat FROM products p JOIN categories c ON c.id = p.category_id WHERE p.vendor_id = ? ORDER BY p.name', [$vid]);
        $names = array_column($rows, 'name');
        $this->assertSame(['Roborock H60 Dikey Süpürge', 'Roborock Q7 Max Robot Süpürge', 'Roborock S8 Pro Robot Süpürge'], $names);
        $by = array_column($rows, null, 'name');
        $this->assertSame('Dikey Süpürge', $by['Roborock H60 Dikey Süpürge']['cat']);
        $this->assertSame('İstasyonlu Robot Süpürge', $by['Roborock S8 Pro Robot Süpürge']['cat']);
        $this->assertSame('Haritalamalı Robot Süpürge', $by['Roborock Q7 Max Robot Süpürge']['cat']);
        // Süpürgeci'deki satış fiyatı aynen; indirimdeyse eski fiyat üstü çizili
        $this->assertSame(14999.0, (float) $by['Roborock Q7 Max Robot Süpürge']['price']);
        $this->assertSame(15999.0, (float) $by['Roborock Q7 Max Robot Süpürge']['compare_price']);
        $this->assertSame(32999.0, (float) $by['Roborock S8 Pro Robot Süpürge']['price']);
        $this->assertSame(6, (int) $by['Roborock H60 Dikey Süpürge']['stock']);
        // güvenilir mağaza: onay kuyruğuna düşmeden yayında
        foreach ($rows as $r) {
            $this->assertSame('approved', $r['approval_status']);
            $this->assertSame(1, (int) $r['active']);
        }
        $this->assertSame(0, (int) $db->value("SELECT COUNT(*) FROM products WHERE name LIKE '%Fırça%' OR name LIKE '%Filtre%' OR name LIKE '%Sıvısı%'"));
        $this->assertSame(3, (int) $res['created']);
        $this->assertSame(3, (int) $res['skipped']);
        // fotoğraflar kuyrukta
        $this->assertSame(3, (int) $db->value("SELECT COUNT(*) FROM jobs WHERE type = 'importer.images'"));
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
