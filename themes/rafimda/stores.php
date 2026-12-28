<?php
/** @var \Sp\Modules\Storefront\Storefront $store @var array $stores @var string $q */
$this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'description' => 'Rafımda\'da satış yapan mağazalar.']);
?>
<div class="container">
    <?= $this->insert('partials/crumbs', ['breadcrumbs' => [['label' => 'Mağazalar', 'url' => $canonical]]]) ?>
    <div class="list-head"><h1>Mağazalar</h1><span class="count"><?= count($stores) ?> mağaza</span></div>
    <form method="get" class="inline-form" style="margin-bottom:16px"><input name="q" value="<?= e($q) ?>" placeholder="Mağaza ara" aria-label="Mağaza ara"><button class="btn btn-light">Ara</button></form>
    <div class="store-grid">
        <?php foreach ($stores as $v): ?>
            <a class="store-card" href="<?= e(url('/magaza/' . $v['slug'])) ?>">
                <?php if ($v['logo']): ?><img src="<?= e($store->img($v['logo'], 'thumb')) ?>" alt="" loading="lazy"><?php else: ?><span class="ph"><?= e(mb_strtoupper(mb_substr((string) $v['name'], 0, 1))) ?></span><?php endif; ?>
                <span><strong><?= e($v['name']) ?></strong><span><?= $v['score'] !== null ? 'Puan ' . e(str_replace('.', ',', (string) $v['score'])) . ' · ' : '' ?><?= (int) $v['product_count'] ?> ürün</span></span>
            </a>
        <?php endforeach; ?>
    </div>
    <?php if (!$stores): ?><div class="empty"><?= $q !== '' ? 'Bu adla mağaza bulunamadı.' : 'Mağazalar onaylandıkça burada görünecek.' ?></div><?php endif; ?>
</div>
