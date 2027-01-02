<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Modules\Importer\Importer;

/** Katalog › Ürünleri toplu sil (Yakup, 2 Ocak 2027): kategoriye göre ya da hepsi, fotoğraf ve ayrıntılarıyla; aktarım silinenleri geri getirmez. */
final class ProductPurgeTest extends TestCase
{
    private function feed(array $items): string
    {
        $x = '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"><channel><title>Feed</title>';
        foreach ($items as [$id, $name, $type]) {
            $x .= '<item><g:id>' . $id . '</g:id><title>' . htmlspecialchars($name) . '</title><description>Açıklama ' . $id . '</description>'
                . '<g:price>100.00 TRY</g:price><g:availability>in stock</g:availability><g:brand>Roborock</g:brand>'
                . '<g:product_type>' . htmlspecialchars($type) . '</g:product_type></item>';
        }
        return $x . '</channel></rss>';
    }

    public function testPurgeByCategoryWithPhotosAndImportNeverBringsThemBack(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'importer', 'shop', 'marketing', 'growth']);
        $this->loginAsAdmin();
        $db = $app->db();
        $imp = $app->container->get('importer');
        $feed = $this->feed([['P1', 'Yan Fırça', 'Robot Süpürge > Yedek Parça'], ['P2', 'Filtre', 'Robot Süpürge > Yedek Parça'], ['R1', 'Robot S7', 'Robot Süpürge > Robotlar']]);
        $f = tempnam(sys_get_temp_dir(), 'imp') . '.xml';
        file_put_contents($f, $feed);
        $sid = $imp->saveSource(['name' => 'Besleme', 'type' => 'xml', 'file_path' => $imp->storeLocal($f, 'xml'), 'options' => ['default_percent' => 0] + Importer::DEFAULT_OPTIONS]);
        $imp->analyze($sid);
        $run = $imp->runNow($sid);
        $this->assertSame(3, (int) $run['created'], (string) $run['message']);
        $parts = (int) $db->value("SELECT category_id FROM products WHERE supplier_code = 'P1'");
        $p1 = (int) $db->value("SELECT id FROM products WHERE supplier_code = 'P1'");
        $r1 = (int) $db->value("SELECT id FROM products WHERE supplier_code = 'R1'");

        // fotoğraf, yorum, favori ve sepet kaydı
        $m = $app->container->get('media')->storeFile($this->fakeImage()['tmp_name'], 'foto.png');
        $app->container->get('catalog')->attachImage($p1, (int) $m['id'], 'foto');
        $this->assertTrue(is_file($app->container->get('media')->absPath((string) $m['path'])), 'fotoğraf dosyası var');
        $db->insert('product_reviews', ['product_id' => $p1, 'customer_id' => 0, 'name' => 'Ayşe', 'rating' => 5, 'title' => '', 'body' => 'İyi', 'status' => 'approved', 'created_at' => $db->now()]);
        $db->insert('favorites', ['customer_id' => 1, 'product_id' => $p1, 'created_at' => $db->now()]);

        // sayfa: ürünü olan kategoriler sayılarıyla, seçince silinecek sayısı
        $page = $this->request('GET', '/yonetim/urunleri-toplu-sil')->body;
        $this->assertContains('Sitede şu an <strong>3</strong> ürün var.', $page);
        $this->assertContains('Yedek Parça <span class="muted">(2)</span>', $page);
        $preview = $this->request('GET', '/yonetim/urunleri-toplu-sil?k[]=' . $parts)->body;
        $this->assertContains('2 ürün silinecek', $preview);

        // onay yazılmadan silinmez
        $bad = $this->request('POST', '/yonetim/urunleri-toplu-sil', ['k' => [(string) $parts], 'onay' => 'evet'], ['HTTP_ACCEPT' => 'application/json']);
        $this->assertSame(422, $bad->status);
        $this->assertSame(3, (int) $db->value('SELECT COUNT(*) FROM products'));

        $res = $this->request('POST', '/yonetim/urunleri-toplu-sil', ['k' => [(string) $parts], 'onay' => 'SİL'], ['HTTP_ACCEPT' => 'application/json']);
        $j = json_decode($res->body, true);
        $this->assertSame(200, $res->status, $res->body);
        $this->assertSame(2, $j['deleted']);
        $this->assertSame(0, $j['remaining']);
        $this->assertSame([$r1], array_map('intval', array_column($db->all('SELECT id FROM products'), 'id')), 'öteki kategorideki ürün kalır');
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM product_images'));
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM media WHERE id = ?', [(int) $m['id']]), 'fotoğraf kaydı silindi');
        $this->assertFalse(is_file($app->container->get('media')->absPath((string) $m['path'])), 'fotoğraf dosyası silindi');
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM product_reviews'));
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM favorites'));
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM product_trash'), 'çöp kutusuna kopya bırakılmaz');
        $this->assertSame(2, (int) $db->value('SELECT COUNT(*) FROM import_links WHERE blocked = 1 AND product_id = 0'));

        // aktarım yeniden çalışınca silinenler gelmez; yeni ürün gelir; öteki ürün kapatılmaz
        $f2 = tempnam(sys_get_temp_dir(), 'imp') . '.xml';
        file_put_contents($f2, $this->feed([['P1', 'Yan Fırça', 'Robot Süpürge > Yedek Parça'], ['P2', 'Filtre', 'Robot Süpürge > Yedek Parça'], ['R1', 'Robot S7', 'Robot Süpürge > Robotlar'],
            ['P3', 'Ana Fırça', 'Robot Süpürge > Yedek Parça']]));
        $imp->saveSource(['file_path' => $imp->storeLocal($f2, 'xml')], $sid);
        $run2 = $imp->runNow($sid);
        $this->assertSame('done', $run2['status'], (string) $run2['message']);
        $this->assertSame(1, (int) $run2['created']);
        $this->assertSame(2, (int) $run2['skipped']);
        $this->assertSame(['P3', 'R1'], array_column($db->all('SELECT supplier_code FROM products ORDER BY supplier_code'), 'supplier_code'));
        $this->assertSame(1, (int) $db->value('SELECT active FROM products WHERE id = ?', [$r1]));

        // hepsi
        $all = json_decode($this->request('POST', '/yonetim/urunleri-toplu-sil', ['hepsi' => '1', 'onay' => 'sil'], ['HTTP_ACCEPT' => 'application/json'])->body, true);
        $this->assertSame(2, $all['deleted']);
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM products'));
        $this->assertContains('Ürünleri toplu sil', $this->request('GET', '/yonetim')->body, 'Katalog menüsünde');
    }
}
