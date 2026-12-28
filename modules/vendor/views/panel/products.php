<?php /** @var array $rows @var int $page @var int $pages @var array $filters */
$f = fn(string $k) => is_scalar($filters[$k] ?? null) ? (string) $filters[$k] : '';
$tabs = ['' => 'Tümü', 'yayinda' => 'Yayında', 'pending' => 'Onay bekleyen', 'rejected' => 'Onaylanmayan', 'stoksuz' => 'Stoğu biten', 'arsiv' => 'Arşiv'];
$approval = ['approved' => 'Onaylı', 'pending' => 'Onay bekliyor', 'rejected' => 'Onaylanmadı'];
?>
<div class="toolbar"><a class="btn btn-primary" href="<?= e(url('/satici-paneli/urunler/yeni')) ?>">Yeni ürün</a></div>
<p><a class="btn" href="<?= e(url('/satici-paneli/toplu-islemler')) ?>">Excel ile toplu yükleme ve fiyat-stok güncelleme</a></p>
<div class="tabs"><?php foreach ($tabs as $k => $l): ?><a href="<?= e(url('/satici-paneli/urunler' . ($k !== '' ? '?durum=' . $k : ''))) ?>" class="<?= $f('durum') === $k ? 'is-on' : '' ?>"><?= e($l) ?></a><?php endforeach; ?></div>
<form class="filters" method="get"><?php if ($f('durum') !== ''): ?><input type="hidden" name="durum" value="<?= e($f('durum')) ?>"><?php endif; ?>
    <input name="q" value="<?= e($f('q')) ?>" placeholder="Ürün adı, stok kodu ya da barkod"><button class="btn">Ara</button></form>
<section class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>Ürün</th><th>Durum</th><th>Komisyon</th><th>Fiyat ve stok</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $p): ?>
        <tr>
            <td><a href="<?= e(url('/satici-paneli/urunler/' . $p['id'])) ?>"><strong><?= e($p['name']) ?></strong></a>
                <br><span class="muted small"><?= e($p['seller_sku'] ?: $p['sku']) ?><?= $p['barcode'] !== '' ? ' · ' . e($p['barcode']) : '' ?></span>
                <?php if ($p['approval_status'] === 'rejected' && $p['reject_reason'] !== ''): ?><br><span class="text-danger small">Sebep: <?= e($p['reject_reason']) ?></span><?php endif; ?></td>
            <td><span class="badge <?= $p['active'] ? 'badge-ok' : ($p['approval_status'] === 'rejected' ? 'badge-err' : 'badge-muted') ?>"><?= $p['active'] ? 'Yayında' : e($approval[$p['approval_status']] ?? '') ?></span>
                <?php if ($p['approval_status'] === 'pending' && $p['approved_at']): ?><br><span class="muted small">Düzenleme onay bekliyor</span><?php endif; ?></td>
            <td>%<?= e(rtrim(rtrim(number_format((float) $p['commission_rate'], 2, ',', ''), '0'), ',')) ?></td>
            <td><form class="inline-form" method="post" action="<?= e(url('/satici-paneli/urunler/' . $p['id'] . '/stok-fiyat')) ?>"><?= csrf_field() ?>
                <input name="price" value="<?= e(number_format((float) $p['price'], 2, ',', '')) ?>" size="8" aria-label="Fiyat"> TL
                <input name="stock" value="<?= (int) $p['stock'] ?>" size="4" aria-label="Stok"> adet <button class="btn btn-sm">Kaydet</button></form></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="4" class="muted">Ürün yok. <a href="<?= e(url('/satici-paneli/urunler/yeni')) ?>">İlk ürününüzü ekleyin</a>.</td></tr><?php endif; ?>
    </tbody>
</table></div></section>
<?= $this->insert('system::pagination', ['page' => $page, 'pages' => $pages]) ?>
