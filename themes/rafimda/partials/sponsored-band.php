<?php
/** Sponsorlu ürün bandı (ana sayfa vitrini ve kategori sponsorluğu). @var array $rows @var string $title @var string|null $more @var bool $inner liste sayfasının içinde (kenar boşluğu yok) @var \Sp\Modules\Storefront\Storefront $store */
if (!$rows) {
    return;
}
?>
<section class="<?= !empty($inner) ? 'sponsored-band in-listing' : 'container section sponsored-band' ?>" aria-label="<?= e($title) ?> (sponsorlu)">
    <div class="section-head">
        <h2><?= e($title) ?> <span class="sponsor-tag" title="Bu ürünler, mağazaların ücretli vitrin kampanyasıyla gösterilir.">Sponsorlu</span></h2>
        <?php if (!empty($more)): ?><a class="more" href="<?= e($more) ?>">Tümünü gör →</a><?php endif; ?>
    </div>
    <div class="grid<?= !empty($inner) ? ' cols-4' : '' ?>"><?php foreach ($rows as $p): ?><?= $this->insert('partials/product-card', ['p' => $p, 'store' => $store]) ?><?php endforeach; ?></div>
</section>
