<?php /** @var array $d */ $t = $d['totals']; $n = fn($v) => number_format((float) $v, 0, ',', '.'); $pct = fn($v) => '%' . str_replace('.', ',', (string) $v);
$max = max(1, ...array_map(fn($x) => (int) $x['views'], $d['daily'] ?: [['views' => 1]])); ?>
<form class="inline-form" method="get">
    <label class="small">Başlangıç<input type="date" name="bas" value="<?= e($d['from']) ?>"></label>
    <label class="small">Bitiş<input type="date" name="bit" value="<?= e($d['to']) ?>"></label>
    <button class="btn btn-light">Göster</button>
</form>
<?php if (!$d['available']): ?>
<div class="alert alert-info">Ziyaretçi sayımı bu sitede kapalı. Rafımda ziyaretçi analizini açınca ürünlerinizin görüntülenme ve sepet sayıları burada görünür.</div>
<?php else: ?>
<p class="muted small">Yalnızca sizin ürünlerinizin toplu sayıları. Çerez onayı veren ziyaretçiler sayılır; kimin baktığı ya da nereden (il, ilçe) baktığı gösterilmez.</p>
<div class="stat-grid">
    <div class="stat"><span class="stat-label">Görüntülenme</span><strong><?= $n($t['views']) ?></strong><span class="muted small">ürün sayfası açılışı</span></div>
    <div class="stat"><span class="stat-label">Bakan ziyaret</span><strong><?= $n($t['viewers']) ?></strong></div>
    <div class="stat"><span class="stat-label">Sepete ekleyen</span><strong><?= $n($t['carters']) ?></strong><span class="muted small"><?= $n($t['cart_qty']) ?> adet · <?= e($pct($t['cart_rate'])) ?></span></div>
    <div class="stat"><span class="stat-label">Favoriye ekleme</span><strong><?= $n($t['favorites']) ?></strong></div>
    <div class="stat"><span class="stat-label">Sipariş</span><strong><?= $n($t['orders']) ?></strong><span class="muted small"><?= e(money((float) $t['order_amount'])) ?></span></div>
    <div class="stat"><span class="stat-label">Dönüşüm oranı</span><strong><?= e($pct($t['conversion'])) ?></strong><span class="muted small">bakan ziyaretlerin siparişe dönen payı</span></div>
</div>
<section class="card"><h2>Günlük görüntülenme</h2><div class="table-wrap"><table class="table">
    <thead><tr><th>Gün</th><th>Görüntülenme</th><th class="right">Bakan ziyaret</th><th class="right">Sepete ekleyen</th></tr></thead><tbody>
    <?php foreach (array_reverse($d['daily']) as $x): ?><tr><td class="small"><?= e(date('d.m.Y', strtotime($x['day']))) ?></td>
        <td><span style="display:inline-block;height:8px;background:#f27a1a;border-radius:4px;width:<?= (int) round(120 * $x['views'] / $max) ?>px;vertical-align:middle"></span> <?= $n($x['views']) ?></td>
        <td class="right"><?= $n($x['viewers']) ?></td><td class="right"><?= $n($x['cart']) ?></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<div class="grid-2">
<section class="card"><h2>Trafik kaynağı</h2><p class="muted small">Ürününüze bakan ziyaretler siteye nereden geldi.</p>
    <table class="table"><thead><tr><th>Kanal</th><th class="right">Ziyaret</th><th class="right">Sipariş</th><th class="right">Dönüşüm</th></tr></thead><tbody>
    <?php foreach ($d['channels'] as $x): ?><tr><td><?= e($x['name']) ?></td><td class="right"><?= $n($x['sessions']) ?></td><td class="right"><?= $n($x['ordered']) ?></td><td class="right"><?= e($pct($x['conversion'])) ?></td></tr><?php endforeach; ?>
    <?php if (!$d['channels']): ?><tr><td colspan="4" class="muted">Bu aralıkta ürününüze bakan olmadı.</td></tr><?php endif; ?>
    </tbody></table></section>
<section class="card"><h2>Kaynak ve cihaz</h2>
    <table class="table"><thead><tr><th>Kaynak</th><th class="right">Ziyaret</th><th class="right">Sipariş</th></tr></thead><tbody>
    <?php foreach ($d['sources'] as $x): ?><tr><td><?= e($x['label'] !== '' ? $x['label'] : '(bilinmiyor)') ?></td><td class="right"><?= $n($x['sessions']) ?></td><td class="right"><?= $n($x['ordered']) ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <table class="table" style="margin-top:12px"><thead><tr><th>Cihaz</th><th class="right">Ziyaret</th><th class="right">Dönüşüm</th></tr></thead><tbody>
    <?php foreach ($d['devices'] as $x): ?><tr><td><?= e($x['label'] !== '' ? $x['label'] : '(bilinmiyor)') ?></td><td class="right"><?= $n($x['sessions']) ?></td><td class="right"><?= e($pct($x['conversion'])) ?></td></tr><?php endforeach; ?>
    </tbody></table></section>
</div>
<section class="card"><h2>Ürünleriniz</h2><p class="muted small">Çok bakılıp az sepete eklenen üründe fiyatı, fotoğrafı ve açıklamayı gözden geçirin.</p>
    <div class="table-wrap"><table class="table"><thead><tr><th>Ürün</th><th class="right">Görüntülenme</th><th class="right">Bakan</th><th class="right">Sepete ekleyen</th>
        <th class="right">Sepet oranı</th><th class="right">Favori</th><th class="right">Satılan</th></tr></thead><tbody>
    <?php foreach ($d['products'] as $x): ?><tr><td><a href="<?= e(url('/satici-paneli/urunler/' . (int) $x['product_id'])) ?>"><?= e(mb_strimwidth((string) $x['name'], 0, 70, '…')) ?></a>
            <?= (int) $x['stock'] <= 0 ? ' <span class="badge badge-err">Tükendi</span>' : '' ?></td>
        <td class="right"><?= $n($x['views']) ?></td><td class="right"><?= $n($x['viewers']) ?></td><td class="right"><?= $n($x['carters']) ?></td>
        <td class="right"><?= e($pct($x['cart_rate'])) ?></td><td class="right"><?= $n($x['favorites']) ?></td><td class="right"><?= $n($x['sold']) ?></td></tr><?php endforeach; ?>
    <?php if (!$d['products']): ?><tr><td colspan="7" class="muted">Bu aralıkta ürünlerinize bakan olmadı.</td></tr><?php endif; ?>
    </tbody></table></div></section>
<?php endif; ?>
