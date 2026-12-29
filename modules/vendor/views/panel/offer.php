<?php /** @var string $barcode @var array|null $source @var int $mine @var string $image */ ?>
<section class="card">
    <h1>Var olan ürüne teklif ver</h1>
    <p class="muted">Ürün Rafımda'da zaten satılıyorsa yeniden ürün açmanız gerekmez. Barkodu yazın; ürünün adı, fotoğrafları, açıklaması ve kategorisi hazır gelir, siz yalnızca fiyat ve stok girersiniz. Teklifiniz aynı ürün sayfasında diğer satıcıların yanında görünür.</p>
    <form class="form-inline" method="get" action="<?= e(url('/satici-paneli/urunler/teklif')) ?>">
        <label>Barkod<input name="barkod" value="<?= e($barcode) ?>" required maxlength="60" inputmode="numeric" autocomplete="off"></label>
        <button class="btn btn-primary">Ürünü bul</button>
    </form>
</section>
<?php if ($barcode !== '' && !$source): ?>
    <section class="card"><p>Bu barkodla satılan ürün yok. Ürünü <a href="<?= e(url('/satici-paneli/urunler/yeni')) ?>">yeni ürün olarak ekleyebilirsiniz</a>.</p></section>
<?php elseif ($source): ?>
    <section class="card">
        <div style="display:flex;gap:14px;align-items:flex-start">
            <?php if ($image !== ''): ?><img src="<?= e($image) ?>" alt="" width="96" height="96" style="border-radius:8px;object-fit:cover"><?php endif; ?>
            <div><h2><?= e($source['name']) ?></h2><p class="muted small">Barkod <?= e($source['barcode']) ?> · şu anki en uygun fiyat <?= e(money((float) $source['price'])) ?></p></div>
        </div>
        <?php if ($mine): ?>
            <p class="alert alert-info">Bu ürüne zaten teklifiniz var. <a href="<?= e(url('/satici-paneli/urunler/' . $mine)) ?>">Teklifinizi açın</a>.</p>
        <?php else: ?>
            <form class="form" method="post" action="<?= e(url('/satici-paneli/urunler/teklif')) ?>"><?= csrf_field() ?>
                <input type="hidden" name="source_id" value="<?= (int) $source['id'] ?>">
                <div class="grid-2"><label>Satış fiyatınız (TL, KDV dahil)<input name="price" required inputmode="decimal"></label><label>Stok<input name="stock" type="number" min="0" value="1" required></label></div>
                <p class="muted small">Ürün sayfasında öne çıkan teklif fiyat, satıcı puanı ve kargoya verme süresine göre seçilir.</p>
                <button class="btn btn-primary">Teklifi kaydet</button>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>
