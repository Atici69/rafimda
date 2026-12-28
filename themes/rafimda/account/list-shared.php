<?php /** @var array $list @var array $rows @var \Sp\Modules\Storefront\Storefront $store */ $this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'noindex' => true]); ?>
<div class="container shop-page">
    <h1><?= e($list['name']) ?></h1>
    <p class="muted">Bir Rafımda kullanıcısının paylaştığı liste.</p>
    <?php if ($rows): ?><div class="grid cols-4"><?php foreach ($rows as $p): ?><?= $this->insert('partials/product-card', ['p' => $p, 'store' => $store]) ?><?php endforeach; ?></div>
    <?php else: ?><div class="empty"><p>Bu listede şu an satışta ürün yok.</p></div><?php endif; ?>
</div>
