<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

/** Yeni açılmış, ürünsüz pazaryeri vitrini (canlı kurulum kontrolünde bulunanlar, 29 Aralık 2026). */
final class EmptyStoreTest extends TestCase
{
    use Support\MarketHelpers;

    public function testMenuShowsCategoriesUntilFirstProductsArrive(): void
    {
        $app = $this->market();
        $menu = $app->container->get('storefront')->menu();
        $this->assertTrue(count($menu) > 0, 'ürün yokken menüde kategoriler görünür');
        $home = $this->request('GET', '/')->body;
        $this->assertContains('data-mega-root="0"', $home);

        // ilk ürün gelince yalnızca dolu kategoriler kalır
        $leaf = (int) $app->db()->value('SELECT c.id FROM categories c WHERE NOT EXISTS (SELECT 1 FROM categories k WHERE k.parent_id = c.id) ORDER BY c.id LIMIT 1');
        $v = $this->vendor($app, 'Satici A', '1111111111');
        $this->product($app, $v, 'A Ürünü', 100, $leaf);
        $app->cache()->flush();
        $after = $app->container->get('storefront')->menu();
        $this->assertTrue(count($after) <= count($menu));
        $this->assertTrue(count($after) >= 1);
    }

    public function testFooterHasNoEmptyColumnsAndListingInvitesSellers(): void
    {
        $this->market();
        $home = $this->request('GET', '/')->body;
        $this->assertNotContains('<div class="contact"><h4>İletişim</h4>', $home, 'iletişim bilgisi yokken boş sütun yok');
        $this->assertContains('/satici-ol', $home);
        $list = $this->request('GET', '/urunler')->body;
        $this->assertNotContains("WhatsApp'tan yaz, bulup haber verelim", $list);
    }

    public function testPublicContractPagesShowNoCartTotalsOrDate(): void
    {
        $app = $this->market();
        $v = $this->vendor($app, 'Satici A', '1111111111');
        $p = $this->product($app, $v, 'Sepetteki Ürün', 250);
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $p, 'qty' => '1']);
        foreach (['mesafeli-satis-sozlesmesi', 'on-bilgilendirme-formu'] as $slug) {
            $body = $this->request('GET', '/sayfa/' . $slug)->body;
            $this->assertContains('siparişe özel metinde yer alır', $body, $slug);
            $this->assertNotContains('Sepetteki Ürün', $body, 'ziyaretçinin sepeti genel sayfaya girmez');
            $this->assertNotContains('0,00', $body, $slug);
        }
        // ödeme adımındaki siparişe özel metin ürünleri göstermeye devam eder
        $html = $app->container->get('shop.contracts')->fromCart('contract');
        $this->assertContains('Sepetteki Ürün', $html);
    }
}
