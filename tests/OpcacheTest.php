<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\Support\Opcache;

/** Sunucu önbelleği eski PHP dosyalarını çalıştırıyorsa (canlıda 1 Ocak 2027) fark edilir ve yenilenir. */
final class OpcacheTest extends TestCase
{
    public function testStaleDetectionAndRefresh(): void
    {
        $root = sys_get_temp_dir() . '/sp-opcache-' . bin2hex(random_bytes(4));
        mkdir("$root/core/Sub", 0777, true);
        $this->assertFalse(Opcache::stale($root, 'abc123'), 'paket işareti yoksa (geliştirme kopyası) eski sayılmaz');
        file_put_contents("$root/core/build.php", "<?php\nreturn 'abc123';\n");
        $this->assertFalse(Opcache::stale($root, 'abc123'), 'çalışan kod paketle aynı');
        $this->assertTrue(Opcache::stale($root, 'def456'), 'çalışan kod paketten farklı: önbellek eski');
        $this->assertFalse(Opcache::stale($root, ''), 'paket sürümü bilinmiyorsa dokunulmaz');
        file_put_contents("$root/core/Sub/A.php", "<?php\n");
        $r = Opcache::refresh($root);
        $this->assertTrue(is_bool($r['reset']) && is_int($r['invalidated']), 'önbellek kapalıyken de hata vermez');
        @unlink("$root/core/Sub/A.php");
        @unlink("$root/core/build.php");
        @rmdir("$root/core/Sub");
        @rmdir("$root/core");
        @rmdir($root);

        // tek seferlik yenileme çekirdek güncellemesi olarak kayıtlı (eski kodla çalışan güncelleme de yeni dosyayı okur)
        $app = $this->installedApp();
        $this->assertSame(1, (int) $app->db()->value("SELECT COUNT(*) FROM migrations WHERE name = '2027_01_02_000001_refresh_php_cache'"));
    }
}
