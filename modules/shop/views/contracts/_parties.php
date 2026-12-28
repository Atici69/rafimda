<?php /** @var array $platform @var array $sellers @var bool $marketplace @var array|null $buyer */
$line = fn(array $s) => implode(' · ', array_filter([
    $s['legal_name'] ?? $s['name'] ?? '', !empty($s['tax']) ? 'Vergi: ' . $s['tax'] : '', !empty($s['mersis']) ? 'MERSİS: ' . $s['mersis'] : '',
    !empty($s['address']) ? $s['address'] : '', !empty($s['phone']) ? 'Tel: ' . $s['phone'] : '', !empty($s['email']) ? 'E-posta: ' . $s['email'] : '',
    !empty($s['kep']) ? 'KEP: ' . $s['kep'] : ''])); ?>
<h2>Taraflar</h2>
<?php foreach ($sellers as $i => $g): ?>
    <p><strong>Satıcı<?= count($sellers) > 1 ? ' ' . ($i + 1) : '' ?>:</strong> <?= e($line($g['seller'])) ?><?php if (!empty($g['seller']['store'])): ?> <span>(mağaza: <?= e($g['seller']['store']) ?>)</span><?php endif; ?></p>
<?php endforeach; ?>
<?php if ($marketplace): ?>
    <p><strong>Aracı hizmet sağlayıcı:</strong> <?= e($line($platform + ['legal_name' => $platform['name']])) ?> · <?= e($platform['web']) ?>. <?= e($platform['brand']) ?> elektronik ticaret pazaryeridir; ürünlerin satıcısı yukarıda yazılı satıcılardır. Ödeme <?= e($platform['brand']) ?> tarafından satıcılar adına tahsil edilir.</p>
<?php endif; ?>
<p><strong>Alıcı:</strong> <?= $buyer ? e(implode(' · ', array_filter([$buyer['name'], $buyer['email'], $buyer['phone']]))) : 'Sipariş formunda girdiğiniz ad, e-posta ve telefon' ?></p>
<?php if ($buyer && $buyer['address'] !== ''): ?><p><strong>Teslimat adresi:</strong> <?= e($buyer['address']) ?></p><?php endif; ?>
<?php if ($buyer && $buyer['bill'] !== ''): ?><p><strong>Fatura bilgisi:</strong> <?= e($buyer['bill']) ?></p><?php endif; ?>
