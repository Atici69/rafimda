<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\App;

/**
 * Ürün açıklaması şablonu: bütün ürünler aynı düzende (öne çıkanlar, ürün hakkında, teknik özellikler, kutu içeriği, garanti ve teslimat,
 * ürün bilgileri). Yalnız ürünün gerçekten sahip olduğu bilgi gösterilir, boş bölüm gizlenir, saklı açıklama değiştirilmez.
 */
final class DescriptionTemplateTest extends TestCase
{
    private const TABLE = '<h3>Teknik Özellikler</h3><table><tr><td>Ürün Tipi</td><td>Şarjlı Dikey Süpürge</td></tr><tr><td>Maksimum batarya süresi</td><td>60 Dakika</td></tr>'
        . '<tr><td>Toz haznesi</td><td>0.5 l</td></tr><tr><td>Kutu İçeriği</td><td>3 Başlık, Şarj Cihazı ve Duvar Askı Aparatı</td></tr>'
        . '<tr><td>Üretici Garantisi</td><td>2 Yıl Resmi Distribütör Garantili</td></tr><tr><td>Manufacturer Part Number (MPN)</td><td>226587-01</td></tr></table>';

    private function app(): App
    {
        return $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'importer']);
    }

    private function url(App $app, int $id): string
    {
        return (string) parse_url(\Sp\Modules\Catalog\Catalog::productUrl($app->container->get('catalog')->find($id)), PHP_URL_PATH);
    }

    public function testImportedTableDescriptionIsLaidOutInTemplate(): void
    {
        $app = $this->app();
        $db = $app->db();
        $c = $app->container->get('catalog');
        $id = $c->save(['name' => 'DYSON V8 Cyclone Şarjlı Dikey Süpürge', 'price' => 16924.9, 'stock' => 3, 'track_stock' => 1, 'active' => 1, 'barcode' => '5025155028711',
            'description' => self::TABLE]);
        $db->insert('import_links', ['source_id' => 1, 'external_id' => 'X1', 'product_id' => $id, 'hash' => '', 'last_run_id' => 0, 'updated_at' => $db->now()]);
        $stored = (string) $db->value('SELECT description FROM products WHERE id = ?', [$id]);
        $b = $this->request('GET', $this->url($app, $id))->body;
        $this->assertContains('pd-tpl', $b);
        $this->assertContains('Öne çıkanlar', $b);
        $this->assertContains('60 Dakika', $b);
        $this->assertContains('Kutu içeriği', $b);
        $this->assertContains('3 Başlık, Şarj Cihazı ve Duvar Askı Aparatı', $b);
        $this->assertContains('2 Yıl Resmi Distribütör Garantili', $b, 'garanti üreticinin yazdığıyla');
        $this->assertNotContains('24 ay garanti', $b, 'aktarılan üründe varsayılan 24 ay yazılmaz');
        $this->assertContains('5025155028711', $b);
        $this->assertContains('226587-01', $b);
        $this->assertNotContains('pd-tpl-about', $b, 'yazı yoksa bölüm gizli');
        $this->assertSame($stored, (string) $db->value('SELECT description FROM products WHERE id = ?', [$id]), 'saklı açıklama değişmez');
    }

    public function testSellerProseKeptAndEmptySectionsHidden(): void
    {
        $app = $this->app();
        $c = $app->container->get('catalog');
        $id = $c->save(['name' => 'Seramik Kupa', 'price' => 150, 'stock' => 3, 'track_stock' => 1, 'active' => 1, 'warranty_months' => 0,
            'description' => '<p>El yapımı seramik kupa, <strong>bulaşık makinesinde</strong> yıkanabilir.</p><ul><li>350 ml</li><li>Kulplu</li></ul>']);
        $b = $this->request('GET', $this->url($app, $id))->body;
        $this->assertContains('pd-tpl-about', $b);
        $this->assertContains('<strong>bulaşık makinesinde</strong>', $b);
        $this->assertContains('350 ml', $b);
        $this->assertNotContains('Kutu içeriği', $b);
        $this->assertNotContains('Teknik özellikler</h3>', $b, 'özellik yoksa tablo yok');
        $this->assertNotContains('ay garanti', $b);
    }

    public function testSpecsAndOwnWarrantyFromSellerForm(): void
    {
        $app = $this->app();
        $c = $app->container->get('catalog');
        $id = $c->save(['name' => 'Kulaklık', 'price' => 900, 'stock' => 3, 'track_stock' => 1, 'active' => 1, 'warranty_months' => 24,
            'specs' => [['k' => 'Bağlantı', 'v' => 'Bluetooth 5.3'], ['k' => 'Pil ömrü', 'v' => '30 saat']]]);
        $b = $this->request('GET', $this->url($app, $id))->body;
        $this->assertContains('Bluetooth 5.3', $b);
        $this->assertContains('24 ay', $b, 'satıcının formda seçtiği garanti gösterilir');
    }

    public function testAdminEditsTemplateAndCanTurnItOff(): void
    {
        $app = $this->app();
        $c = $app->container->get('catalog');
        $id = $c->save(['name' => 'Termos', 'price' => 300, 'stock' => 3, 'track_stock' => 1, 'active' => 1, 'description' => self::TABLE]);
        $this->loginAsAdmin();
        $page = $this->request('GET', '/yonetim/urun-aciklama-sablonu');
        $this->assertSame(200, $page->status);
        $this->assertContains('Ürün açıklaması şablonu', $page->body);
        $res = $this->request('POST', '/yonetim/urun-aciklama-sablonu', ['enabled' => '1', 'note' => 'Bütün ürünler faturalı gönderilir.',
            'sections' => ['box' => ['on' => '1', 'title' => 'Paketten çıkanlar', 'sort' => '1'], 'highlights' => ['on' => '0', 'title' => 'Öne çıkanlar', 'sort' => '2'],
                'about' => ['on' => '1', 'title' => 'Ürün hakkında', 'sort' => '3'], 'specs' => ['on' => '1', 'title' => 'Teknik özellikler', 'sort' => '4'],
                'warranty' => ['on' => '1', 'title' => 'Garanti ve teslimat', 'sort' => '5'], 'info' => ['on' => '1', 'title' => 'Ürün bilgileri', 'sort' => '6']]]);
        $this->assertSame(302, $res->status);
        $b = $this->request('GET', $this->url($app, $id))->body;
        $this->assertContains('Paketten çıkanlar', $b);
        $this->assertNotContains('Öne çıkanlar', $b, 'kapatılan bölüm görünmez');
        $this->assertContains('Bütün ürünler faturalı gönderilir.', $b);
        $this->request('POST', '/yonetim/urun-aciklama-sablonu', ['enabled' => '0']);
        $off = $this->request('GET', $this->url($app, $id))->body;
        $this->assertNotContains('pd-tpl', $off, 'şablon kapalıyken açıklama olduğu gibi');
        $this->assertContains('Üretici Garantisi', $off);
    }
}
