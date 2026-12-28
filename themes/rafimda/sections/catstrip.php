<?php
/** Yuvarlak kategori şeridi (ana kategoriler). Görsel: kategorinin kendi görseli, yoksa kategorideki fotoğraflı bir ürün. @var array $section @var \Sp\Modules\Storefront\Storefront $store */
$roots = array_slice($store->displayRoots(true), 0, (int) ($section['config']['limit'] ?? 12));
if (!$roots) {
    return;
}
$catalog = app()->container->get('catalog');
?>
<section class="container section catstrip" aria-label="<?= e($section['title'] ?: 'Kategoriler') ?>">
    <div class="catstrip-row">
        <?php foreach ($roots as $c):
            $img = $c['image_id'] ? app()->db()->value('SELECT path FROM media WHERE id = ?', [(int) $c['image_id']]) : null;
            $img = $img ?: ($catalog->query(['category' => (int) $c['id'], 'with_image' => true], 1, 1)['rows'][0]['image'] ?? null); ?>
            <a href="<?= e(\Sp\Modules\Catalog\Catalog::categoryUrl($c)) ?>">
                <span class="cs-img"><?php if ($img): ?><img src="<?= e($store->img($img, 'thumb')) ?>" alt="" loading="lazy" width="88" height="88"><?php else: ?><?= e(mb_strtoupper(mb_substr((string) $c['name'], 0, 1))) ?><?php endif; ?></span>
                <span class="cs-name"><?= e($c['name']) ?></span>
            </a>
        <?php endforeach; ?>
    </div>
</section>
