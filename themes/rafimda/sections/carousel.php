<?php
/** Ara slider: yönetimde bu yere (Ara slider 1-3) eklenen kampanya görselleri, kayarak. Görsel yoksa görünmez. @var array $section @var \Sp\Modules\Storefront\Storefront $store */
require_once dirname(__DIR__) . '/icons.php';
$slides = $store->sliders((string) ($section['config']['position'] ?? 'band1'));
if (!$slides) {
    return;
}
$hasText = fn(array $s): bool => $s['show_text'] && ($s['title'] || $s['subtitle']);
$allMobile = !array_filter($slides, fn($s) => !$s['mobile_image']);
?>
<section class="container section carousel" aria-label="<?= e($section['title'] ?: 'Kampanyalar') ?>">
    <div class="slider ratio band<?= $allMobile ? ' has-mobile' : '' ?>">
        <div class="slides">
            <?php foreach ($slides as $i => $s): ?>
                <?php $tag = $s['link'] ? 'a' : 'div'; ?>
                <<?= $tag ?> class="slide <?= e($s['theme']) ?><?= $hasText($s) ? '' : ' is-image' ?>"<?= $s['link'] ? ' href="' . e(url($s['link'])) . '"' : '' ?>>
                    <picture>
                        <?php if ($s['mobile_image']): ?><source media="(max-width: 768px)" srcset="<?= e($store->img($s['mobile_image'], 'large')) ?>"><?php endif; ?>
                        <img src="<?= e($store->img($s['image'], 'large')) ?>" alt="<?= e($hasText($s) ? '' : ((string) $s['title'] !== '' ? (string) $s['title'] : 'Kampanya ' . ($i + 1))) ?>" loading="lazy" decoding="async" width="1750" height="500">
                    </picture>
                    <?php if ($hasText($s)): ?>
                        <div class="slide-text">
                            <?php if ($s['title']): ?><h2><?= e($s['title']) ?></h2><?php endif; ?>
                            <?php if ($s['subtitle']): ?><p><?= e($s['subtitle']) ?></p><?php endif; ?>
                            <?php if ($s['button_text']): ?><span class="btn btn-primary"><?= e($s['button_text']) ?> <?= ic('arrow', 18) ?></span><?php endif; ?>
                        </div>
                    <?php endif; ?>
                </<?= $tag ?>>
            <?php endforeach; ?>
        </div>
        <?php if (count($slides) > 1): ?><div class="dots"><?php foreach ($slides as $i => $s): ?><button type="button" class="<?= $i ? '' : 'is-on' ?>" aria-label="<?= $i + 1 ?>. kampanya"></button><?php endforeach; ?></div><?php endif; ?>
    </div>
</section>
