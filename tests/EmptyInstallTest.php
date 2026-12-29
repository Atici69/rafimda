<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\Install\Installer;

/** Rafımda boş site olarak teslim edilir: temiz kurulumda örnek mağaza, ürün, sipariş ya da hazır ürün aktarma kaynağı gelmez. */
final class EmptyInstallTest extends TestCase
{
    public function testFreshInstallHasNoSampleDataAndOnlyTheSupurgeciFeed(): void
    {
        $app = $this->installedApp(Installer::DEFAULT_MODULES);
        $db = $app->db();
        foreach (['products', 'orders', 'customers', 'product_reviews', 'media'] as $table) {
            if ($db->tableExists($table)) {
                $this->assertSame(0, (int) $db->value("SELECT COUNT(*) FROM $table"), "$table boş olmalı");
            }
        }
        // Rafımda'nın kendi (ürünsüz) mağazası ve Yakup'un istediği Süpürgeci mağazası (29 Aralık); ürünleri kurulumda değil, zamanlanmış aktarımla gelir
        $this->assertSame(['supurgeci'], array_column($db->all('SELECT slug FROM vendors WHERE is_platform = 0'), 'slug'));
        $this->assertSame(['https://www.supurgeci.com.tr/feed/urunler.xml'], array_column($db->all('SELECT url FROM import_sources'), 'url'));
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM users'), 'yalnızca kurulumda açılan yönetici');
        $settings = strtolower((string) json_encode($db->all('SELECT * FROM settings')));
        $this->assertNotContains('bezos', $settings);
        $this->assertTrue((int) $db->value('SELECT COUNT(*) FROM categories') > 0, 'kategori ağacı kurulur');
    }
}
