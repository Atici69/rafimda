<?php
/** @var array $p ürün satırı (Catalog::query) @var \Sp\Modules\Storefront\Storefront $store */
require_once dirname(__DIR__) . '/icons.php';
use Sp\Modules\Catalog\Catalog;

// sponsorlu kart (vitrin kampanyası): tıklama sayılır, ürün sayfasına yönlenir
$sponsored = !empty($p['_campaign']);
$url = $sponsored ? url('/vitrin/tik/' . (int) $p['_campaign'] . '/' . (int) $p['id']) : Catalog::productUrl($p);
$rel = $sponsored ? ' rel="sponsored nofollow"' : '';
$disc = Catalog::discountPercent($p);
$inStock = Catalog::inStock($p);
// telefonda iki sütun, masaüstünde dört-beş sütun: tarayıcı küçük (320 px) ya da orta (800 px) görseli seçer
$imgSizes = '(max-width: 768px) 46vw, 280px';
$free = (float) app()->events()->filter('storefront.product_free_limit', $store->freeShippingLimit(), ['product' => $p]);
?>
<article class="card-p">
    <a class="card-media" href="<?= e($url) ?>"<?= $rel ?> tabindex="-1" aria-hidden="true">
        <?php if ($p['image']): ?>
            <?php if (!empty($p['image2'])): ?><img class="img2" src="<?= e($store->productImg($p['image2'], 'medium')) ?>" srcset="<?= e($store->productImg($p['image2'], 'thumb')) ?> 320w, <?= e($store->productImg($p['image2'], 'medium')) ?> 800w" sizes="<?= $imgSizes ?>" alt="<?= e($p['name']) ?>" loading="lazy" decoding="async" width="400" height="400"><?php endif; ?>
            <img class="img1 <?= !empty($p['image2']) ? 'has2' : '' ?>" src="<?= e($store->productImg($p['image'], 'medium')) ?>" srcset="<?= e($store->productImg($p['image'], 'thumb')) ?> 320w, <?= e($store->productImg($p['image'], 'medium')) ?> 800w" sizes="<?= $imgSizes ?>" alt="<?= e($p['name']) ?>" loading="lazy" decoding="async" width="400" height="400">
        <?php else: ?>
            <span class="noimg-p">Fotoğraf eklenmedi</span>
        <?php endif; ?>
        <?php if (!$inStock): ?><span class="soldout">Tükendi</span><?php endif; ?>
    </a>
    <div class="badges">
        <?php if ($sponsored): ?><span class="badge b-sponsor">Sponsorlu</span><?php endif; ?>
        <?php if ($disc >= 3): ?><span class="badge b-sale">%<?= $disc ?> indirim</span><?php endif; ?>
        <?php if ($p['item_condition'] === 'used'): ?><span class="badge b-used">İkinci el</span><?php elseif ($p['item_condition'] === 'refurbished'): ?><span class="badge b-used">Yenilenmiş</span><?php endif; ?>
        <?php if ($free > 0 && (float) $p['price'] >= $free): ?><span class="badge b-ship">Ücretsiz kargo</span><?php endif; ?>
        <?php if ($inStock): foreach ((array) app()->events()->filter('storefront.card_badges', [], ['product' => $p]) as $bd): ?><span class="badge <?= e((string) ($bd['class'] ?? '')) ?>"><?= e((string) $bd['label']) ?></span><?php endforeach; endif; ?>
    </div>
    <?php $isFav = app()->container->has('customers') && isset(app()->container->get('customers')->favoriteIds()[(int) $p['id']]); ?>
    <button class="fav<?= $isFav ? ' is-on' : '' ?>" type="button" aria-label="<?= $isFav ? 'Favorilerden çıkar' : 'Favorilere ekle' ?>" aria-pressed="<?= $isFav ? 'true' : 'false' ?>" data-fav="<?= (int) $p['id'] ?>"><?= ic('heart', 18) ?></button>
    <div class="card-body">
        <?php if (!empty($p['brand_name'])): ?><span class="card-brand"><?= e($p['brand_name']) ?></span><?php endif; ?>
        <a class="card-title" href="<?= e($url) ?>"<?= $rel ?>><?= e($p['name']) ?></a>
        <?php $meta = (array) app()->events()->filter('storefront.card_meta', [], ['product' => $p]); ?>
        <?php if (!empty($meta['seller'])): $sl = $meta['seller']; ?>
            <span class="card-seller"><?= e($sl['name']) ?><?php if ($sl['score'] !== null): ?> <span class="card-score" title="Satıcı puanı"><?= e(str_replace('.', ',', number_format((float) $sl['score'], 1))) ?></span><?php endif; ?></span>
        <?php endif; ?>
        <?php if ((int) ($p['review_count'] ?? 0) > 0): $avg = round((float) $p['rating'], 1); ?>
            <span class="card-rating" aria-label="<?= e(str_replace('.', ',', (string) $avg)) ?> yıldız, <?= (int) $p['review_count'] ?> değerlendirme"><span class="stars" aria-hidden="true"><?= str_repeat('★', (int) round($avg)) . str_repeat('☆', 5 - (int) round($avg)) ?></span> <?= e(str_replace('.', ',', (string) $avg)) ?> (<?= (int) $p['review_count'] ?>)</span>
        <?php endif; ?>
        <?php $low = $store->lowStockLimit(); if ($low > 0 && $inStock && $p['track_stock'] && (int) $p['stock'] > 0 && (int) $p['stock'] <= $low): ?><span class="stock-low">Son <?= (int) $p['stock'] ?> ürün</span><?php endif; ?>
        <?php if ($inStock && !empty($meta['eta'])): ?><span class="card-eta"><?= ic('truck', 15) ?> Tahmini teslim <?= e($meta['eta']) ?></span><?php endif; ?>
        <div class="price <?= $disc ? 'sale' : '' ?>">
            <?php if ($disc): ?><s><?= e(money(Catalog::comparePrice($p))) ?></s><?php endif; ?>
            <b><?= e(money($p['price'])) ?></b>
            <?php if ($unit = Catalog::unitPrice($p)): ?><small class="unit-price"><?= e($unit) ?></small><?php endif; ?>
        </div>
        <form class="card-foot" method="post" action="<?= e(url('/sepet/ekle')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
            <?php if ($inStock): ?>
                <button class="btn btn-primary" type="submit"><?= ic('cart', 18) ?> Sepete ekle</button>
            <?php else: ?>
                <a class="btn btn-light" href="<?= e($url) ?>">Gelince haber ver</a>
            <?php endif; ?>
        </form>
    </div>
</article>
