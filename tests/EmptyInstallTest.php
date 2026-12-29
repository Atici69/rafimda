<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\Install\Installer;

/** Rafımda boş site olarak teslim edilir: temiz kurulumda örnek mağaza, ürün, sipariş ya da hazır ürün aktarma kaynağı gelmez. */
final class EmptyInstallTest extends TestCase
{
    public function testFreshInstallHasNoSampleDataOrSupplierFeed(): void
    {
        $app = $this->installedApp(Installer::DEFAULT_MODULES);
        $db = $app->db();
        foreach (['products', 'orders', 'customers', 'product_reviews', 'import_sources', 'media'] as $table) {
            if ($db->tableExists($table)) {
                $this->assertSame(0, (int) $db->value("SELECT COUNT(*) FROM $table"), "$table boş olmalı");
            }
        }
        // yalnızca Rafımda'nın kendi (ürünsüz) mağazası
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM vendors WHERE is_platform = 0'));
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM users'), 'yalnızca kurulumda açılan yönetici');
        $settings = strtolower((string) json_encode($db->all('SELECT * FROM settings')));
        $this->assertNotContains('bezos', $settings);
        $this->assertTrue((int) $db->value('SELECT COUNT(*) FROM categories') > 0, 'kategori ağacı kurulur');
    }
}
