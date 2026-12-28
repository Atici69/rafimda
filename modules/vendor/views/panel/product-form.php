<?php /** @var array|null $p @var array $categories @var string $brand @var array $old @var array $leaf @var string $attrFields @var array $variantAttrs @var float|null $commissionRate */
use Sp\Modules\Catalog\Catalog;
$val = function (string $k, string $default = '') use ($p, $old) {
    if (isset($old[$k]) && is_scalar($old[$k])) { return (string) $old[$k]; }
    return $p !== null && isset($p[$k]) && is_scalar($p[$k]) ? (string) $p[$k] : $default;
};
$num = fn(string $k) => $p && !isset($old[$k]) ? number_format((float) $p[$k], 2, ',', '') : $val($k);
$approval = ['approved' => 'Onaylı', 'pending' => 'Onay bekliyor', 'rejected' => 'Onaylanmadı', 'draft' => 'Eksik bilgi', 'locked' => 'Kilitli'];
$appeals = $appeals ?? [];
$options = $old['options'] ?? ($p['options'] ?? []);
$options = array_map(fn($o) => ['name' => (string) ($o['name'] ?? ''), 'values' => is_array($o['values'] ?? null) ? implode(', ', $o['values']) : (string) ($o['values'] ?? '')], array_values($options));
while (count($options) < 2) { $options[] = ['name' => '', 'values' => '']; }
?>
<?php if ($p): ?>
    <p>Durum: <span class="badge <?= $p['active'] ? 'badge-ok' : 'badge-muted' ?>"><?= $p['active'] ? 'Yayında' : e($approval[$p['approval_status']] ?? '') ?></span>
        <?php if ($p['approval_status'] === 'pending' && $p['approved_at']): ?> <span class="badge">Düzenleme onay bekliyor</span><?php endif; ?>
        <?php if ($p['vendor_archived']): ?> <span class="badge badge-muted">Arşivde</span><?php endif; ?>
        <?php if ($p['active']): ?> · <a href="<?= e(Catalog::productUrl($p)) ?>" target="_blank" rel="noopener">Vitrinde gör ↗</a><?php endif; ?>
        <?php if ($commissionRate !== null): ?> · Komisyon oranı: %<?= e(rtrim(rtrim(number_format($commissionRate, 2, ',', ''), '0'), ',')) ?><?php endif; ?></p>
    <?php if ($p['approval_status'] === 'draft'): ?><div class="alert alert-warning"><?= e($p['reject_reason'] ?: 'Eksik bilgi var') ?>. Tamamlayıp kaydettiğinizde ürün onaya gider.</div><?php endif; ?>
    <?php if ($p['approval_status'] === 'rejected'): ?><div class="alert alert-error">Onaylanmadı: <?= e($p['reject_reason']) ?>. Düzeltip kaydettiğinizde yeniden onaya gider.</div><?php endif; ?>
    <?php if ($p['approval_status'] === 'locked'): $pendingAppeal = array_values(array_filter($appeals, fn($a) => $a['status'] === 'pending'))[0] ?? null; ?>
        <section class="card">
            <div class="alert alert-error">Bu ürün Rafımda tarafından satıştan kaldırıldı ve kilitlendi: <?= e($p['reject_reason']) ?>. Kilitli ürün düzenlenemez.</div>
            <?php if ($pendingAppeal): ?>
                <p>Kilit açma talebiniz <?= e(date('d.m.Y H:i', strtotime((string) $pendingAppeal['created_at']))) ?> tarihinden beri inceleniyor. Sonuç e-postayla bildirilir.</p>
            <?php else: ?>
                <h2>Kilit açma talebi gönder</h2>
                <p class="muted small">Ürünü düzelttiyseniz ya da kaldırmanın yerinde olmadığını düşünüyorsanız açıklayın. Fatura, marka yetki belgesi ya da test raporu gibi belgenizi ekleyebilirsiniz (PDF, JPG, PNG). İstemiyorsanız ürünü arşive alabilir ya da hiç satılmadıysa silebilirsiniz.</p>
                <form class="form" method="post" enctype="multipart/form-data" action="<?= e(url('/satici-paneli/urunler/' . $p['id'] . '/kilit-talebi')) ?>"><?= csrf_field() ?>
                    <label>Açıklamanız<textarea name="message" required minlength="20" maxlength="4000" rows="4"></textarea></label>
                    <label>Belge (isteğe bağlı)<input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png"></label>
                    <button class="btn btn-primary">Talebi gönder</button>
                </form>
            <?php endif; ?>
            <?php foreach (array_filter($appeals, fn($a) => $a['status'] !== 'pending') as $a): ?>
                <p class="small"><?= e(date('d.m.Y', strtotime((string) $a['created_at']))) ?> talebiniz: <strong><?= $a['status'] === 'accepted' ? 'kabul edildi' : 'reddedildi' ?></strong><?= $a['admin_note'] !== '' ? ' · ' . e($a['admin_note']) : '' ?></p>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
<?php endif; ?>
<?php $locked = $p && $p['approval_status'] === 'locked'; ?>
<form class="card form" method="post" enctype="multipart/form-data" action="<?= e(url($p ? '/satici-paneli/urunler/' . $p['id'] : '/satici-paneli/urunler/yeni')) ?>">
<fieldset class="plain"<?= $locked ? ' disabled' : '' ?>>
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
        <label>Satış fiyatı (KDV dahil)<input name="price" value="<?= e($num('price')) ?>" required inputmode="decimal"></label>
        <label>Üstü çizili fiyat<input name="compare_price" value="<?= e($p && (float) $p['compare_price'] > 0 ? $num('compare_price') : $val('compare_price')) ?>" inputmode="decimal"></label>
        <label>KDV oranı<select name="vat_rate"><?php foreach ([20, 10, 1, 0] as $r): ?><option value="<?= $r ?>" <?= $val('vat_rate', '20') === (string) $r ? 'selected' : '' ?>>%<?= $r ?></option><?php endforeach; ?></select></label>
        <label>Stok<input name="stock" value="<?= e($val('stock', '0')) ?>" required inputmode="numeric"></label>
        <label>Desi<input name="desi" value="<?= e($p ? $num('desi') : $val('desi')) ?>" inputmode="decimal"></label>
        <label>Ağırlık (kg)<input name="weight" value="<?= e($p ? $num('weight') : $val('weight')) ?>" inputmode="decimal"></label>
        <label>Garanti (ay)<input name="warranty_months" value="<?= e($val('warranty_months', '24')) ?>" inputmode="numeric"></label>
        <label>Bir siparişte en fazla (adet)<input name="max_qty" value="<?= (int) $val('max_qty', '0') ?: '' ?>" inputmode="numeric" placeholder="Sınır yok" style="max-width:110px"></label>
        <label>Paket içeriği (birim fiyat için)<span style="display:flex;gap:6px"><input name="unit_amount" value="<?= e((float) $val('unit_amount', '0') > 0 ? rtrim(rtrim(number_format((float) $val('unit_amount', '0'), 3, ',', ''), '0'), ',') : '') ?>" inputmode="decimal" placeholder="ör. 12" style="max-width:110px"><select name="unit_type"><option value="">Seçin</option><?php foreach (\Sp\Modules\Catalog\Catalog::UNIT_TYPES as $uk => $ul): ?><option value="<?= e($uk) ?>" <?= $val('unit_type') === $uk ? 'selected' : '' ?>><?= e($ul) ?></option><?php endforeach; ?></select></span></label>
        <label>Kargoya veriliş (iş günü)<input name="ship_days" value="<?= e($val('ship_days') === '0' ? '' : $val('ship_days')) ?>" inputmode="numeric" placeholder="Mağaza varsayılanı"></label>
    </div>
    <fieldset id="attr-box" data-endpoint="<?= e(url('/satici-paneli/urunler/ozellikler')) ?>" data-product="<?= (int) ($p['id'] ?? 0) ?>"><legend>Kategori özellikleri</legend>
        <div data-attr-fields><?= $attrFields ?></div>
    </fieldset>
    <fieldset><legend>Varyantlar (renk, beden gibi seçenekleri olan ürünler için)</legend>
        <?php if ($fixedOptions): ?><p class="muted small">Seçenekler aktarımdan geldi; burada fiyat, stok ve barkodlarını değiştirebilirsiniz.</p><?php else: ?>
        <?php if ($variantAttrs): ?><p class="muted small">Bu kategoride varyant oluşturan özellikler: <?php foreach ($variantAttrs as $i => $a): ?><?= $i ? ', ' : '' ?><strong><?= e($a['name']) ?></strong><?= $a['options'] ? ' (' . e(implode(', ', array_slice($a['options'], 0, 12))) . (count($a['options']) > 12 ? '…' : '') . ')' : '' ?><?php endforeach; ?>. Seçenek adını aynı yazın, değerleri listeden seçin.</p><?php endif; ?>
        <datalist id="variant-names"><?php foreach ($variantAttrs as $a): ?><option value="<?= e($a['name']) ?>"><?php endforeach; ?></datalist>
        <?php foreach ($options as $i => $o): ?>
            <div class="grid-2"><input name="options[<?= $i ?>][name]" value="<?= e($o['name']) ?>" placeholder="Seçenek adı (Renk)" list="variant-names" maxlength="40">
                <input name="options[<?= $i ?>][values]" value="<?= e($o['values']) ?>" placeholder="Değerler, virgülle (Siyah, Beyaz)"></div>
        <?php endforeach; ?>
        <button class="btn" name="generate_variants" value="1">Varyantları oluştur</button>
        <?php endif; ?>
        <?php if (!empty($p['variants'])): ?>
            <div class="table-wrap"><table class="table"><thead><tr><th>Varyant</th><th>Barkod</th><th>Fiyat (boş: ürün fiyatı)</th><th>Stok</th><th>Satışta</th></tr></thead><tbody>
            <?php foreach ($p['variants'] as $i => $var): ?>
                <tr><td><?= e($var['title']) ?><input type="hidden" name="variants[<?= $i ?>][id]" value="<?= (int) $var['id'] ?>"><input type="hidden" name="variants[<?= $i ?>][options]" value="<?= e(json_encode($var['options'], JSON_UNESCAPED_UNICODE)) ?>"></td>
                    <td><input name="variants[<?= $i ?>][barcode]" value="<?= e($var['barcode']) ?>" maxlength="40"></td>
                    <td><input name="variants[<?= $i ?>][price]" value="<?= (float) $var['price'] > 0 ? e(number_format((float) $var['price'], 2, ',', '')) : '' ?>" inputmode="decimal"></td>
                    <td><input name="variants[<?= $i ?>][stock]" value="<?= (int) $var['stock'] ?>" size="5" inputmode="numeric"></td>
                    <td><input type="checkbox" name="variants[<?= $i ?>][active]" value="1" <?= $var['active'] ? 'checked' : '' ?>></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
            <p class="muted small">Varyantlı üründe toplam stok varyant stoklarının toplamıdır.</p>
        <?php endif; ?>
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
    <fieldset><legend>Ürün güvenliği bilgileri (ürün sayfasında görünür)</legend>
        <div class="grid-2">
            <label>Menşei (üretildiği ülke)<input name="origin" value="<?= e($val('origin')) ?>" maxlength="60"></label>
            <label>Üretici (ad ve adres)<input name="manufacturer" value="<?= e($val('manufacturer')) ?>" maxlength="255"></label>
            <label>İthalatçı (ithal üründe ad ve adres)<input name="importer_info" value="<?= e($val('importer_info')) ?>" maxlength="255"></label>
        </div>
        <label>Güvenlik uyarıları ve kullanım talimatı<textarea name="safety_info" rows="3" maxlength="3000"><?= e($val('safety_info')) ?></textarea></label>
    </fieldset>
    <?php if ($p && $p['approved_at'] && $p['approval_status'] !== 'rejected' && !$p['vendor_paused'] && !$p['vendor_archived'] && !$p['vacation_hidden']): ?>
        <label class="check"><input type="checkbox" name="active" value="1" <?= $p['active'] ? 'checked' : '' ?>> Satışta</label>
    <?php endif; ?>
    <div class="form-actions"><button class="btn btn-primary">Kaydet</button><a class="btn btn-ghost" href="<?= e(url('/satici-paneli/urunler')) ?>">Vazgeç</a></div>
</fieldset>
</form>
<?php if ($p): ?>
    <div class="form-actions">
        <form method="post" action="<?= e(url('/satici-paneli/urunler/' . $p['id'] . '/arsiv')) ?>"><?= csrf_field() ?><button class="btn btn-ghost"><?= $p['vendor_archived'] ? 'Arşivden çıkar' : 'Arşive al' ?></button></form>
        <form method="post" action="<?= e(url('/satici-paneli/urunler/' . $p['id'] . '/sil')) ?>" onsubmit="return confirm('Ürün kalıcı olarak silinsin mi?')"><?= csrf_field() ?><button class="btn btn-ghost text-danger">Sil</button></form>
    </div>
<?php endif; ?>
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
