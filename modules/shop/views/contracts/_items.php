<?php /** @var array $sellers @var array $totals @var string $payment */ ?>
<h2>Ürünler, fiyatlar ve ödeme</h2>
<?php if (!array_filter($sellers, fn($g) => !empty($g['items']))): ?>
<p>Ürünler, adetler, KDV dahil birim fiyatlar, kargo bedeli, toplam tutar ve ödeme yöntemi siparişe özel metinde yer alır.</p>
<?php return; endif; ?>
<?php foreach ($sellers as $i => $g): ?>
<table class="table" style="width:100%;border-collapse:collapse;margin-bottom:10px">
    <?php if (count($sellers) > 1): ?><caption style="text-align:left;font-weight:600">Satıcı <?= $i + 1 ?>: <?= e($g['seller']['store'] ?? $g['seller']['legal_name'] ?? '') ?></caption><?php endif; ?>
    <thead><tr><th style="text-align:left">Ürün</th><th>Adet</th><th style="text-align:right">Birim fiyat (KDV dahil)</th><th style="text-align:right">Tutar</th></tr></thead><tbody>
    <?php foreach ($g['items'] as $it): ?><tr><td><?= e($it['name']) ?><?= $it['variant'] !== '' ? ' (' . e($it['variant']) . ')' : '' ?> · KDV %<?= (int) $it['vat'] ?></td><td style="text-align:center"><?= (int) $it['qty'] ?></td>
        <td style="text-align:right"><?= e(money((float) $it['unit'])) ?></td><td style="text-align:right"><?= e(money((float) $it['line'])) ?></td></tr><?php endforeach; ?>
    </tbody></table>
<?php endforeach; ?>
<p>Ürün toplamı: <?= e(money((float) $totals['subtotal'])) ?><?php if ($totals['discount'] > 0): ?> · İndirim: −<?= e(money((float) $totals['discount'])) ?><?php endif; ?> · Kargo: <?= $totals['shipping'] > 0 ? e(money((float) $totals['shipping'])) : 'ücretsiz' ?><?php if ($totals['fee'] > 0): ?> · Ödeme hizmet bedeli: <?= e(money((float) $totals['fee'])) ?><?php endif; ?></p>
<p><strong>Toplam (vergiler dahil): <?= e(money((float) $totals['grand'])) ?></strong> · Ödeme yöntemi: <?= e($payment) ?></p>
