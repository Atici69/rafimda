<?php
/** @var \Sp\Modules\Storefront\Storefront $store */
require_once dirname(__DIR__) . '/icons.php';
$slides = $store->sliders('hero');
$side = array_slice($store->sliders('side'), 0, 2);
$featured = $slides ? [] : ($store->products('one-cikan', 1) ?: $store->products('cok-satan', 1));
$fp = $featured[0] ?? null;
$hasText = fn(array $s): bool => $s['show_text'] && ($s['title'] || $s['subtitle']);
$allImage = $slides && !array_filter($slides, $hasText);
$allMobile = $slides && !array_filter($slides, fn($s) => !$s['mobile_image']);
// Görselin metni sayfada zaten yazıyorsa alt boş kalır (ekran okuyucu iki kez okumasın); yalnızca görselse başlık ya da genel bir ad verilir.
$alt = fn(array $s, int $i): string => $hasText($s) ? '' : ((string) $s['title'] !== '' ? (string) $s['title'] : 'Rafımda kampanya ' . ($i + 1));
$open = fn(array $s, string $class): string => $s['link']
    ? '<a class="' . e($class) . '" href="' . e(url($s['link'])) . '">'
    : '<div class="' . e($class) . '">';
$close = fn(array $s): string => $s['link'] ? '</a>' : '</div>';
?>
<div class="container">
<section class="hero" aria-label="Kampanyalar">
    <?php if ($slides): ?>
        <div class="slider<?= $allImage ? ' ratio' : '' ?><?= $allImage && $allMobile ? ' has-mobile' : '' ?>">
            <div class="slides">
                <?php foreach ($slides as $i => $s): ?>
                    <?= $open($s, 'slide ' . $s['theme'] . ($hasText($s) ? '' : ' is-image')) ?>
                        <picture>
                            <?php if ($s['mobile_image']): ?><source media="(max-width: 768px)" srcset="<?= e($store->img($s['mobile_image'], 'large')) ?>"><?php endif; ?>
                            <img src="<?= e($store->img($s['image'], 'large')) ?>" alt="<?= e($alt($s, $i)) ?>" <?= $i ? 'loading="lazy"' : 'fetchpriority="high"' ?> width="1600" height="640">
                        </picture>
                        <?php if ($hasText($s)): ?>
                            <div class="slide-text">
                                <?php if ($s['title']): ?><h2><?= e($s['title']) ?></h2><?php endif; ?>
                                <?php if ($s['subtitle']): ?><p><?= e($s['subtitle']) ?></p><?php endif; ?>
                                <?php if ($s['button_text']): ?><span class="btn btn-primary"><?= e($s['button_text']) ?> <?= ic('arrow', 18) ?></span><?php endif; ?>
                            </div>
                        <?php endif; ?>
                    <?= $close($s) ?>
                <?php endforeach; ?>
            </div>
            <?php if (count($slides) > 1): ?><div class="dots"><?php foreach ($slides as $i => $s): ?><button type="button" class="<?= $i ? '' : 'is-on' ?>" aria-label="<?= $i + 1 ?>. kampanya"></button><?php endforeach; ?></div><?php endif; ?>
        </div>
    <?php else: ?>
        <div class="welcome">
            <div class="welcome-text">
                <span class="eyebrow">Türkiye'nin yeni pazaryeri</span>
                <h1>Rafında yoksa, Rafımda var!</h1>
                <p>Aradığın ürünü bul, satıcıları karşılaştır, güvenle öde. Siparişini tek yerden takip et.</p>
                <div class="btns">
                    <a class="btn btn-primary btn-lg" href="<?= e(url('/urunler')) ?>">Ürünleri keşfet <?= ic('arrow', 18) ?></a>
                    <a class="btn btn-light btn-lg" href="<?= e(url('/markalar')) ?>"><?= ic('tag', 18) ?> Markalar</a>
                </div>
            </div>
            <?php if (!($fp && $fp['image'])): ?>
                <svg class="welcome-art" viewBox="0 0 360 280" aria-hidden="true" focusable="false">
                    <rect x="20" y="70" width="320" height="10" rx="5" fill="#4aa3e8" opacity=".55"/><rect x="20" y="160" width="320" height="10" rx="5" fill="#4aa3e8" opacity=".55"/><rect x="20" y="250" width="320" height="10" rx="5" fill="#4aa3e8" opacity=".55"/>
                    <rect x="44" y="18" width="62" height="52" rx="8" fill="#fff" opacity=".92"/><rect x="116" y="34" width="44" height="36" rx="8" fill="#cfe4f8"/><rect x="172" y="10" width="54" height="60" rx="8" fill="#f37021"/><rect x="238" y="28" width="72" height="42" rx="8" fill="#fff" opacity=".7"/>
                    <rect x="56" y="104" width="48" height="56" rx="8" fill="#cfe4f8"/><rect x="116" y="96" width="70" height="64" rx="8" fill="#fff" opacity=".92"/><rect x="198" y="118" width="46" height="42" rx="8" fill="#4aa3e8"/><rect x="256" y="100" width="54" height="60" rx="8" fill="#fff" opacity=".6"/>
                    <rect x="40" y="200" width="70" height="50" rx="8" fill="#fff" opacity=".8"/><rect x="122" y="212" width="40" height="38" rx="8" fill="#f37021" opacity=".85"/><rect x="174" y="190" width="64" height="60" rx="8" fill="#cfe4f8"/><rect x="250" y="206" width="60" height="44" rx="8" fill="#fff" opacity=".92"/>
                    <path d="M188 30h22M188 40h14" stroke="#fff" stroke-width="4" stroke-linecap="round"/>
                </svg>
            <?php endif; ?>
            <?php if ($fp && $fp['image']): ?>
                <a class="welcome-product" href="<?= e(\Sp\Modules\Catalog\Catalog::productUrl($fp)) ?>">
                    <img src="<?= e($store->img($fp['image'], 'medium')) ?>" alt="<?= e($fp['name']) ?>" width="400" height="400">
                    <strong><?= e($fp['name']) ?></strong>
                    <em><?= e(money($fp['price'])) ?></em>
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($side): ?>
        <div class="side-banners">
            <?php foreach ($side as $i => $s): ?>
                <?= $open($s, 'banner ' . $s['theme'] . ($hasText($s) ? '' : ' is-image')) ?>
                    <img src="<?= e($store->img($s['image'], 'medium')) ?>" alt="<?= e($alt($s, $i)) ?>" loading="lazy" width="700" height="300">
                    <?php if ($hasText($s)): ?><div class="banner-text"><h3><?= e($s['title']) ?></h3><?php if ($s['button_text']): ?><span><?= e($s['button_text']) ?> →</span><?php endif; ?></div><?php endif; ?>
                <?= $close($s) ?>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="side-tiles">
            <a class="side-tile sky" href="<?= e(url('/kampanyalar')) ?>">
                <div><h3>Kampanyalar</h3><p>Satıcıların indirimli ürünleri tek sayfada</p></div>
                <span class="btn btn-navy" style="align-self:flex-start">Fırsatları gör <?= ic('arrow', 18) ?></span>
            </a>
            <a class="side-tile navy" href="<?= e(url(app()->container->has('vendors') ? '/satici-ol' : '/urunler')) ?>">
                <div><h3>Rafımda'da satış yap</h3><p>Mağazanı ücretsiz aç, ürünlerini Türkiye'ye ulaştır</p></div>
                <span class="btn btn-light" style="align-self:flex-start">Mağaza aç <?= ic('arrow', 18) ?></span>
            </a>
        </div>
    <?php endif; ?>
</section>
</div>
