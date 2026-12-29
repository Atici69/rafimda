<?php
/** @var array $section @var \Sp\Modules\Storefront\Storefront $store */
if (!app()->container->has('vendors')) {
    return;
}
$q = new \Sp\Modules\Vendor\StoreQuery(app());
$picked = array_map('intval', (array) ($section['config']['vendors'] ?? []));
if ($picked) {
    $byId = [];
    foreach ($q->stores(200) as $v) {
        $byId[(int) $v['id']] = $v;
    }
    $stores = array_values(array_filter(array_map(fn($id) => $byId[$id] ?? null, $picked)));
} else {
    $stores = $q->stores(8, true) ?: $q->stores(8);
}
if (!$stores) {
    return;
}
?>
<section class="container section">
    <div class="section-head"><h2><?= e($section['title'] ?: 'Öne çıkan mağazalar') ?></h2><a class="more" href="<?= e(url('/magazalar')) ?>">Tüm mağazalar →</a></div>
    <div class="store-grid">
        <?php foreach ($stores as $v): ?>
            <a class="store-card" href="<?= e(url('/magaza/' . $v['slug'])) ?>">
                <?php if ($v['logo']): ?><img src="<?= e($store->img($v['logo'], 'thumb')) ?>" alt="" loading="lazy"><?php else: ?><span class="ph"><?= e(mb_strtoupper(mb_substr((string) $v['name'], 0, 1))) ?></span><?php endif; ?>
                <span><strong><?= e($v['name']) ?></strong><span><?= $v['score'] !== null ? 'Puan ' . e(str_replace('.', ',', (string) $v['score'])) . ' · ' : '' ?><?= (int) $v['product_count'] ?> ürün<?= (int) $v['follower_count'] ? ' · ' . (int) $v['follower_count'] . ' takipçi' : '' ?></span></span>
            </a>
        <?php endforeach; ?>
    </div>
</section>
