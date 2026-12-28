<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\Install\AutoUpgrade;

/** Yeni sürüm dosyaları yüklenince veritabanı güncellemesi ilk istekte kendiliğinden uygulanır. */
final class AutoUpgradeTest extends TestCase
{
    private function root(string $commit): string
    {
        $root = sys_get_temp_dir() . '/sp-au-' . bin2hex(random_bytes(4));
        mkdir($root . '/storage/tmp', 0775, true);
        file_put_contents($root . '/VERSION.json', json_encode(['git_commit' => $commit]));
        return $root;
    }

    public function testNewReleaseRunsUpgradeOnceWithBackup(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'shipping', 'vendor']);
        $app->settings()->set('system.release', 'eski');
        $app->db()->update('modules', ['version' => '1.0.0'], ['slug' => 'vendor']);   // eski sürümde kalmış modül
        $app->db()->delete('pages', ['slug' => 'satici-sozlesmesi']);
        $root = $this->root('yeni');

        $this->assertSame(null, AutoUpgrade::run($app, $root));
        $this->assertSame('yeni', $app->settings()->get('system.release'));
        $this->assertSame($app->modules()->discover()['vendor']->version, (string) $app->db()->value("SELECT version FROM modules WHERE slug = 'vendor'"));
        $this->assertTrue((bool) $app->db()->value("SELECT id FROM pages WHERE slug = 'satici-sozlesmesi'"), 'güncellemede eksik sayfa oluşur');
        $this->assertTrue(count(glob($app->config->get('paths.backups') . '/db-*.sql.gz') ?: []) === 1, 'güncellemeden önce yedek alınır');
        $this->assertFalse(is_file($root . '/storage/tmp/upgrade.lock'), 'kilit kaldırılır');

        // aynı sürüm: bir şey yapılmaz, yeni yedek alınmaz
        $this->assertSame(null, AutoUpgrade::run($app, $root));
        $this->assertTrue(count(glob($app->config->get('paths.backups') . '/db-*.sql.gz') ?: []) === 1);
    }

    public function testConcurrentRequestSeesWaitPageAndStaleLockIsCleared(): void
    {
        $app = $this->installedApp(['system']);
        $app->settings()->set('system.release', 'eski');
        $root = $this->root('yeni');
        touch($root . '/storage/tmp/upgrade.lock');
        $wait = AutoUpgrade::run($app, $root);
        $this->assertSame(503, $wait?->status);
        $this->assertContains('güncelleniyor', $wait->body);
        $this->assertSame('eski', $app->settings()->get('system.release'));

        touch($root . '/storage/tmp/upgrade.lock', time() - 3600);   // yarım kalmış eski kilit
        $this->assertSame(null, AutoUpgrade::run($app, $root));
        $this->assertSame('yeni', $app->settings()->get('system.release'));
    }

    public function testDevelopmentCopyWithoutVersionFileDoesNothing(): void
    {
        $app = $this->installedApp(['system']);
        $app->settings()->set('system.release', 'x');
        $root = sys_get_temp_dir() . '/sp-au-' . bin2hex(random_bytes(4));
        mkdir($root);
        $this->assertSame(null, AutoUpgrade::run($app, $root));
        $this->assertSame('x', $app->settings()->get('system.release'));
    }
}
