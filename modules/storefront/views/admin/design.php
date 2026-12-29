<?php /** @var array $sections @var array $sliders @var array $types @var array $positions @var \Sp\Modules\Media\MediaService $media @var array $sources @var array $catOptions @var array $vendorOptions @var array $brandOptions @var \Closure $skus */ ?>
<form class="card form" method="post" action="<?= e(url('/yonetim/vitrin/bolumler')) ?>">
    <?= csrf_field() ?>
    <div class="card-head"><h2>Ana sayfa bölümleri</h2><a href="<?= e(url('/')) ?>" target="_blank">Ana sayfayı aç ↗</a></div>
    <p class="muted small">Sıra numarasına göre yukarıdan aşağı dizilir. Kapalı bölümler gösterilmez. Ürün, kategori, mağaza ve marka seçimleri bölümün altındaki satırdadır; seçim yapılmazsa bölüm kendiliğinden dolar.</p>
    <table class="table">
        <thead><tr><th>Sıra</th><th>Başlık</th><th>Tür</th><th>Ürün sayısı</th><th>Açık</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($sections as $s): $cfg = json_decode((string) $s['config'], true) ?: []; ?>
            <tr>
                <td><input name="sections[<?= (int) $s['id'] ?>][sort]" value="<?= (int) $s['sort'] ?>" size="3" style="width:60px"></td>
                <td><input name="sections[<?= (int) $s['id'] ?>][title]" value="<?= e($s['title']) ?>"></td>
                <td class="small muted"><?= e($types[$s['type']] ?? $s['type']) ?></td>
                <td><?php if (in_array($s['type'], ['products', 'categories', 'catstrip', 'foryou'], true)): ?><input name="sections[<?= (int) $s['id'] ?>][limit]" value="<?= (int) ($cfg['limit'] ?? 10) ?>" style="width:70px"><?php endif; ?></td>
                <td><input type="checkbox" name="sections[<?= (int) $s['id'] ?>][active]" value="1" <?= $s['active'] ? 'checked' : '' ?>></td>
                <td><button class="btn btn-small btn-danger" name="delete_section" value="<?= (int) $s['id'] ?>" data-confirm="Bölüm silinsin mi?">Sil</button></td>
            </tr>
            <?php $n = 'sections[' . (int) $s['id'] . ']'; ?>
            <?php if ($s['type'] === 'products' && empty($cfg['tabs'])): ?>
                <tr class="sub-row"><td></td><td colspan="5">
                    <div class="grid-2">
                        <label>Ürünler<select name="<?= $n ?>[source]"><?php foreach ($sources as $k => $l): ?><option value="<?= e($k) ?>" <?= ($cfg['filter'] ?? 'cok-satan') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
                        <label>Kategori ("Bir kategorinin ürünleri" seçiliyse)<select name="<?= $n ?>[category]"><option value="0">Seçin</option><?php foreach ($catOptions as $o): ?><option value="<?= $o['id'] ?>" <?= (int) ($cfg['category'] ?? 0) === $o['id'] ? 'selected' : '' ?>><?= e($o['label']) ?></option><?php endforeach; ?></select></label>
                        <label>Elle seçilen ürünler (stok kodu ya da ID; virgülle)<textarea name="<?= $n ?>[products]" rows="2" placeholder="RFM-1001, RFM-1002"><?= e(implode(', ', $skus((array) ($cfg['ids'] ?? [])))) ?></textarea></label>
                    </div>
                </td></tr>
            <?php elseif ($s['type'] === 'carousel'): ?>
                <tr class="sub-row"><td></td><td colspan="5">
                    <label>Gösterilecek görseller (Slider ve bannerlar bölümünden bu yere eklenenler)<select name="<?= $n ?>[position]"><?php foreach (['band1', 'band2', 'band3'] as $pos): ?><option value="<?= $pos ?>" <?= ($cfg['position'] ?? 'band1') === $pos ? 'selected' : '' ?>><?= e($positions[$pos]) ?></option><?php endforeach; ?></select></label>
                </td></tr>
            <?php elseif (in_array($s['type'], ['catstrip', 'categories', 'popular'], true)): ?>
                <tr class="sub-row"><td></td><td colspan="5">
                    <label>Gösterilecek kategoriler (boş: ürünü olan ana kategoriler)<select name="<?= $n ?>[categories][]" multiple size="6"><?php foreach ($catOptions as $o): ?><option value="<?= $o['id'] ?>" <?= in_array($o['id'], (array) ($cfg['categories'] ?? []), true) ? 'selected' : '' ?>><?= e($o['label']) ?></option><?php endforeach; ?></select></label>
                    <input type="hidden" name="<?= $n ?>[categories][]" value="0">
                </td></tr>
            <?php elseif ($s['type'] === 'stores' && $vendorOptions): ?>
                <tr class="sub-row"><td></td><td colspan="5">
                    <label>Gösterilecek mağazalar (boş: öne çıkanlar, yoksa puanı yüksekler)<select name="<?= $n ?>[vendors][]" multiple size="6"><?php foreach ($vendorOptions as $o): ?><option value="<?= (int) $o['id'] ?>" <?= in_array((int) $o['id'], (array) ($cfg['vendors'] ?? []), true) ? 'selected' : '' ?>><?= e($o['name']) ?></option><?php endforeach; ?></select></label>
                    <input type="hidden" name="<?= $n ?>[vendors][]" value="0">
                </td></tr>
            <?php elseif ($s['type'] === 'brands' && $brandOptions): ?>
                <tr class="sub-row"><td></td><td colspan="5">
                    <label>Gösterilecek markalar (boş: ürünü olan markalar)<select name="<?= $n ?>[brands][]" multiple size="6"><?php foreach ($brandOptions as $o): ?><option value="<?= (int) $o['id'] ?>" <?= in_array((int) $o['id'], (array) ($cfg['brands'] ?? []), true) ? 'selected' : '' ?>><?= e($o['name']) ?></option><?php endforeach; ?></select></label>
                    <input type="hidden" name="<?= $n ?>[brands][]" value="0">
                </td></tr>
            <?php endif; ?>
        <?php endforeach; ?>
        </tbody>
    </table>
    <div class="form-actions">
        <button class="btn btn-primary">Düzeni kaydet</button>
        <select name="add_type"><option value="">Bölüm ekle…</option><?php foreach ($types as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select>
    </div>
</form>

<section class="card">
    <div class="card-head"><h2>Slider ve bannerlar</h2><a class="btn btn-primary" href="<?= e(url('/yonetim/vitrin/slider/yeni')) ?>">Yeni slider / banner</a></div>
    <p class="muted small">Yalnızca gerçek ürün ve kampanya fotoğrafları kullanın. Önerilen ölçüler: <?= e(implode(' · ', $positions)) ?>.</p>
    <div class="slider-admin-grid">
    <?php foreach ($sliders as $s): ?>
        <a class="card slider-admin <?= $s['active'] ? '' : 'is-muted' ?>" href="<?= e(url('/yonetim/vitrin/slider/' . $s['id'])) ?>">
            <?php if ($s['image']): ?><img src="<?= e($media->url($s['image'], 'medium')) ?>" alt=""><?php endif; ?>
            <strong><?= e($s['title'] ?: 'Başlıksız') ?></strong>
            <span class="small muted"><?= e($positions[$s['position']] ?? $s['position']) ?> · sıra <?= (int) $s['sort'] ?><?= $s['active'] ? '' : ' · kapalı' ?><?= $s['ends_at'] ? ' · bitiş ' . e(date('d.m.Y', strtotime((string) $s['ends_at']))) : '' ?></span>
            <?php
            $why = [];
            if (!$s['active']) { $why[] = 'kapalı'; }
            if ($s['starts_at'] && strtotime((string) $s['starts_at']) > time()) { $why[] = 'başlangıç tarihi gelmedi'; }
            if ($s['ends_at'] && strtotime((string) $s['ends_at']) < time()) { $why[] = 'süresi bitti'; }
            if (!$s['image']) { $why[] = 'görsel yok'; }
            ?>
            <?php if ($why): ?><span class="small" style="color:var(--danger,#c0392b)">Sitede görünmüyor: <?= e(implode(', ', $why)) ?></span>
            <?php elseif (!$s['link']): ?><span class="small muted">Bağlantı yok: tıklanınca bir yere gitmez</span><?php endif; ?>
        </a>
    <?php endforeach; ?>
    <?php if (!$sliders): ?><p class="muted">Henüz slider yok. Slider eklenene kadar ana sayfada sade bir karşılama alanı görünür (sahte görsel kullanılmaz).</p><?php endif; ?>
    </div>
</section>
