<?php /** @var array|null $p @var array $categories @var string $brand @var array $old @var array $leaf @var string $attrFields */
use Sp\Modules\Catalog\Catalog;
$val = function (string $k, string $default = '') use ($p, $old) {
    if (isset($old[$k]) && is_scalar($old[$k])) { return (string) $old[$k]; }
    return $p !== null && isset($p[$k]) && is_scalar($p[$k]) ? (string) $p[$k] : $default;
};
$num = fn(string $k) => $p && !isset($old[$k]) ? number_format((float) $p[$k], 2, ',', '') : $val($k);
$approval = ['approved' => 'Onaylı', 'pending' => 'Onay bekliyor', 'rejected' => 'Onaylanmadı', 'draft' => 'Eksik bilgi'];
$hasVar = $p && $p['variants'];
?>
<?php if ($p): ?>
    <p>Durum: <span class="badge <?= $p['active'] ? 'badge-ok' : 'badge-muted' ?>"><?= $p['active'] ? 'Yayında' : e($approval[$p['approval_status']] ?? '') ?></span>
        <?php if ($p['active']): ?> · <a href="<?= e(Catalog::productUrl($p)) ?>" target="_blank" rel="noopener">Vitrinde gör ↗</a><?php endif; ?></p>
    <?php if ($p['approval_status'] === 'draft'): ?><div class="alert alert-warning"><?= e($p['reject_reason'] ?: 'Eksik bilgi var') ?>. Tamamlayıp kaydettiğinizde ürün onaya gider.</div><?php endif; ?>
    <?php if ($p['approval_status'] === 'rejected'): ?><div class="alert alert-error">Onaylanmadı: <?= e($p['reject_reason']) ?>. Düzeltip kaydettiğinizde yeniden onaya gider.</div><?php endif; ?>
<?php endif; ?>
<form class="card form" method="post" enctype="multipart/form-data" action="<?= e(url($p ? '/satici-paneli/urunler/' . $p['id'] : '/satici-paneli/urunler/yeni')) ?>">
    <?= csrf_field() ?>
    <label>Ürün adı<input name="name" value="<?= e($val('name')) ?>" required maxlength="255"></label>
    <div class="grid-2">
        <label>Kategori
            <select name="category_id" required><option value="">Seçin</option>
                <?php foreach ($categories as $id => $label): $isLeaf = !empty($leaf[$id]); ?><option value="<?= (int) $id ?>" <?= $val('category_id') === (string) $id ? 'selected' : '' ?> <?= $isLeaf ? '' : 'disabled' ?>><?= e($label) ?></option><?php endforeach; ?>
            </select><span class="help">Ürün en alt kategoriye eklenir; üst kategoriler seçilemez.</span></label>
        <label>Marka<input name="brand" value="<?= e($old['brand'] ?? $brand) ?>" maxlength="120"></label>
        <label>Barkod (GTIN/EAN)<input name="barcode" value="<?= e($val('barcode')) ?>" maxlength="40"><span class="help">Aynı barkodlu ürünü satan diğer satıcılarla birlikte listelenir.</span></label>
        <label>Stok kodunuz<input name="seller_sku" value="<?= e($val('seller_sku')) ?>" maxlength="80"></label>
        <label>Model<input name="model" value="<?= e($val('model')) ?>" maxlength="120"></label>
        <label>Kondisyon<select name="item_condition"><?php foreach (Catalog::CONDITIONS as $k => $l): ?><option value="<?= e($k) ?>" <?= $val('item_condition', 'new') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
    </div>
    <div class="grid-4">
        <label>Satış fiyatı (KDV dahil)<input name="price" value="<?= e($num('price')) ?>" required inputmode="decimal"<?= $hasVar ? ' readonly' : '' ?>><?php if ($hasVar): ?><span class="help">Aşağıdaki seçeneklerden gelir.</span><?php endif; ?></label>
        <label>Üstü çizili fiyat<input name="compare_price" value="<?= e($p && (float) $p['compare_price'] > 0 ? $num('compare_price') : $val('compare_price')) ?>" inputmode="decimal"></label>
        <label>KDV oranı<select name="vat_rate"><?php foreach ([20, 10, 1, 0] as $r): ?><option value="<?= $r ?>" <?= $val('vat_rate', '20') === (string) $r ? 'selected' : '' ?>>%<?= $r ?></option><?php endforeach; ?></select></label>
        <label>Stok<input name="stock" value="<?= e($val('stock', '0')) ?>" required inputmode="numeric"<?= $hasVar ? ' readonly' : '' ?>></label>
        <label>Desi<input name="desi" value="<?= e($p ? $num('desi') : $val('desi')) ?>" inputmode="decimal"></label>
        <label>Ağırlık (kg)<input name="weight" value="<?= e($p ? $num('weight') : $val('weight')) ?>" inputmode="decimal"></label>
        <label>Garanti (ay)<input name="warranty_months" value="<?= e($val('warranty_months', '24')) ?>" inputmode="numeric"></label>
        <label>Kargoya veriliş (iş günü)<input name="ship_days" value="<?= e($val('ship_days') === '0' ? '' : $val('ship_days')) ?>" inputmode="numeric" placeholder="Mağaza varsayılanı"></label>
    </div>
    <?php if ($hasVar): ?>
    <fieldset id="varyantlar"><legend>Seçenekler (<?= count($p['variants']) ?>)</legend>
        <table class="table"><thead><tr><th>Seçenek</th><th>Kod</th><th>Fiyat (TL)</th><th>Stok</th></tr></thead><tbody>
        <?php foreach ($p['variants'] as $v): ?>
            <tr><td><?= e($v['title']) ?></td><td class="small muted"><?= e(($v['seller_sku'] ?? '') ?: ($v['barcode'] ?: $v['sku'])) ?></td>
                <td><input name="variants[<?= (int) $v['id'] ?>][price]" value="<?= e(number_format((float) $v['price'] > 0 ? (float) $v['price'] : (float) $p['price'], 2, ',', '')) ?>" inputmode="decimal" aria-label="<?= e($v['title']) ?> fiyatı"></td>
                <td><input name="variants[<?= (int) $v['id'] ?>][stock]" value="<?= (int) $v['stock'] ?>" inputmode="numeric" aria-label="<?= e($v['title']) ?> stoğu"></td></tr>
        <?php endforeach; ?>
        </tbody></table>
    </fieldset>
    <?php endif; ?>
    <fieldset id="attr-box" data-endpoint="<?= e(url('/satici-paneli/urunler/ozellikler')) ?>" data-product="<?= (int) ($p['id'] ?? 0) ?>"><legend>Kategori özellikleri</legend>
        <div data-attr-fields><?= $attrFields ?></div>
    </fieldset>
    <label>Kısa açıklama<input name="short_description" value="<?= e($val('short_description')) ?>" maxlength="500"></label>
    <label>Açıklama<textarea name="description" rows="8"><?= e($val('description')) ?></textarea></label>
    <?php if ($p && $p['images']): ?>
        <div class="image-strip">
            <?php foreach ($p['images'] as $img): ?>
                <span class="thumb"><img src="<?= e(app()->container->get('media')->url($img['path'], 'thumb')) ?>" alt="" width="80" height="80">
                    <button class="btn btn-sm btn-ghost" form="del-img-<?= (int) $img['id'] ?>">Kaldır</button></span>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <label>Görseller (en fazla 10)<input type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple></label>
    <?php if ($p && $p['approval_status'] === 'approved' && !$p['vendor_paused']): ?>
        <label class="check"><input type="checkbox" name="active" value="1" <?= $p['active'] ? 'checked' : '' ?>> Satışta</label>
    <?php endif; ?>
    <div class="form-actions"><button class="btn btn-primary">Kaydet</button><a class="btn btn-ghost" href="<?= e(url('/satici-paneli/urunler')) ?>">Vazgeç</a></div>
</form>
<?php if ($p): foreach ($p['images'] as $img): ?>
    <form id="del-img-<?= (int) $img['id'] ?>" method="post" action="<?= e(url('/satici-paneli/urunler/' . $p['id'] . '/gorsel-sil/' . $img['id'])) ?>"><?= csrf_field() ?></form>
<?php endforeach; endif; ?>
<script>
(function () {
    var box = document.getElementById('attr-box');
    var sel = document.querySelector('select[name="category_id"]');
    if (!box || !sel) { return; }
    sel.addEventListener('change', function () {
        fetch(box.dataset.endpoint + '/' + encodeURIComponent(sel.value) + '?urun=' + box.dataset.product, {credentials: 'same-origin'})
            .then(function (r) { return r.ok ? r.text() : ''; })
            .then(function (html) { box.querySelector('[data-attr-fields]').innerHTML = html; });
    });
})();
</script>
