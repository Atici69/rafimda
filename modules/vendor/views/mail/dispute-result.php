<?php /** @var string $number @var string $item @var string $label @var string $note */ ?>
<p><?= e($number) ?> numaralı siparişteki <strong><?= e($item) ?></strong> için açılan uyuşmazlık sonuçlandı: <strong><?= e($label) ?></strong>.</p>
<p>Gerekçe: <?= e($note) ?></p>
