<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

/** Talimat madde 10: ürün sayısı arttıkça sorgu sayısı artmaz (N+1 yok), kart görselleri ekran boyuna göre seçilir, vitrin indeksleri var. */
final class PerformanceTest extends TestCase
{
    use Support\MarketHelpers;

    public function testQueryBudgetDoesNotGrowWithProducts(): void
    {
        $app = $this->market(['marketing']);
        $leaf = (int) $app->db()->value('SELECT c.id FROM categories c WHERE NOT EXISTS (SELECT 1 FROM categories k WHERE k.parent_id = c.id) ORDER BY c.id LIMIT 1');
        $vs = [];
        for ($i = 0; $i < 6; $i++) {
            $vs[] = $this->vendor($app, "Hiz Satici $i", (string) (1000000000 + $i));
        }
        $count = function (string $path) use ($app): int {
            $this->request('GET', $path);   // önbellek ısınsın
            $app->db()->queryCount = 0;
            $this->request('GET', $path);
            return $app->db()->queryCount;
        };
        for ($i = 0; $i < 5; $i++) {
            $this->product($app, $vs[$i % 6], "Hız Ürün $i", 10 + $i, $leaf);
        }
        $app->container->get('catalog')->flush();
        $few = ['/' => $count('/'), '/urunler' => $count('/urunler')];
        for ($i = 5; $i < 45; $i++) {
            $this->product($app, $vs[$i % 6], "Hız Ürün $i", 10 + $i, $leaf);
        }
        $app->container->get('catalog')->flush();
        foreach ($few as $path => $n) {
            $many = $count($path);
            $this->assertTrue($many <= $n + 3, "$path: 5 üründe $n sorgu, 45 üründe $many sorgu");
            // ana sayfada 25 bölüm (bol slider ve vitrin) var; bölüm başına birkaç sorgu
            $this->assertTrue($many <= ($path === '/' ? 90 : 45), "$path sorgu bütçesi: $many");
        }
        $slug = (string) $app->db()->value('SELECT slug FROM products ORDER BY id LIMIT 1');
        $this->assertTrue($count('/urun/' . $slug) <= 40, 'ürün sayfası sorgu bütçesi');
    }

    public function testCardImagesAreResponsive(): void
    {
        $card = (string) file_get_contents(dirname(__DIR__) . '/themes/rafimda/partials/product-card.php');
        $this->assertContains("320w", $card);
        $this->assertContains("800w", $card);
        $this->assertContains('sizes="<?= $imgSizes ?>"', $card);
        $this->assertContains('loading="lazy"', $card);
        $this->assertContains('decoding="async"', $card);
    }

    public function testStorefrontIndexes(): void
    {
        $app = $this->market();
        $db = $app->db();
        $names = $db->driver() === 'sqlite'
            ? array_column($db->all("SELECT name FROM sqlite_master WHERE type = 'index' AND tbl_name = 'products'"), 'name')
            : array_column($db->all('SHOW INDEX FROM products'), 'Key_name');
        foreach (['products_active_sold_count_ix', 'products_active_created_at_ix', 'products_approval_status_ix'] as $ix) {
            $this->assertTrue(in_array($ix, $names, true), $ix);
        }
    }
}
