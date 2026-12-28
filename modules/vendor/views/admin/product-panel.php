<?php /** @var array $p @var array|null $v @var float $categoryRate */
$fmt = fn(float $r) => rtrim(rtrim(number_format($r, 2, ',', ''), '0'), ',');
?>
<section class="card">
    <h2>Satıcı ve komisyon</h2>
    <p>Satıcı: <?= $v ? '<a href="' . e(url('/yonetim/saticilar/' . $v['id'])) . '">' . e($v['name']) . '</a>' . ($v['is_platform'] ? ' (Rafımda, komisyon yok)' : '') : '-' ?>
        <?php if (($p['seller_sku'] ?? '') !== ''): ?> · satıcı stok kodu <?= e($p['seller_sku']) ?><?php endif; ?></p>
    <?php if ($v && !$v['is_platform']): ?>
        <label>Bu ürüne özel komisyon (%)<input name="vendor_commission_rate" value="<?= (float) $p['commission_rate'] >= 0 ? e($fmt((float) $p['commission_rate'])) : '' ?>" inputmode="decimal" placeholder="Kategori oranı: %<?= e($fmt($categoryRate)) ?>"></label>
        <p class="help">Boş bırakılırsa kategori oranı (%<?= e($fmt($categoryRate)) ?>) uygulanır.</p>
    <?php endif; ?>
</section>
