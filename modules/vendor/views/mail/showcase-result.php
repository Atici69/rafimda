<?php /** @var string $package @var string $status @var string $reason @var float $refund */ ?>
<p><strong><?= e($package) ?></strong> vitrin kampanyanız <?= e($status) ?>.</p>
<p>Gerekçe: <?= e($reason) ?></p>
<?php if ($refund > 0): ?><p><?= e(money($refund)) ?> satıcı bakiyenize iade edildi.</p><?php endif; ?>
