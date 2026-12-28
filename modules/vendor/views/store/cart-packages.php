<?php /** @var array $groups */ ?>
<div class="cart-packages small" style="border-top:1px solid #e3e9f1;margin-top:10px;padding-top:10px">
    <strong>Siparişiniz <?= count($groups) ?> satıcıdan ayrı paketlerle gelir</strong>
    <ul style="list-style:none;margin:6px 0 0;padding:0">
        <?php foreach ($groups as $g): ?>
            <li style="display:flex;justify-content:space-between;gap:8px;padding:3px 0">
                <span><?= e($g['vendor']['name'] ?? 'Rafımda') ?></span>
                <span><?= $g['shipping'] > 0 ? e(money($g['shipping'])) . ' kargo' : 'Kargo bedava' ?><?php if ($g['free_left'] > 0): ?> <span class="muted">(<?= e(money($g['free_left'])) ?> daha ekleyin, kargo bedava)</span><?php endif; ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
</div>
