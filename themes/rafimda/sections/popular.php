<?php
/** @var array $section @var \Sp\Modules\Storefront\Storefront $store */
$pop = $store->popular(12);
if (!$pop['brands'] && !$pop['categories']) {
    return;
}
?>
<section class="container section popular">
    <div class="section-head"><h2><?= e($section['title'] ?: 'Popüler markalar ve kategoriler') ?></h2></div>
    <?php if ($pop['categories']): ?>
        <h3 class="small muted">Popüler kategoriler</h3>
        <div class="chip-row"><?php foreach ($pop['categories'] as $c): ?><a class="chip" href="<?= e(\Sp\Modules\Catalog\Catalog::categoryUrl($c)) ?>"><?= e($c['name']) ?></a><?php endforeach; ?></div>
    <?php endif; ?>
    <?php if ($pop['brands']): ?>
        <h3 class="small muted">Popüler markalar</h3>
        <div class="brand-strip"><?php foreach ($pop['brands'] as $b): ?>
            <a href="<?= e(\Sp\Modules\Catalog\Catalog::brandUrl($b)) ?>" title="<?= e($b['name']) ?>"><?php if ($b['logo']): ?><img src="<?= e($store->img($b['logo'], 'thumb')) ?>" alt="<?= e($b['name']) ?>" loading="lazy"><?php else: ?><?= e($b['name']) ?><?php endif; ?></a>
        <?php endforeach; ?></div>
    <?php endif; ?>
</section>
