<?php /** @var string $tab @var array $data */ $d = $data; $pct = fn($v) => $v === null ? '-' : '%' . str_replace('.', ',', (string) $v); ?>
<nav class="tabs"><a class="<?= $tab === 'gelir' ? 'active' : '' ?>" href="?rapor=gelir&amp;bas=<?= e($d['from']) ?>&amp;bit=<?= e($d['to']) ?>">Ciro ve komisyon</a>
    <a class="<?= $tab === 'performans' ? 'active' : '' ?>" href="?rapor=performans&amp;bas=<?= e($d['from']) ?>&amp;bit=<?= e($d['to']) ?>">Satıcı performansı</a></nav>
<?= $this->insert('vendor::reports/_range', ['from' => $d['from'], 'to' => $d['to'], 'hidden' => ['rapor' => $tab]]) ?>
<?php if ($tab === 'gelir'): $t = $d['totals']; ?>
<div class="stat-grid">
    <div class="stat"><span class="stat-label">Ciro (ürün, KDV dahil)</span><strong><?= e(money($t['gmv'])) ?></strong></div>
    <div class="stat"><span class="stat-label">Komisyon geliri</span><strong><?= e(money($t['commission'])) ?></strong><span class="muted small">ortalama <?= e($pct($t['take_rate'])) ?></span></div>
    <div class="stat"><span class="stat-label">Sipariş / paket</span><strong><?= (int) $d['orders'] ?> / <?= (int) $t['packages'] ?></strong><span class="muted small">sepet ortalaması <?= e(money($t['aov'])) ?></span></div>
    <div class="stat"><span class="stat-label">Satıcı hakedişi</span><strong><?= e(money($t['net'])) ?></strong><span class="muted small">kargo kesintisi <?= e(money($t['cargo'])) ?></span></div>
    <div class="stat"><span class="stat-label">İptal</span><strong><?= (int) $t['cancelled'] ?> paket</strong><span class="muted small"><?= e(money($t['cancelled_amount'])) ?></span></div>
    <div class="stat"><span class="stat-label">İade</span><strong><?= e(money($t['returned'])) ?></strong></div>
</div>
<p class="muted small">Ödemesi alınmış paketler, paketin oluştuğu güne göre. İptal ve iade edilen paketler ciroya katılmaz; iade tutarı talebin tarihine göredir.</p>
<section class="card"><h2>Satıcılara göre</h2><div class="table-wrap"><table class="table">
    <thead><tr><th>Satıcı</th><th class="right">Paket</th><th class="right">Ciro</th><th class="right">Komisyon</th><th class="right">Kargo</th><th class="right">Hakediş</th></tr></thead><tbody>
    <?php foreach ($d['sellers'] as $s): ?><tr><td><a href="<?= e(url('/yonetim/saticilar/' . $s['id'])) ?>"><?= e($s['name']) ?></a><?= $s['is_platform'] ? ' <span class="badge">Rafımda</span>' : '' ?></td>
        <td class="right"><?= (int) $s['packages'] ?></td><td class="right"><?= e(money((float) $s['gmv'])) ?></td><td class="right"><?= e(money((float) $s['commission'])) ?></td>
        <td class="right"><?= e(money((float) $s['cargo'])) ?></td><td class="right"><?= e(money((float) $s['net'])) ?></td></tr><?php endforeach; ?>
    <?php if (!$d['sellers']): ?><tr><td colspan="6" class="muted">Bu aralıkta satış yok.</td></tr><?php endif; ?>
</tbody></table></div></section>
<section class="card"><h2>Ana kategorilere göre</h2><div class="table-wrap"><table class="table">
    <thead><tr><th>Kategori</th><th class="right">Adet</th><th class="right">Ciro</th><th class="right">Komisyon</th></tr></thead><tbody>
    <?php foreach ($d['categories'] as $c): ?><tr><td><?= e($c['name']) ?></td><td class="right"><?= (int) $c['qty'] ?></td><td class="right"><?= e(money($c['gmv'])) ?></td><td class="right"><?= e(money($c['commission'])) ?></td></tr><?php endforeach; ?>
    <?php if (!$d['categories']): ?><tr><td colspan="4" class="muted">Bu aralıkta satış yok.</td></tr><?php endif; ?>
</tbody></table></div></section>
<?php else: ?>
<p class="muted small">Zamanında kargo: son kargolama saatine kadar kargoya verilen paketlerin oranı. Satıcı iptali yalnızca satıcının iptal ettiği paketleri sayar. "Dikkat" işareti: geç kargo %10'dan, satıcı iptali %5'ten ya da iade %15'ten fazla.</p>
<section class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>Satıcı</th><th class="right">Paket</th><th class="right">Zamanında</th><th class="right">Geç</th><th class="right">Satıcı iptali</th><th class="right">İade</th><th class="right">Ort. kargolama</th><th class="right">Şikâyet</th><th class="right">Puan</th></tr></thead><tbody>
    <?php foreach ($d['rows'] as $r): ?><tr><td><a href="<?= e(url('/yonetim/saticilar/' . $r['id'])) ?>"><?= e($r['name']) ?></a><?= $r['risk'] ? ' <span class="badge badge-err">Dikkat</span>' : '' ?></td>
        <td class="right"><?= (int) $r['packages'] ?></td><td class="right"><?= e($pct($r['on_time_rate'])) ?></td><td class="right"><?= (int) $r['late'] ?></td>
        <td class="right"><?= (int) $r['seller_cancel'] ?> <span class="muted small"><?= e($pct($r['cancel_rate'])) ?></span></td>
        <td class="right"><?= (int) $r['returned_qty'] ?> <span class="muted small"><?= e($pct($r['return_rate'])) ?></span></td>
        <td class="right"><?= $r['avg_ship_hours'] === null ? '-' : e(str_replace('.', ',', (string) $r['avg_ship_hours'])) . ' sa' ?></td>
        <td class="right"><?= (int) $r['complaints'] ?></td><td class="right"><?= $r['score'] === null ? '-' : e(str_replace('.', ',', (string) $r['score'])) ?></td></tr><?php endforeach; ?>
    <?php if (!$d['rows']): ?><tr><td colspan="9" class="muted">Bu aralıkta paket yok.</td></tr><?php endif; ?>
</tbody></table></div></section>
<?php endif; ?>
