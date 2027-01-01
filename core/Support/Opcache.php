<?php
declare(strict_types=1);

namespace Sp\Core\Support;

/**
 * Sunucunun PHP önbelleği (OPcache) yeni yüklenen dosyalar yerine eskilerini çalıştırıyor mu, ve önbelleği yenileme.
 *
 * Canlıda (1 Ocak 2027) yeni zip açıldığı, yeni yardımcı dosyalar (admin.js) sunucuda olduğu hâlde değişen PHP dosyalarının eski
 * hâli çalışıyordu: yeni sayfalar 404 veriyordu. Paket core/build.php'ye kendi sürümünü yazar; bu dosyanın çalışan hâli paketteki
 * VERSION.json'dan farklıysa önbellek eskidir. Yenileme: opcache_reset, olmazsa dosya dosya opcache_invalidate.
 */
final class Opcache
{
    /** Çalışan kodun sürümü paketten farklı mı? (Geliştirme kopyasında ikisi de yoksa false.) */
    public static function stale(string $root, string $release): bool
    {
        $file = $root . '/core/build.php';
        if ($release === '' || !is_file($file)) {
            return false;
        }
        $running = (string) (include $file);
        return $running !== '' && $running !== $release;
    }

    /** @return array{reset: bool, invalidated: int} */
    public static function refresh(string $root): array
    {
        $out = ['reset' => false, 'invalidated' => 0];
        if (function_exists('opcache_reset')) {
            $out['reset'] = (bool) @opcache_reset();
        }
        if (function_exists('opcache_invalidate')) {
            foreach (['core', 'modules', 'themes', 'database'] as $dir) {
                if (!is_dir("$root/$dir")) {
                    continue;
                }
                $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/$dir", \FilesystemIterator::SKIP_DOTS));
                foreach ($it as $f) {
                    if ($f->isFile() && str_ends_with($f->getFilename(), '.php') && @opcache_invalidate($f->getPathname(), true)) {
                        $out['invalidated']++;
                    }
                }
            }
            foreach (['index.php', 'cron.php'] as $f) {
                if (is_file("$root/$f") && @opcache_invalidate("$root/$f", true)) {
                    $out['invalidated']++;
                }
            }
        }
        return $out;
    }
}
