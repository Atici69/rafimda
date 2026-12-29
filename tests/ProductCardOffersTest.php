<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

use Sp\Tests\Support\MarketHelpers;

/** Talimat madde 4-5: kartta satıcı, satıcı puanı ve tahmini teslim; detayda diğer satıcıların teklifleri karşılaştırma tablosunda. */
final class ProductCardOffersTest extends TestCase
{
    use MarketHelpers;

    public function testCardShowsSellerScoreAndDelivery(): void
    {
        $app = $this->market();
        $v = $this->vendor($app, 'Kart Satici', '6666666666');
        $app->db()->update('vendors', ['score' => 9.2, 'ship_days' => 1], ['id' => $v]);
        $this->product($app, $v, 'Kartlı Ürün', 120);
        $app->container->get('catalog')->flush();
        $html = $this->request('GET', '/urunler')->body;
        $card = substr($html, (int) strpos($html, 'Kartlı Ürün') - 1500, 4000);
        $this->assertContains('card-seller', $card);
        $this->assertContains('Kart Satici', $card);
        $this->assertContains('9,2', $card, 'satıcı puanı');
        $this->assertContains('card-eta', $card);
        $this->assertContains('Tahmini teslim', $card);
    }

    public function testNewSellerHasNoInventedScore(): void
    {
        $app = $this->market();
        $v = $this->vendor($app, 'Yeni Satici', '7777777777');
        $this->product($app, $v, 'Yeni Ürün', 80);
        $app->container->get('catalog')->flush();
        $html = $this->request('GET', '/urunler')->body;
        $card = substr($html, (int) strpos($html, 'Yeni Ürün') - 1500, 4000);
        $this->assertContains('Yeni Satici', $card);
        $this->assertNotContains('card-score', $card, 'puanı olmayan satıcıya puan yazılmaz');
    }

    public function testOffersComparisonTable(): void
    {
        $app = $this->market();
        $db = $app->db();
        $a = $this->vendor($app, 'Ucuz Satici', '1212121212');
        $b = $this->vendor($app, 'Hizli Satici', '3434343434');
        $c = $this->vendor($app, 'Asil Satici', '5656565656');
        $db->update('vendors', ['score' => 8.1, 'ship_days' => 3], ['id' => $a]);
        $db->update('vendors', ['score' => 9.6, 'ship_days' => 1], ['id' => $b]);
        $main = $this->product($app, $c, 'Ortak Termos', 300);
        $pa = $this->product($app, $a, 'Ortak Termos', 250);
        $pb = $this->product($app, $b, 'Ortak Termos', 280);
        foreach ([$main, $pa, $pb] as $id) {
            $db->update('products', ['barcode' => '8690000000017'], ['id' => $id]);
        }
        $app->container->get('catalog')->flush();
        $slug = (string) $db->value('SELECT slug FROM products WHERE id = ?', [$main]);
        $html = $this->request('GET', '/urun/' . $slug)->body;
        $this->assertContains('offers-table', $html);
        $table = substr($html, (int) strpos($html, 'offers-table'), 5000);
        foreach (['Satıcı', 'Puan', 'Tahmini teslim', 'Fiyat', 'Ucuz Satici', 'Hizli Satici', '8,1', '9,6'] as $t) {
            $this->assertContains($t, $table, $t);
        }
        $this->assertTrue(strpos($table, 'Ucuz Satici') < strpos($table, 'Hizli Satici'), 'fiyata göre sıralı');
        $this->assertContains('name="product_id" value="' . $pa . '"', $table, 'tablodan doğrudan sepete');
    }
}
