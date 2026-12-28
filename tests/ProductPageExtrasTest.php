<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

use Sp\Modules\Catalog\Catalog;
use Sp\Modules\Shop\Installments;
use Sp\Tests\Support\MarketHelpers;

/** Ürün sayfası ve kart: birim fiyat, satıcının ücretsiz kargo sınırı, iptal ve iade koşulları, taksit tablosu, fotoğraflı yorum işareti. */
final class ProductPageExtrasTest extends TestCase
{
    use MarketHelpers;

    public function testUnitPriceHelper(): void
    {
        $this->assertSame(money(25.0) . ' / adet', Catalog::unitPrice(['price' => 300, 'unit_amount' => 12, 'unit_type' => 'adet']));
        $this->assertSame(money(80.0) . ' / kg', Catalog::unitPrice(['price' => 40, 'unit_amount' => 500, 'unit_type' => 'g']));
        $this->assertSame(money(30.0) . ' / L', Catalog::unitPrice(['price' => 45, 'unit_amount' => 1.5, 'unit_type' => 'l']));
        $this->assertSame(null, Catalog::unitPrice(['price' => 45, 'unit_amount' => 1, 'unit_type' => 'adet']), 'tek adette gösterilmez');
        $this->assertSame(null, Catalog::unitPrice(['price' => 45, 'unit_amount' => 0, 'unit_type' => '']));
    }

    public function testInstallmentParsing(): void
    {
        $rows = Installments::parse("Bonus: 2=0, 3=1,9, 6=4.5, 5=3\nyanlış satır\nWorld: 3=0");
        $this->assertSame(['Bonus', 'World'], array_column($rows, 'name'));
        $this->assertSame([2 => 0.0, 3 => 1.9, 6 => 4.5], $rows[0]['rates'], '5 taksit desteklenmez');
        $t = Installments::table($rows, 1000);
        $this->assertSame([2, 3, 6], $t['counts']);
        $this->assertSame(['monthly' => 174.17, 'total' => 1045.0], $t['rows'][0]['cells'][6]);
        $this->assertSame(null, $t['rows'][1]['cells'][2]);
    }

    public function testProductPageShowsSellerFreeLimitUnitPriceAndTabs(): void
    {
        $app = $this->market(['marketing']);
        $db = $app->db();
        $app->settings()->set('store.free_shipping_limit', '500');
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $db->update('vendors', ['free_shipping_limit' => 200], ['id' => $a]);
        $leaf = (int) $db->insert('categories', ['parent_id' => 0, 'name' => 'Kozmetik Test', 'slug' => 'kozmetik-test', 'description' => '', 'sort' => 0, 'active' => 1, 'in_menu' => 1,
            'no_return' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $pid = $this->product($app, $a, 'Krem Seti', 300, $leaf);
        $db->update('products', ['unit_amount' => 3, 'unit_type' => 'adet'], ['id' => $pid]);
        $app->settings()->set('shop.installment_table', 'Bonus: 3=0, 6=4.5');
        $slug = (string) $db->value('SELECT slug FROM products WHERE id = ?', [$pid]);
        $page = $this->request('GET', '/urun/' . $slug)->body;
        $this->assertContains(e(money(100.0) . ' / adet'), $page);
        $this->assertContains('Kargo bedava', $page, 'satıcının 200 TL sınırı geçerli (genel sınır 500)');
        $this->assertContains('cayma hakkı kapsamında iade edilemez', $page);
        $this->assertContains('kargoya verilene kadar', $page);
        $this->assertContains('Taksit seçenekleri', $page);
        $this->assertContains('6 taksit', $page);
        // kartta fotoğraflı yorum işareti
        $db->insert('product_reviews', ['product_id' => $pid, 'customer_id' => 0, 'name' => 'Ayşe Y.', 'rating' => 5, 'title' => '', 'body' => 'Güzel', 'status' => 'approved', 'verified' => 1,
            'reply' => '', 'ip' => '', 'photos' => '["a.jpg"]', 'reports' => 0, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $app->container->get('catalog')->flush();
        $this->assertContains('Fotoğraflı yorum', $this->request('GET', '/kategori/kozmetik-test')->body);
    }

    public function testSellerCanSetUnit(): void
    {
        $app = $this->market();
        $app->settings()->set('vendor.two_factor', '0');
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $pid = $this->product($app, $a, 'Kalem', 60);
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        $p = $app->db()->first('SELECT * FROM products WHERE id = ?', [$pid]);
        $leaf = (int) $app->db()->value('SELECT c.id FROM categories c WHERE NOT EXISTS (SELECT 1 FROM categories k WHERE k.parent_id = c.id) ORDER BY c.id LIMIT 1');
        $this->request('POST', '/satici-paneli/urunler/' . $pid, ['name' => 'Kalem', 'category_id' => (string) $leaf, 'price' => '60', 'stock' => '5', 'vat_rate' => '20', 'brand' => 'Markam',
            'unit_amount' => '12', 'unit_type' => 'adet']);
        $this->assertSame([12.0, 'adet'], [(float) $app->db()->value('SELECT unit_amount FROM products WHERE id = ?', [$pid]), (string) $app->db()->value('SELECT unit_type FROM products WHERE id = ?', [$pid])]);
    }
}
