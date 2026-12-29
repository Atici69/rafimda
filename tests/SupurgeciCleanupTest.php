<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

/** Süpürgeci'den kalan tek mağaza (süpürge) kuralları pazaryerinde yok; vitrin yalnızca onaylı ürünleri sayar. */
final class SupurgeciCleanupTest extends TestCase
{
    use Support\MarketHelpers;

    public function testVacuumOnlyToolsAreGone(): void
    {
        foreach (['CategoryLayout', 'BrandHub', 'PriceAudit', 'MarketPrice', 'CategoryAudit', 'CheckController'] as $cls) {
            $this->assertFalse(class_exists('Sp\\Modules\\Catalog\\' . $cls), $cls . ' kaldırılmalı');
        }
        $this->market();
        $this->loginAsAdmin();
        $this->assertSame(404, $this->request('GET', '/yonetim/urun-kontrol')->status);
        $this->assertNotContains('Ürün kontrolü', $this->request('GET', '/yonetim')->body);
    }

    public function testNoVacuumWordingLeftInCodeOrThemes(): void
    {
        $root = dirname(__DIR__);
        $hits = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/modules', \FilesystemIterator::SKIP_DOTS));
        $files = iterator_to_array($it, false);
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/themes', \FilesystemIterator::SKIP_DOTS));
        $files = array_merge($files, iterator_to_array($it, false));
        foreach ($files as $f) {
            $path = (string) $f;
            if (!preg_match('/\.(php|css|js)$/', $path) || str_contains($path, '/migrations/')) {
                continue;
            }
            foreach (file($path) ?: [] as $n => $line) {
                if (preg_match('/süpürge|supurge|robotunu|robot ?süp|robotunuz/iu', $line)) {
                    $hits[] = substr($path, strlen($root) + 1) . ':' . ($n + 1);
                }
            }
        }
        $this->assertSame([], $hits, 'süpürgeye özgü yazı ya da kural kalmamalı');
    }

    public function testPendingSellerProductsDoNotFillCategories(): void
    {
        $app = $this->market();
        $leaf = (int) $app->db()->value('SELECT c.id FROM categories c WHERE NOT EXISTS (SELECT 1 FROM categories k WHERE k.parent_id = c.id) ORDER BY c.id DESC LIMIT 1');
        $v = $this->vendor($app, 'Bekleyen Satici', '2222222222');
        $pid = $this->product($app, $v, 'Onay Bekleyen Ürün', 100, $leaf);
        $app->db()->update('products', ['approval_status' => 'pending', 'approved_at' => null], ['id' => $pid]);
        $catalog = $app->container->get('catalog');
        $catalog->flush();
        $this->assertFalse(isset($catalog->filledCategoryIds()[$leaf]), 'onay bekleyen ürün kategoriyi dolu göstermez');
        $this->assertFalse(isset($catalog->directFilledIds()[$leaf]));
        $app->db()->update('products', ['approval_status' => 'approved', 'approved_at' => $app->db()->now()], ['id' => $pid]);
        $catalog->flush();
        $this->assertTrue(isset($catalog->filledCategoryIds()[$leaf]), 'onaylanınca sayılır');
        // üst menü ürünün en alt kategorisini değil ana kategoriyi gösterir
        foreach ($app->container->get('storefront')->menu() as $m) {
            $this->assertSame(0, (int) $m['parent_id'], (string) $m['name']);
        }
    }
}
