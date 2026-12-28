<?php /** @var array $table */ ?>
<div class="table-wrap"><table class="specs installments">
    <thead><tr><th>Kart</th><th>Tek çekim</th><?php foreach ($table['counts'] as $n): ?><th><?= (int) $n ?> taksit</th><?php endforeach; ?></tr></thead>
    <tbody><?php foreach ($table['rows'] as $r): ?><tr><th><?= e($r['name']) ?></th><td><?= e(money($table['price'])) ?></td>
        <?php foreach ($table['counts'] as $n): $c = $r['cells'][$n]; ?><td><?= $c ? e(money($c['monthly'])) . ' × ' . (int) $n . '<br><span class="muted small">' . e(money($c['total'])) . '</span>' : '-' ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
</table></div>
<p class="muted small">Tutarlar bilgi amaçlıdır; kesin taksit tutarı ödeme sayfasında kartınıza göre gösterilir.</p>
