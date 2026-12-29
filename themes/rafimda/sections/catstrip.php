<?php
/** Yuvarlak kategori şeridi (ana kategoriler). Görsel: kategorinin kendi görseli, yoksa kategorideki fotoğraflı bir ürün. @var array $section @var \Sp\Modules\Storefront\Storefront $store */
$picked = array_map('intval', (array) ($section['config']['categories'] ?? []));
if ($picked) {
    $all = app()->container->get('catalog')->categories();
    $roots = array_values(array_filter(array_map(fn($id) => $all[$id] ?? null, $picked), fn($c) => $c && $c['active']));
} else {
    $roots = $store->displayRoots(true);
}
$roots = array_slice($roots, 0, (int) ($section['config']['limit'] ?? 12));
require_once dirname(__DIR__) . '/icons.php';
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
                <span class="cs-img"><?php if ($img): ?><img src="<?= e($store->img($img, 'thumb')) ?>" alt="" loading="lazy" width="88" height="88"><?php else: ?><span class="cs-ico"><?= ic(cat_icon((string) $c['slug']), 34) ?></span><?php endif; ?></span>
                <span class="cs-name"><?= e($c['name']) ?></span>
            </a>
        <?php endforeach; ?>
    </div>
</section>
