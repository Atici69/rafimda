<?php
declare(strict_types=1);

namespace Sp\Core\Install;

use Sp\Core\App;
use Sp\Core\Http\Response;

/**
 * Yeni sürümün dosyaları yüklenince veritabanı güncellemelerini ilk istekte kendiliğinden uygular.
 *
 * Paketteki VERSION.json'un git_commit değeri "system.release" ayarıyla karşılaştırılır; farklıysa önce
 * veritabanı yedeği alınır (storage/backups), sonra Installer::upgrade() çalışır. Aynı anda gelen istekler
 * birkaç saniyelik "güncelleniyor" sayfası görür. Geliştirme kopyasında (VERSION.json yok) hiçbir şey yapmaz.
 */
final class AutoUpgrade
{
    private const LOCK_TTL = 600;

    public static function release(string $root): string
    {
        $file = $root . '/VERSION.json';
        if (!is_file($file)) {
            return '';
        }
        $v = json_decode((string) file_get_contents($file), true);
        return is_array($v) ? (string) ($v['git_commit'] ?? '') : '';
    }

    /** Güncelleme gerekiyorsa uygular. Başka istek uygularken bekleme sayfası döndürür, yoksa null. */
    public static function run(App $app, string $root): ?Response
    {
        $release = self::release($root);
        if ($release === '' || !$app->installed()) {
            return null;
        }
        if ($app->settings()->get('system.release') === $release) {
            // güncelleme yapılmış ama sunucu önbelleği hâlâ eski dosyaları çalıştırıyorsa yenile (sonraki istek yeni kodla gelir)
            if (\Sp\Core\Support\Opcache::stale($root, $release)) {
                \Sp\Core\Support\Opcache::refresh($root);
            }
            return null;
        }
        $lock = $root . '/storage/tmp/upgrade.lock';
        if (!is_dir(dirname($lock))) {
            @mkdir(dirname($lock), 0775, true);
        }
        if (is_file($lock) && time() - (int) @filemtime($lock) > self::LOCK_TTL) {
            @unlink($lock);   // yarım kalmış eski kilit
        }
        $fh = @fopen($lock, 'x');
        if (!$fh) {
            return self::waitPage();
        }
        try {
            try {
                (new \Sp\Core\Support\Backup($app))->create();
            } catch (\Throwable $e) {
                $app->logger()->warning('Güncelleme öncesi yedek alınamadı: ' . $e->getMessage(), [], 'upgrade');
            }
            \Sp\Core\Support\Env::timeLimit(300);
            $r = Installer::upgrade($app);
            $app->settings()->set('system.release', $release);
            $app->logger()->info('Sürüm güncellendi', ['release' => $release, 'core' => $r['core'], 'modules' => $r['modules']], 'upgrade');
            \Sp\Core\Support\Opcache::refresh($root);   // değişen PHP dosyaları bir sonraki istekte yeni hâliyle çalışsın
            return null;
        } finally {
            fclose($fh);
            @unlink($lock);
        }
    }

    private static function waitPage(): Response
    {
        $html = '<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta http-equiv="refresh" content="5"><meta name="robots" content="noindex"><title>Güncelleniyor</title>'
            . '<style>body{font-family:system-ui,sans-serif;display:grid;place-items:center;min-height:100vh;margin:0;background:#f4f7fb;color:#0b1f3a}'
            . 'p{max-width:420px;text-align:center;line-height:1.5}</style></head><body><p><strong>Site güncelleniyor.</strong><br>Birkaç saniye içinde kendiliğinden yenilenecek.</p></body></html>';
        return new Response($html, 503, ['Retry-After' => '5', 'Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store']);
    }
}
