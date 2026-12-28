<?php
/** @var \Sp\Modules\Storefront\Storefront $store */
require_once dirname(__DIR__) . '/icons.php';
$free = $store->freeShippingLimit();
$items = [
    ['truck', $free > 0 ? number_format($free, 0, ',', '.') . ' TL üzeri ücretsiz kargo' : 'Hızlı kargo', setting('store.dispatch_text', 'Siparişin hızla yola çıkar')],
    ['swap', 'Kolay iade', (int) setting_float('store.exchange_days', 14) . ' gün içinde ücretsiz iade'],
    ['shield', 'Onaylı satıcılar', 'Her satıcı belgeleriyle incelenir'],
    ['lock', 'Güvenli ödeme', '3D Secure ile korunan kart ödemesi'],
    ['wa', 'Destek', 'Sorun olursa satıcıyla birlikte çözeriz'],
];
?>
<div class="container section">
    <div class="trust">
        <?php foreach ($items as [$icon, $t, $s]): ?>
            <div><span class="ti"><?= ic($icon) ?></span><span><strong><?= e($t) ?></strong><span><?= e($s) ?></span></span></div>
        <?php endforeach; ?>
    </div>
</div>
