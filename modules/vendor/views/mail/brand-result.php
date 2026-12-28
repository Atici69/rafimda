<?php /** @var array $a @var bool $approved @var string $reason */ ?>
<?php if ($approved): ?><p><strong><?= e($a['brand_name']) ?></strong> markası için yetki başvurunuz onaylandı. Bu markanın ürünlerini ekleyebilirsiniz.</p>
<?php else: ?><p><strong><?= e($a['brand_name']) ?></strong> markası için yetki başvurunuz onaylanmadı.</p><p>Sebep: <?= nl2br(e($reason)) ?></p><p>Eksik belgeyi tamamlayıp yeniden başvurabilirsiniz.</p><?php endif; ?>
