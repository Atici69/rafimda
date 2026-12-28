<?php /** @var array $categories @var array $leaf @var array $history @var array|null $report */ ?>
<?php if ($report): ?>
<section class="card">
    <h2>Yükleme sonucu: <?= e($report['file_name']) ?></h2>
    <p><?= (int) $report['total'] ?> satır · <?= (int) $report['created'] ?> yeni · <?= (int) $report['updated'] ?> güncellendi · <?= (int) $report['failed'] ?> hatalı</p>
    <?php if ($report['errors']): ?><div class="table-wrap"><table class="table"><thead><tr><th>Satır</th><th>Sorun</th></tr></thead><tbody>
        <?php foreach ($report['errors'] as $er): ?><tr><td><?= (int) $er['row'] ?: '-' ?></td><td><?= e($er['message']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</section>
<?php endif; ?>
<div class="layout-2">
<section class="card form">
    <h2>Toplu ürün yükleme</h2>
    <ol class="small">
        <li>Ürünün kategorisini seçip şablonu indirin. Şablonda o kategorinin özellikleri sütun olarak gelir; * işaretliler zorunlu.</li>
        <li>Her satır bir ürün. Renk, beden gibi varyantları olan ürünün her varyantını ayrı satıra yazın ve <strong>Model kodu</strong> sütununa aynı kodu verin; [varyant] sütunlarına o satırın değerini yazın.</li>
        <li>Görsel sütunlarına herkese açık görsel adresi (https://…) yazın. Aynı model kodu ya da stok koduyla yeniden yüklediğiniz ürün güncellenir.</li>
    </ol>
    <form method="get" action="<?= e(url('/satici-paneli/toplu-islemler/sablon')) ?>" class="inline-form">
        <select name="kategori" required><option value="">Kategori seçin</option>
            <?php foreach ($categories as $id => $label): ?><option value="<?= (int) $id ?>" <?= empty($leaf[$id]) ? 'disabled' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
        <button class="btn">Şablonu indir</button>
    </form>
    <form method="post" action="<?= e(url('/satici-paneli/toplu-islemler')) ?>" enctype="multipart/form-data"><?= csrf_field() ?>
        <input type="hidden" name="tur" value="urun">
        <label>Kategori<select name="kategori" required><option value="">Seçin</option>
            <?php foreach ($categories as $id => $label): ?><option value="<?= (int) $id ?>" <?= empty($leaf[$id]) ? 'disabled' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <label>Doldurduğunuz dosya (.xlsx ya da .csv, en fazla 1000 satır)<input type="file" name="file" accept=".xlsx,.csv" required></label>
        <div class="form-actions"><button class="btn btn-primary">Yükle</button></div>
    </form>
    <p class="muted small">Ürünler onaydan sonra yayına girer.</p>
</section>
<section class="card form">
    <h2>Fiyat ve stok güncelleme</h2>
    <p class="small">Bütün ürünlerinizin fiyat ve stok listesini indirin, yalnızca <strong>Satış fiyatı</strong> ve <strong>Stok</strong> sütunlarını değiştirip geri yükleyin. Fiyat ve stok değişikliği onaya gitmez.</p>
    <p><a class="btn" href="<?= e(url('/satici-paneli/toplu-islemler/fiyat-stok')) ?>">Fiyat-stok listesini indir</a></p>
    <form method="post" action="<?= e(url('/satici-paneli/toplu-islemler')) ?>" enctype="multipart/form-data"><?= csrf_field() ?>
        <input type="hidden" name="tur" value="fiyat">
        <label>Güncellenmiş liste<input type="file" name="file" accept=".xlsx,.csv" required></label>
        <div class="form-actions"><button class="btn btn-primary">Güncelle</button></div>
    </form>
</section>
</div>
<section class="card"><h2>Son yüklemeler</h2><table class="table">
    <?php foreach ($history as $h): ?><tr><td class="small"><?= e(date('d.m.Y H:i', strtotime((string) $h['created_at']))) ?></td><td><?= $h['kind'] === 'prices' ? 'Fiyat-stok' : 'Ürün' ?></td>
        <td><?= e($h['file_name']) ?></td><td><?= (int) $h['created'] ?> yeni · <?= (int) $h['updated'] ?> güncel · <span class="<?= $h['failed'] ? 'text-danger' : '' ?>"><?= (int) $h['failed'] ?> hatalı</span></td>
        <td><a href="<?= e(url('/satici-paneli/toplu-islemler?rapor=' . $h['id'])) ?>">Rapor</a></td></tr><?php endforeach; ?>
    <?php if (!$history): ?><tr><td class="muted">Henüz yükleme yok.</td></tr><?php endif; ?>
</table></section>
