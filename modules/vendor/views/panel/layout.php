<?php
/** @var string $title @var string $content @var array $menu @var array $user @var array $vendor @var array $flash */
use Sp\Modules\Vendor\Vendors;
$current = '/' . trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/');
$icons = [
    'home' => 'M3 10.5 12 3l9 7.5V21a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z',
    'box' => 'M21 8 12 3 3 8v8l9 5 9-5zM3 8l9 5 9-5M12 13v8',
    'swap' => 'M7 4 3 8l4 4M3 8h14M17 12l4 4-4 4M21 16H7',
    'cart' => 'M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.6L21 8H6M10 21h.01M18 21h.01',
    'card' => 'M3 6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM3 10h18M7 15h3',
    'store' => 'M3 9l1.5-5h15L21 9M3 9h18M3 9v11h18V9M9 20v-6h6v6',
    'star' => 'M12 3l2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9z',
    'chat' => 'M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z',
    'chart' => 'M3 3v18h18M7 15l4-4 3 3 5-6',
    'file' => 'M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8zM14 3v5h5M9 13h6M9 17h6',
    'users' => 'M16 20v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 10a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM22 20v-2a4 4 0 0 0-3-3.9M16 2.1a4 4 0 0 1 0 7.8',
];
$icon = fn(string $n) => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . ($icons[$n] ?? $icons['home']) . '"/></svg>';
?><!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e($title) ?> · <?= e(setting('site.name', 'Rafımda')) ?> Satıcı Paneli</title>
<link rel="stylesheet" href="<?= e(asset('modules/system/assets/admin.css')) ?>">
<?= app()->events()->filter('vendor.panel.head', '') ?>
</head>
<body class="adm">
<aside class="adm-side" id="adm-side">
    <?php $logo = brand_logo(true); ?>
    <a class="adm-brand<?= $logo ? ' has-logo' : '' ?>" href="<?= e(url('/satici-paneli')) ?>">
        <?php if ($logo): ?><img src="<?= e($logo) ?>" alt="<?= e(setting('site.name', 'Rafımda')) ?>" class="adm-brand-img"><small>Satıcı paneli</small>
        <?php else: ?><span class="adm-logo">R</span><span><?= e(setting('site.name', 'Rafımda')) ?><small>Satıcı paneli</small></span><?php endif; ?>
    </a>
    <nav class="adm-nav">
        <?php // en uzun eşleşen menü öğesi seçili (ör. /satici-paneli/magaza/tasarim'da yalnız "Mağaza tasarımı")
        $best = '';
        foreach ($menu as $it) { if ($it['url'] !== '/satici-paneli' && str_contains($current, $it['url']) && strlen($it['url']) > strlen($best)) { $best = $it['url']; } }
        foreach ($menu as $it): $active = $it['url'] === '/satici-paneli' ? str_ends_with($current, '/satici-paneli') : $it['url'] === $best; ?>
            <a href="<?= e(url($it['url'])) ?>" class="<?= $active ? 'is-active' : '' ?>"><?= $icon($it['icon']) ?><span><?= e($it['label']) ?></span></a>
        <?php endforeach; ?>
    </nav>
</aside>
<div class="adm-main">
    <header class="adm-top">
        <button class="adm-burger" type="button" data-toggle="#adm-side" aria-label="Menü">☰</button>
        <h1><?= e($title) ?></h1>
        <form class="panel-search" method="get" action="<?= e(url('/satici-paneli/ara')) ?>" role="search" data-panel-search="<?= e(url('/satici-paneli/ara')) ?>">
            <input type="search" name="q" placeholder="Panelde ara (Ctrl+K)" aria-label="Panelde ara" autocomplete="off" value="<?= e((string) ($_GET['q'] ?? '')) ?>">
            <div class="panel-search-drop" hidden></div>
        </form>
        <div class="adm-top-right">
            <?php if (Vendors::visible($vendor)): ?><a class="btn btn-ghost" href="<?= e(url('/magaza/' . $vendor['slug'])) ?>" target="_blank" rel="noopener">Mağazamı aç ↗</a><?php endif; ?>
            <span class="adm-user"><?= e($vendor['name']) ?> · <?= e($user['name']) ?></span>
            <form method="post" action="<?= e(url('/satici-paneli/cikis')) ?>"><?= csrf_field() ?><button class="btn btn-ghost" type="submit">Çıkış</button></form>
        </div>
    </header>
    <main class="adm-content">
        <?php if ($vendor['status'] === 'pending'): ?><div class="alert alert-info">Başvurunuz inceleniyor. Onaylanınca ürün ekleyebilir ve satışa başlayabilirsiniz; sonucu e-postayla bildireceğiz.</div><?php endif; ?>
        <?php if ($vendor['status'] === 'rejected'): ?><div class="alert alert-error">Başvurunuz onaylanmadı: <?= e($vendor['status_reason']) ?></div><?php endif; ?>
        <?php if ($vendor['status'] === 'suspended'): ?><div class="alert alert-error">Mağazanız askıda, ürünleriniz vitrinde görünmüyor: <?= e($vendor['status_reason']) ?>. Devam eden siparişlerinizi tamamlayabilirsiniz.</div><?php endif; ?>
        <?php foreach ($flash as $f): ?><div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div><?php endforeach; ?>
        <?= $content ?>
    </main>
</div>
<script src="<?= e(asset('modules/system/assets/admin.js')) ?>" defer></script>
</body>
</html>
