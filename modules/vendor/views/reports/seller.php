<?php /** @var array $data */ $d = $data; $t = $d['totals']; $p = $d['performance']; $pct = fn($v) => $v === null ? '-' : '%' . str_replace('.', ',', (string) $v);
$max = max(1.0, ...array_map(fn($x) => (float) $x['gmv'], $d['days'] ?: [['gmv' => 1]])); ?>
<?= $this->insert('vendor::reports/_range', ['from' => $d['from'], 'to' => $d['to'], 'hidden' => []]) ?>
<div class="stat-grid">
    <div class="stat"><span class="stat-label">Satış</span><strong><?= e(money($t['gmv'])) ?></strong><span class="muted small"><?= (int) $t['packages'] ?> paket</span></div>
    <div class="stat"><span class="stat-label">Komisyon</span><strong><?= e(money($t['commission'])) ?></strong></div>
    <div class="stat"><span class="stat-label">Kargo kesintisi</span><strong><?= e(money($t['cargo'])) ?></strong></div>
    <div class="stat"><span class="stat-label">Hakediş</span><strong><?= e(money($t['net'])) ?></strong></div>
    <div class="stat"><span class="stat-label">İade</span><strong><?= e(money($t['returned'])) ?></strong></div>
</div>
<?php if ($p): ?><section class="card"><h2>Performansınız</h2><div class="stat-grid">
    <div class="stat"><span class="stat-label">Zamanında kargo</span><strong><?= e($pct($p['on_time_rate'])) ?></strong><span class="muted small"><?= (int) $p['late'] ?> geç paket</span></div>
    <div class="stat"><span class="stat-label">İptaliniz</span><strong><?= e($pct($p['cancel_rate'])) ?></strong><span class="muted small"><?= (int) $p['seller_cancel'] ?> paket</span></div>
    <div class="stat"><span class="stat-label">İade oranı</span><strong><?= e($pct($p['return_rate'])) ?></strong></div>
    <div class="stat"><span class="stat-label">Ortalama kargolama</span><strong><?= $p['avg_ship_hours'] === null ? '-' : e(str_replace('.', ',', (string) $p['avg_ship_hours'])) . ' saat' ?></strong></div>
</div></section><?php endif; ?>
<section class="card"><h2>Günlük satış</h2><div class="table-wrap"><table class="table">
    <thead><tr><th>Gün</th><th class="right">Paket</th><th>Satış</th><th class="right">Hakediş</th></tr></thead><tbody>
    <?php foreach (array_reverse($d['days']) as $x): ?><tr><td class="small"><?= e(date('d.m.Y', strtotime($x['day']))) ?></td><td class="right"><?= (int) $x['packages'] ?></td>
        <td><span style="display:inline-block;height:8px;background:#f27a1a;border-radius:4px;width:<?= (int) round(120 * $x['gmv'] / $max) ?>px;vertical-align:middle"></span> <?= e(money($x['gmv'])) ?></td><td class="right"><?= e(money($x['net'])) ?></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<section class="card"><h2>En çok satan ürünler</h2><div class="table-wrap"><table class="table">
    <thead><tr><th>Ürün</th><th class="right">Adet</th><th class="right">Satış</th><th class="right">Stok</th></tr></thead><tbody>
    <?php foreach ($d['products'] as $x): ?><tr><td><?= $x['product_id'] ? '<a href="' . e(url('/satici-paneli/urunler/' . $x['product_id'])) . '">' . e($x['name']) . '</a>' : e($x['name']) ?></td><td class="right"><?= (int) $x['qty'] ?></td>
        <td class="right"><?= e(money((float) $x['gmv'])) ?></td><td class="right"><?= $x['stock'] === null ? '-' : ((int) $x['stock'] <= 0 ? '<span class="badge badge-err">Tükendi</span>' : (int) $x['stock']) ?></td></tr><?php endforeach; ?>
    <?php if (!$d['products']): ?><tr><td colspan="4" class="muted">Bu aralıkta satış yok.</td></tr><?php endif; ?>
</tbody></table></div></section>
<div class="grid-2">
<section class="card"><h2>Kategoriler</h2><table class="table"><tbody>
    <?php foreach ($d['categories'] as $x): ?><tr><td><?= e($x['name']) ?></td><td class="right"><?= (int) $x['qty'] ?> adet</td><td class="right"><?= e(money($x['gmv'])) ?></td></tr><?php endforeach; ?>
</tbody></table></section>
<section class="card"><h2>Markalar</h2><table class="table"><tbody>
    <?php foreach ($d['brands'] as $x): ?><tr><td><?= e($x['name']) ?></td><td class="right"><?= (int) $x['qty'] ?> adet</td><td class="right"><?= e(money((float) $x['gmv'])) ?></td></tr><?php endforeach; ?>
</tbody></table></section>
</div>
