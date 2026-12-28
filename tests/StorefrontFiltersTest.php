<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

use Sp\Modules\Storefront\StoreController;
use Sp\Tests\Support\MarketHelpers;

/** Vitrin filtreleri: puan, kargo bedava, satıcı, hızlı kargo, hazır fiyat aralıkları, seçili filtre etiketleri; kartta puan ve rozet. */
final class StorefrontFiltersTest extends TestCase
{
    use MarketHelpers;

    public function testListingFiltersChipsAndCards(): void
    {
        $app = $this->market(['growth']);
        $app->settings()->set('store.free_shipping_limit', '500');
        $db = $app->db();
        $a = $this->vendor($app, 'Hızlı Mağaza', '2222222222');
        $b = $this->vendor($app, 'Yavaş Mağaza', '3333333333');
        $db->update('vendors', ['ship_days' => 1], ['id' => $a]);
        $db->update('vendors', ['ship_days' => 3], ['id' => $b]);
        $p1 = $this->product($app, $a, 'Puanlı Kettle', 800);
        $p2 = $this->product($app, $b, 'Ucuz Kettle', 200);
        $p3 = $this->product($app, $b, 'Orta Kettle', 450);
        $db->update('products', ['rating' => 4.6, 'review_count' => 12], ['id' => $p1]);
        $db->update('products', ['rating' => 3.4, 'review_count' => 5], ['id' => $p2]);
        $db->update('products', ['ship_days' => 1], ['id' => $p3]);   // ürünün kendi kargo süresi satıcınınkini geçersiz kılar
        $app->container->get('catalog')->flush();

        $names = function (string $qs) use ($app) {
            $body = $this->request('GET', '/urunler' . $qs)->body;
            return array_values(array_filter(['Puanlı Kettle', 'Ucuz Kettle', 'Orta Kettle'], fn($n) => str_contains($body, '>' . $n . '<')));
        };
        $this->assertSame(['Puanlı Kettle', 'Ucuz Kettle', 'Orta Kettle'], $names(''));
        $this->assertSame(['Puanlı Kettle'], $names('?puan=4'), '4 yıldız ve üstü');
        $this->assertSame(['Puanlı Kettle', 'Ucuz Kettle'], $names('?puan=3'));
        $this->assertSame(['Puanlı Kettle'], $names('?kargo=bedava'), '500 TL üstü kargo bedava');
        $this->assertSame(['Ucuz Kettle', 'Orta Kettle'], $names('?satici[]=' . $b));
        $this->assertSame(['Puanlı Kettle', 'Orta Kettle'], $names('?hizli=1'));
        $this->assertSame(['Puanlı Kettle', 'Ucuz Kettle', 'Orta Kettle'], $names('?puan=9'), 'geçersiz puan yok sayılır');

        $page = $this->request('GET', '/urunler?satici[]=' . $b . '&hizli=1&puan=3')->body;
        $this->assertContains('Satıcı: Yavaş Mağaza', $page);
        $this->assertContains('Hızlı kargo', $page);
        $this->assertContains('3 yıldız ve üstü', $page);
        $this->assertContains('class="filter-chips"', $page);
        $this->assertContains('href="?hizli=1&amp;puan=3"', $page, 'satıcı etiketi kaldırma bağlantısı diğer filtreleri korur');
        $all = $this->request('GET', '/urunler')->body;
        $this->assertContains('name="satici[]"', $all, 'birden çok satıcı varsa satıcı filtresi');
        $this->assertContains('4,6 (12)', $all, 'kartta puan ve yorum sayısı');
        $this->assertContains('b-fast', $all);
        $this->assertNotContains('class="filter-chips"', $all);
    }

    public function testPricePresetsAndProductSummary(): void
    {
        $this->assertSame([], StoreController::pricePresets([100, 200]), 'az üründe hazır aralık yok');
        $presets = StoreController::pricePresets([90, 120, 150, 180, 240, 310, 480, 520, 990, 1490]);
        $this->assertSame(['min' => 0, 'max' => 150], $presets[0], 'ilk çeyrek');
        $this->assertSame(0, end($presets)['max'], 'son aralık "ve üzeri"');
        for ($i = 1; $i < count($presets); $i++) {
            $this->assertSame($presets[$i - 1]['max'], $presets[$i]['min'], 'aralıklar boşluksuz');
        }

        $app = $this->market(['growth']);
        $db = $app->db();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $pid = $this->product($app, $a, 'Özetli Ürün', 300);
        $db->update('products', ['rating' => 4.25, 'review_count' => 8], ['id' => $pid]);
        $db->insert('product_questions', ['product_id' => $pid, 'customer_id' => 0, 'vendor_id' => $a, 'name' => 'A', 'email' => 'a@test.local', 'question' => 'Garanti var mı?',
            'answer' => 'Evet.', 'public' => 1, 'status' => 'answered', 'ip' => '', 'answered_at' => $db->now(), 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $app->container->get('catalog')->flush();
        $page = $this->request('GET', '/urun/' . $db->value('SELECT slug FROM products WHERE id = ?', [$pid]))->body;
        $this->assertContains('class="pd-summary"', $page);
        $this->assertContains('8 değerlendirme', $page);
        $this->assertContains('1 soru-cevap', $page);
        $this->assertContains('<b>4,3</b>', $page);
    }
}
