<?php
/** Sana özel öneriler: ziyaretçinin gezdiği ürünlerin kategorilerinden. Gezinme yoksa görünmez. @var array $section @var \Sp\Modules\Storefront\Storefront $store */
$rows = $store->forYou((int) ($section['config']['limit'] ?? 12));
if (!$rows) {
    return;
}
?>
<section class="container section">
    <div class="section-head"><div><h2><?= e($section['title'] ?: 'Sana özel öneriler') ?></h2><p>Gezdiğin ürünlere göre</p></div></div>
    <div class="grid"><?php foreach ($rows as $p): ?><?= $this->insert('partials/product-card', ['p' => $p, 'store' => $store]) ?><?php endforeach; ?></div>
</section>
