<?php
/** @var array $s @var array $d @var array $labels @var array $waiting @var array $targets @var array $multi @var array $runs @var bool $exportMarkup */
use Sp\Modules\Feeds\Feeds;
use Sp\Modules\Importer\Reader\FileKind;
use Sp\Modules\Importer\View;
$o = $s['options'];
$base = '/satici-paneli/aktarim/' . $s['id'];
$map = $s['category_map'];
$done = array_filter(array_intersect_key($map, $d['categories'] ?? []), fn($id) => (int) $id !== 0);
$price = fn(string $k) => rtrim(rtrim(number_format((float) $o[$k], 2, ',', ''), '0'), ',');
$row = function (string $key, int $n) use ($map, $labels, $d) {
    $id = (int) ($map[$key] ?? 0);
    $none = $key === Feeds::NO_CATEGORY; ?>
    <div class="fd-cat">
        <div><b><?= $none ? 'Kategorisi yazılmamış ürünler' : e($key) ?></b><br><span class="muted small"><?= $n ?> ürün<?= $none ? '. Boş bırakırsanız ürün adından bulmaya çalışırız.' : '' ?><?= isset($d['auto'][$key]) && $id > 0 ? ' · kendiliğinden eşleşti' : '' ?></span></div>
        <div><input name="cat[<?= md5($key) ?>]" list="fd-cats" value="<?= e($id === -1 ? 'Aktarma' : ($labels[$id] ?? '')) ?>" placeholder="Kategori adını yazmaya başlayın" autocomplete="off" aria-label="<?= e($key) ?> için Rafımda kategorisi">
            <?php if ($id === 0): ?><div class="fd-chips"><?php foreach ($d['suggest'][$key] ?? [] as $c): if (isset($labels[$c])): ?><button type="button" data-pick="<?= e($labels[$c]) ?>"><?= e($labels[$c]) ?></button><?php endif; endforeach; ?>
                <button type="button" class="is-skip" data-pick="Aktarma">Bu kategoriyi aktarma</button></div><?php endif; ?></div>
    </div>
<?php }; ?>
<p><a href="<?= e(url('/satici-paneli/aktarim')) ?>">‹ Ürün aktarma</a></p>
<section class="card">
    <dl class="fd-sum">
        <div><dt>Dosyadaki <?= !empty($d['variants']) ? 'ürün' : 'satır' ?></dt><dd><?= number_format((int) ($d['count'] ?? 0), 0, ',', '.') ?></dd></div>
        <div><dt>Eşleşen kategori</dt><dd><?= count($done) ?> / <?= count($d['categories'] ?? []) ?></dd></div>
        <div><dt>Dosya türü</dt><dd><?= e(FileKind::LABELS[$d['kind'] ?? ''] ?? '-') ?></dd></div>
    </dl>
    <?php if ($s['url'] !== ''): ?>
        <form method="post" action="<?= e(url($base . '/yenile')) ?>" data-busy="Okunuyor…" class="small muted"><?= csrf_field() ?><?= e($s['url']) ?> · <?= e(ago($d['at'] ?? null)) ?> okundu <button class="btn btn-sm">Yeniden oku</button></form>
    <?php else: ?>
        <form method="post" enctype="multipart/form-data" action="<?= e(url($base . '/dosya')) ?>" data-busy="Okunuyor…" class="inline-form"><?= csrf_field() ?><span class="muted small">Dosyanın yeni sürümü:</span> <input type="file" name="file" accept=".xml,.xlsx,.xls,.csv,.txt" required aria-label="Yeni dosya"><button class="btn btn-sm">Yükle</button></form>
    <?php endif; ?>
</section>
<form method="post" action="<?= e(url($base)) ?>" data-busy="Kaydediliyor…"><?= csrf_field() ?><input type="hidden" name="opt_form" value="1">
<?php if ($waiting): ?>
<section class="card" id="kategoriler"><h2>Kategori seçin</h2>
    <p class="muted" style="margin:0 0 6px">Emin olamadığımız kategoriler. Seçiminizi hatırlarız, bir daha sormayız. Seçmediğiniz kategorinin ürünleri bekler, diğerleri aktarılır.</p>
    <?php foreach (array_slice($waiting, 0, 100, true) as $key => $n) { $row((string) $key, $n); } ?>
    <?php if (count($waiting) > 100): ?><p class="muted small">İlk 100 kategori gösteriliyor; kaydedince kalanlar gelir.</p><?php endif; ?>
</section>
<?php endif; ?>
<section class="card"><h2>Ürünler böyle görünecek</h2>
    <?php foreach ($d['preview'] ?? [] as $p): ?>
        <div class="fd-prev">
            <?php if ($p['image']): ?><img src="<?= e($p['image']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php else: ?><span class="fd-noimg"></span><?php endif; ?>
            <div><p><strong><?= e($p['name']) ?></strong></p>
                <p class="muted small"><?= e(implode(' · ', array_filter([$p['brand'], $p['code'], $p['category'] ?: 'kategori seçilecek', $p['images'] ? $p['images'] . ' görsel' : 'görsel yok', $p['variants'] ? $p['variants'] . ' seçenek' : implode(', ', $p['options'])]))) ?></p></div>
            <div class="right"><?php if ($p['price'] === null): ?><span class="text-danger">Fiyat bulunamadı</span><?php else: ?><strong><?= e(money((float) $p['price'])) ?></strong><?php if ($p['compare'] > 0): ?> <s><?= e(money((float) $p['compare'])) ?></s><?php endif; endif; ?>
                <br><span class="small <?= $p['stock'] === null ? 'text-danger' : 'muted' ?>"><?= $p['stock'] === null ? 'Stok bulunamadı, ' . (int) $o['in_stock_qty'] . ' sayılacak' : (int) $p['stock'] . ' adet' ?></span></div>
        </div>
    <?php endforeach; ?>
    <?php if (empty($d['preview'])): ?><p class="muted">Dosyada ürün adı bulunamadı. Dosya yalnızca fiyat ve stok güncellemek içinse sorun yok; değilse aşağıdaki "Alan eşleştirme" bölümünden ürün adını seçin.</p><?php endif; ?>
</section>
<section class="card form"><h2>Fiyat ve güncelleme</h2>
    <div class="grid-3">
        <label>Dosyadaki fiyatlar<select name="vat_included"><option value="1" <?= $o['prices_include_vat'] ? 'selected' : '' ?>>KDV dahil</option><option value="0" <?= $o['prices_include_vat'] ? '' : 'selected' ?>>KDV hariç (KDV eklensin)</option></select></label>
        <label>Fiyata yüzde ekle<input name="percent" value="<?= e($price('default_percent')) ?>" inputmode="decimal"></label>
        <?php if ($s['url'] !== ''): ?><label>Güncelleme sıklığı<select name="schedule"><?php $cur = $s['last_run_at'] ? (int) $s['schedule_minutes'] : 360; foreach (Feeds::SCHEDULES as $m => $l): ?><option value="<?= $m ?>" <?= $cur === $m ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label><?php endif; ?>
    </div>
    <?php if ($exportMarkup && (float) $o['default_percent'] !== 0.0): ?><div class="alert alert-warning">Hem buraya gelirken hem kendi sitenize giderken fiyata yüzde ekliyorsunuz. Siteniz Rafımda'dan çektiği ürünü geri gönderirse fiyat her turda artar.</div><?php endif; ?>
    <details<?= $o['update_info'] || !$o['create_new'] ? ' open' : '' ?>><summary class="btn">Diğer ayarlar</summary>
        <?php foreach (['create_new' => 'Mağazamda olmayan ürünleri ekle', 'update_price' => 'Fiyatları güncelle', 'update_stock' => 'Stokları güncelle', 'update_info' => 'Ürün adı, açıklama ve görselleri de güncelle',
            'price_guard' => 'Ani fiyat düşüşü koruması: fiyat bir seferde %60\'tan fazla düşerse uygulama'] as $k => $l): ?>
            <label class="check"><input type="checkbox" name="<?= $k ?>" value="1" <?= $o[$k] ? 'checked' : '' ?>> <?= e($l) ?></label>
        <?php endforeach; ?>
        <label class="check"><input type="checkbox" name="missing" value="1" <?= $o['missing'] === 'stock0' ? 'checked' : '' ?>> Dosyadan çıkan ürünlerin stoğunu sıfırla</label>
        <div class="grid-4">
            <label>Fiyata TL ekle<input name="fixed" value="<?= e($price('default_fixed')) ?>" inputmode="decimal"></label>
            <label>Yuvarlama<select name="rounding"><?php foreach (['none' => 'Yok', 'int' => 'Tam TL', 'x90' => ',90 ile bitsin', 'x99' => ',99 ile bitsin'] as $k => $l): ?><option value="<?= $k ?>" <?= $o['rounding'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
            <label>Adet yazmıyorsa stok<input name="in_stock_qty" value="<?= (int) $o['in_stock_qty'] ?>" inputmode="numeric"></label>
            <label>Şu adedin altı stok yok sayılsın<input name="min_stock" value="<?= (int) $o['min_stock'] ?>" inputmode="numeric"></label>
        </div>
        <?php if ($s['url'] !== ''): ?><label>XML bağlantısı<input name="url" type="url" value="<?= e($s['url']) ?>"></label><?php endif; ?>
    </details>
</section>
<?php if ($done): ?>
<details class="fd-more"><summary>Eşleşen kategoriler (<?= count($done) ?>)</summary><div>
    <?php foreach (array_slice($done, 0, 200, true) as $key => $id) { $row((string) $key, (int) $d['categories'][$key]); } ?>
</div></details>
<?php endif; ?>
<details class="fd-more"><summary>Alan eşleştirme</summary><div class="form"><p class="muted">Fiyat, stok ya da ad yanlış sütundan geldiyse buradan düzeltin.<?= !empty($d['variants']) ? ' Bu dosyada seçeneklerin (renk, beden) fiyatı, stoğu ve barkodu kendi satırlarından okunur.' : '' ?></p>
    <input type="hidden" name="map_form" value="1" disabled data-map-on>
    <div class="grid-2" data-map>
    <?php foreach ($targets as $t => $l): $cur = $s['mapping'][$t] ?? '-'; $isMulti = in_array($t, $multi, true); ?>
        <label><?= e($l) ?><select name="map_<?= $t ?>[]" <?= $isMulti ? 'multiple size="4"' : '' ?>><option value="-" <?= $cur === '-' ? 'selected' : '' ?>>Dosyada yok</option>
            <?php foreach ($d['fields'] ?? [] as $f => $sample): ?><option value="<?= e((string) $f) ?>" <?= in_array((string) $f, (array) $cur, true) ? 'selected' : '' ?>><?= e($f . ($sample !== '' ? ' (' . mb_substr($sample, 0, 40) . ')' : '')) ?></option><?php endforeach; ?></select></label>
    <?php endforeach; ?></div>
</div></details>
<datalist id="fd-cats"><?php foreach ($labels as $l): ?><option value="<?= e($l) ?>"></option><?php endforeach; ?></datalist>
<div class="fd-bar"><button class="btn btn-primary" name="then" value="run" data-busy="Başlatılıyor…"><?= $runs ? 'Kaydet ve güncelle' : 'Ürünleri aktar' ?></button><button class="btn" name="then" value="">Yalnızca kaydet</button></div>
</form>
<?php if ($runs): ?>
<section class="card"><h2>Geçmiş</h2><table class="table"><thead><tr><th>Tarih</th><th>Durum</th><th>Sonuç</th></tr></thead><tbody>
    <?php foreach ($runs as $r): ?><tr><td><a href="<?= e(url('/satici-paneli/aktarim/sonuc/' . $r['id'])) ?>"><?= e(date('d.m.Y H:i', (int) strtotime((string) $r['created_at']))) ?></a></td><td><?= e(View::status($r['status'])) ?></td><td class="small"><?= e($r['message']) ?></td></tr><?php endforeach; ?>
</tbody></table></section>
<?php endif; ?>
<form method="post" action="<?= e(url($base . '/sil')) ?>"><?= csrf_field() ?><button class="btn btn-danger" data-confirm="Bu aktarım silinsin mi? Eklenen ürünler mağazanızda kalır, artık kendiliğinden güncellenmez.">Aktarımı sil</button></form>
<script>document.querySelector('[data-map]').addEventListener('change', function () { document.querySelector('[data-map-on]').disabled = false; });</script>
