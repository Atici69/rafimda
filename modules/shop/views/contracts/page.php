<?php /** @var string $title @var string $html @var string $hash */ ?><!DOCTYPE html>
<html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= e($title) ?> | <?= e(setting('site.name', 'Rafımda')) ?></title>
<style>body{font:15px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#14213d;max-width:860px;margin:0 auto;padding:24px}h1{font-size:22px}h2{font-size:16px;margin-top:22px}
table{width:100%;border-collapse:collapse}th,td{border-bottom:1px solid #e4e9f0;padding:6px 4px;font-size:14px}.small{color:#5d6e86;font-size:13px}.bar{display:flex;gap:12px;margin-bottom:16px}
@media print{.bar{display:none}}</style></head>
<body><div class="bar"><button onclick="window.print()">Yazdır / PDF kaydet</button></div>
<?= $html ?>
<?php if ($hash !== ''): ?><p class="small">Belge özeti (SHA-256): <?= e($hash) ?></p><?php endif; ?>
</body></html>
