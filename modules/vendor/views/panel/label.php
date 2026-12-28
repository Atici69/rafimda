<?php /** @var array $vo @var array $s @var array $o @var array $v @var array $ship @var string $barcode @var string $carrier */ ?><!doctype html>
<html lang="tr"><head><meta charset="utf-8"><title>Kargo etiketi <?= e((string) $vo['number']) ?></title>
<style>
    @page { size: 100mm 100mm; margin: 4mm; }
    body { font: 13px/1.35 Arial, sans-serif; color: #000; margin: 0; }
    .label { width: 92mm; border: 1px solid #000; padding: 3mm; box-sizing: border-box; }
    .row { display: flex; justify-content: space-between; align-items: baseline; border-bottom: 1px solid #000; padding-bottom: 2mm; margin-bottom: 2mm; }
    .carrier { font-size: 18px; font-weight: bold; }
    .k { font-size: 10px; text-transform: uppercase; color: #333; }
    .to { font-size: 15px; font-weight: bold; }
    .bc { text-align: center; margin-top: 2mm; }
    .bc svg { max-width: 100%; height: 22mm; }
    .code { font: bold 16px monospace; letter-spacing: 1px; }
    .noprint { margin: 10px 0; } @media print { .noprint { display: none; } }
</style></head>
<body>
<div class="noprint"><button onclick="window.print()">Yazdır</button></div>
<div class="label">
    <div class="row"><span class="carrier"><?= e($carrier ?: 'Kargo') ?></span><span>Paket <?= e((string) $vo['number']) ?></span></div>
    <div class="k">Alıcı</div>
    <div class="to"><?= e((string) ($ship['full_name'] ?? $o['customer_name'])) ?></div>
    <div><?= e((string) ($ship['address'] ?? '')) ?></div>
    <div><strong><?= e(trim(($ship['district'] ?? '') . ' / ' . ($ship['city'] ?? ''), ' /')) ?></strong> <?= e((string) ($ship['phone'] ?? $o['phone'])) ?></div>
    <div class="k" style="margin-top:2mm">Gönderen</div>
    <div><?= e((string) ($v['legal_name'] ?: $v['name'])) ?> · <?= e((string) $v['phone']) ?></div>
    <div><?= e((string) $v['address']) ?> <?= e(trim($v['district'] . ' / ' . $v['city'], ' /')) ?></div>
    <div class="bc"><?= $barcode ?><div class="code"><?= e((string) $s['tracking_number']) ?></div></div>
</div>
</body></html>
