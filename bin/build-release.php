<?php
/**
 * Dağıtım paketi: dist/rafimda-natro-ready.zip ve .sha256 dosyası.
 * Yalnızca geliştirici bilgisayarında çalışır (git gerekir); sunucuda gerekmez.
 *
 *   php bin/build-release.php
 *
 * Pakete git'te kayıtlı dosyalar girer (yerel yükleme, log, etiket ya da config.php giremez).
 * Testler, mobil uygulama kaynağı ve geliştirici belgeleri dışarıda kalır; kurulum belgeleri kök klasöre konur.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__);
$dist = $root . '/dist';
$zipPath = $dist . '/rafimda-natro-ready.zip';

$run = function (string $cmd) use ($root): string {
    $out = [];
    $code = 0;
    exec('cd ' . escapeshellarg($root) . ' && ' . $cmd . ' 2>&1', $out, $code);
    if ($code !== 0) {
        fwrite(STDERR, "Komut başarısız: $cmd\n" . implode("\n", $out) . "\n");
        exit(1);
    }
    return implode("\n", $out);
};

if (trim($run('git status --porcelain --untracked-files=no')) !== '') {
    fwrite(STDERR, "Çalışma klasöründe kaydedilmemiş değişiklik var; önce commit edin.\n");
    exit(1);
}
$sha = trim($run('git rev-parse HEAD'));
$files = array_filter(explode("\n", $run('git ls-files')));

$exclude = ['tests/', 'mobile/', 'docs/', 'dist/', 'tools/', '.gitignore', '.github/'];
$rootDocs = ['docs/INSTALL-NATRO-TR.md' => 'INSTALL-NATRO-TR.md', 'docs/UPDATE-ROLLBACK-TR.md' => 'UPDATE-ROLLBACK-TR.md',
    'docs/TEST-SONUCLARI.md' => 'TEST-SONUCLARI.md', 'docs/NOTICE.md' => 'NOTICE.md',
    'docs/CANLIYA-GECIS-TR.md' => 'CANLIYA-GECIS-TR.md', 'docs/TAMAMLANAN-EKSIK.md' => 'TAMAMLANAN-EKSIK.md'];

foreach (array_keys($rootDocs) as $doc) {
    if (!is_file("$root/$doc")) {
        fwrite(STDERR, "Uyarı: $doc yok; pakete girmeyecek.\n");
    }
}

// sürüm bilgisi: çekirdek ve modül sürümleri
$modules = [];
foreach (glob("$root/modules/*/module.json") ?: [] as $mf) {
    $m = json_decode((string) file_get_contents($mf), true);
    $modules[basename(dirname($mf))] = (string) ($m['version'] ?? '');
}
ksort($modules);
$manifest = ['name' => 'Rafımda Platform', 'built_at' => gmdate('c'), 'git_commit' => $sha, 'php_min' => '8.1', 'mysql_min' => '5.7', 'mariadb_min' => '10.3',
    'modules' => $modules];

if (!is_dir($dist)) {
    mkdir($dist, 0775, true);
}
if (is_file($zipPath)) {
    unlink($zipPath);
}
$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Zip oluşturulamadı.\n");
    exit(1);
}
$n = 0;
foreach ($files as $f) {
    foreach ($exclude as $ex) {
        if (str_starts_with($f, $ex)) {
            continue 2;
        }
    }
    if (!is_file("$root/$f")) {
        continue;
    }
    $zip->addFile("$root/$f", $f);
    $zip->setExternalAttributesName($f, ZipArchive::OPSYS_UNIX, (str_starts_with($f, 'bin/') ? 0755 : 0644) << 16);
    $n++;
}
foreach ($rootDocs as $src => $dst) {
    if (is_file("$root/$src")) {
        $zip->addFile("$root/$src", $dst);
        $n++;
    }
}
// çalışan kodun sürümü: sunucu önbelleği eski dosyaları çalıştırıyorsa VERSION.json'dan farklı çıkar (core/Support/Opcache.php)
$zip->addFromString('core/build.php', "<?php\nreturn " . var_export((string) ($manifest['git_commit'] ?? ''), true) . ";\n");
$zip->addFromString('VERSION.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
$zip->close();

$hash = hash_file('sha256', $zipPath);
file_put_contents($zipPath . '.sha256', $hash . '  ' . basename($zipPath) . "\n");
printf("%s\n%d dosya, %.1f MB\nSHA-256: %s\ncommit: %s\n", $zipPath, $n + 1, filesize($zipPath) / 1048576, $hash, $sha);
