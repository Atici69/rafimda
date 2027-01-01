<?php
/**
 * Mağaza ana sayfası: satıcının slaytları ve bölümleri; hiç eklemediyse çok satanlar, fırsat ürünleri ve yeni gelenler.
 * @var \Sp\Modules\Storefront\Storefront $store @var array $v @var string $band @var string $details @var array $slides @var array $sections @var array $more @var int $total
 */
$this->extend('layout', ['title' => $title, 'description' => $description, 'canonical' => $canonical]);
$storeUrl = url('/magaza/' . $v['slug']);
?>
<div class="container store-home">
    <?= $this->insert('partials/crumbs', ['breadcrumbs' => $breadcrumbs]) ?>
    <?= $band ?>
    <?php if ($slides): ?>
        <section class="section carousel" aria-label="<?= e($v['name']) ?> kampanyaları">
            <div class="slider ratio band">
                <div class="slides">
                    <?php foreach ($slides as $i => $s): $tag = $s['link'] ? 'a' : 'div'; ?>
                        <<?= $tag ?> class="slide is-image"<?= $s['link'] ? ' href="' . e(url($s['link'])) . '"' : '' ?>>
                            <img src="<?= e($store->img($s['image'], 'large')) ?>" alt="<?= e((string) $s['title'] !== '' ? (string) $s['title'] : $v['name'] . ' kampanya ' . ($i + 1)) ?>" <?= $i ? 'loading="lazy" ' : '' ?>decoding="async" width="1750" height="500">
                        </<?= $tag ?>>
                    <?php endforeach; ?>
                </div>
                <?php if (count($slides) > 1): ?><div class="dots"><?php foreach ($slides as $i => $s): ?><button type="button" class="<?= $i ? '' : 'is-on' ?>" aria-label="<?= $i + 1 ?>. görsel"></button><?php endforeach; ?></div><?php endif; ?>
            </div>
        </section>
    <?php endif; ?>
    <?php foreach ($sections as $sec): ?>
        <?php if ($sec['type'] === 'products'): ?>
            <section class="section store-row-wrap">
                <div class="section-head"><h2><?= e($sec['title']) ?></h2><a class="more" href="<?= e($sec['more']) ?>">Tümünü gör →</a></div>
                <div class="store-row"><?php foreach ($sec['rows'] as $p): ?><?= $this->insert('partials/product-card', ['p' => $p, 'store' => $store]) ?><?php endforeach; ?></div>
            </section>
        <?php elseif ($sec['type'] === 'banner'): $tag = $sec['link'] ? 'a' : 'div'; ?>
            <<?= $tag ?> class="section store-banner"<?= $sec['link'] ? ' href="' . e(url($sec['link'])) . '"' : '' ?>><img src="<?= e($store->img($sec['image'], 'large')) ?>" alt="<?= e((string) $sec['title']) ?>" loading="lazy" decoding="async" width="1750" height="400"></<?= $tag ?>>
        <?php elseif ($sec['type'] === 'text'): ?>
            <section class="section store-text"><?php if ($sec['title'] !== ''): ?><h2><?= e($sec['title']) ?></h2><?php endif; ?><p><?= nl2br(e((string) $sec['value'])) ?></p></section>
        <?php endif; ?>
    <?php endforeach; ?>
    <section class="section">
        <div class="section-head"><h2>Daha fazla ürün</h2><?php if ($total > count($more)): ?><a class="more" href="<?= e($storeUrl . '?sekme=urunler') ?>">Tüm ürünler (<?= number_format($total, 0, ',', '.') ?>) →</a><?php endif; ?></div>
        <?php if ($more): ?>
            <div class="grid"><?php foreach ($more as $p): ?><?= $this->insert('partials/product-card', ['p' => $p, 'store' => $store]) ?><?php endforeach; ?></div>
        <?php else: ?><p class="muted">Bu mağazada henüz ürün yok.</p><?php endif; ?>
    </section>
    <?php if ($about !== ''): ?><section class="section store-text"><h2>Mağaza hakkında</h2><p><?= nl2br(e($about)) ?></p></section><?php endif; ?>
    <div class="section"><?= $details ?></div>
</div>
