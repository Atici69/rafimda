<?php /** @var array $v @var array $blocks @var array $colors @var array $categories */
use Sp\Modules\Vendor\StoreDesign;
$store = app()->container->get('media');
$fields = function (string $name, array $b) use ($categories): string {
    $type = (string) ($b['type'] ?? 'products');
    ob_start(); ?>
    <div class="form-grid">
        <label>Başlık<input name="<?= e($name) ?>[title]" value="<?= e((string) ($b['title'] ?? '')) ?>" maxlength="80" placeholder="<?= $type === 'slide' ? 'Görselin açıklaması (ör. Kış indirimi)' : 'Bölüm başlığı' ?>"></label>
        <label>Sıra<input type="number" name="<?= e($name) ?>[sort]" value="<?= (int) ($b['sort'] ?? 0) ?>" style="max-width:7rem"></label>
    </div>
    <?php if ($type === 'products' || !isset($b['id'])): ?>
    <div class="form-grid" data-for="products">
        <label>Hangi ürünler<select name="<?= e($name) ?>[source]"><?php foreach (StoreDesign::SOURCES as $k => $l): ?><option value="<?= e($k) ?>"<?= ($b['source'] ?? '') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
        <label>Ürün numaraları ya da kategori<input name="<?= e($name) ?>[value]" value="<?= e($type === 'products' ? (string) ($b['value'] ?? '') : '') ?>" list="sd-cats" placeholder="Seçtiğim ürünler: 12, 15, 20 · Kategori: listeden"></label>
    </div>
    <?php endif; ?>
    <?php if ($type === 'text'): ?>
        <label>Yazı<textarea name="<?= e($name) ?>[value]" rows="3" maxlength="500"><?= e((string) ($b['value'] ?? '')) ?></textarea></label>
    <?php endif; ?>
    <?php if (in_array($type, ['slide', 'banner'], true) || !isset($b['id'])): ?>
        <label>Tıklayınca gidilecek sayfa (isteğe bağlı, yalnız Rafımda içi)<input name="<?= e($name) ?>[link]" value="<?= e((string) ($b['link'] ?? '')) ?>" maxlength="255" placeholder="/magaza/<?= e((string) app()->container->get('vendors')->find((int) ($b['vendor_id'] ?? 0))['slug'] ?? '') ?>?sekme=firsat"></label>
    <?php endif; ?>
    <label class="check"><input type="checkbox" name="<?= e($name) ?>[active]" value="1"<?= !isset($b['active']) || $b['active'] ? ' checked' : '' ?>> Yayında</label>
    <?php return (string) ob_get_clean();
};
$slides = array_values(array_filter($blocks, fn($b) => $b['type'] === 'slide'));
$others = array_values(array_filter($blocks, fn($b) => $b['type'] !== 'slide'));
?>
<p class="muted">Mağaza sayfanız: <a href="<?= e(url('/magaza/' . $v['slug'])) ?>" target="_blank" rel="noopener"><?= e(url('/magaza/' . $v['slug'])) ?></a>. Hiç bölüm eklemezseniz sayfada çok satanlarınız, fırsat ürünleriniz ve yeni ürünleriniz kendiliğinden görünür.</p>
<form method="post" action="<?= e(url('/satici-paneli/magaza/tasarim')) ?>" enctype="multipart/form-data" class="form"><?= csrf_field() ?>
    <datalist id="sd-cats"><?php foreach ($categories as $id => $n): ?><option value="<?= (int) $id ?>"><?= e($n) ?></option><?php endforeach; ?></datalist>
    <section class="card">
        <h2>Üst bant</h2>
        <p class="small muted">Logonuz <a href="<?= e(url('/satici-paneli/magaza')) ?>">Mağaza bilgileri</a> sayfasından değişir. Bant renginin üstündeki yazı rengi, okunur olması için kendiliğinden seçilir.</p>
        <div class="form-grid">
            <label>Bant rengi<input type="color" name="color" value="<?= e($colors['bg']) ?>" style="max-width:120px;height:44px;padding:4px"></label>
            <div class="store-band-preview" style="background:<?= e($colors['bg']) ?>;color:<?= e($colors['fg']) ?>;padding:14px 16px;border-radius:12px"><strong><?= e($v['name']) ?></strong> · önizleme</div>
        </div>
    </section>
    <section class="card">
        <h2>Kayan görseller (en fazla <?= StoreDesign::MAX_SLIDES ?>)</h2>
        <p class="small muted">Mağaza sayfanızın en üstünde kayarak görünür. Önerilen boyut 1750 × 500 piksel (en az 1200 × 400), JPG, PNG ya da WebP. Görselde iletişim bilgisi, başka siteye yönlendirme ya da yanıltıcı indirim yer alamaz; uygun olmayan görselleri Rafımda kaldırabilir.</p>
        <?php foreach ($slides as $b): ?>
            <div class="sd-block">
                <img src="<?= e($store->url((string) $b['image'], 'thumb')) ?>" alt="" width="180" height="52" style="object-fit:cover;border-radius:8px">
                <?= $fields('blocks[' . (int) $b['id'] . ']', $b) ?>
                <label>Görseli değiştir<input type="file" name="image_<?= (int) $b['id'] ?>" accept="image/jpeg,image/png,image/webp"></label>
                <label class="check"><input type="checkbox" name="blocks[<?= (int) $b['id'] ?>][delete]" value="1"> Sil</label>
            </div>
        <?php endforeach; ?>
        <?php if (!$slides): ?><p class="muted small">Henüz kayan görsel yok.</p><?php endif; ?>
    </section>
    <section class="card">
        <h2>Bölümler (en fazla <?= StoreDesign::MAX_BLOCKS ?>)</h2>
        <p class="small muted">Küçük sıra numarası önce görünür. Ürün sıralarında yalnız stoktaki ürünleriniz çıkar; ürünü olmayan sıra gizlenir.</p>
        <?php foreach ($others as $b): ?>
            <div class="sd-block">
                <strong><?= e(StoreDesign::TYPES[$b['type']] ?? $b['type']) ?></strong>
                <?php if ($b['type'] === 'banner' && $b['image']): ?><img src="<?= e($store->url((string) $b['image'], 'thumb')) ?>" alt="" width="180" height="42" style="object-fit:cover;border-radius:8px"><?php endif; ?>
                <?= $fields('blocks[' . (int) $b['id'] . ']', $b) ?>
                <?php if ($b['type'] === 'banner'): ?><label>Görseli değiştir<input type="file" name="image_<?= (int) $b['id'] ?>" accept="image/jpeg,image/png,image/webp"></label><?php endif; ?>
                <label class="check"><input type="checkbox" name="blocks[<?= (int) $b['id'] ?>][delete]" value="1"> Sil</label>
            </div>
        <?php endforeach; ?>
        <?php if (!$others): ?><p class="muted small">Henüz bölüm eklemediniz; varsayılan bölümler gösteriliyor.</p><?php endif; ?>
    </section>
    <section class="card">
        <h2>Yeni ekle</h2>
        <label>Tür<select name="new[type]"><option value="">Seçin</option><?php foreach (StoreDesign::TYPES as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></label>
        <?= $fields('new', ['sort' => count($blocks) + 1, 'vendor_id' => $v['id']]) ?>
        <label>Yazı (yalnız "Yazı" türü için)<textarea name="new[text]" rows="2" maxlength="500" data-copy-to="new[value]"></textarea></label>
        <label>Görsel (kayan görsel ve afiş için)<input type="file" name="new_image" accept="image/jpeg,image/png,image/webp"></label>
    </section>
    <button class="btn btn-primary">Kaydet</button>
</form>
