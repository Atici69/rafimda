<?php /** @var string $number @var string $item @var string $type @var string $reason @var int $hours */ ?>
<p><?= e($number) ?> numaralı siparişteki <strong><?= e($item) ?></strong> için <?= $type === 'exchange' ? 'değişim' : 'iade' ?> talebi geldi (sebep: <?= e($reason) ?>).</p>
<p>Talebi satıcı panelinde İadeler bölümünden <?= (int) $hours ?> saat içinde onaylayın ya da sebebiyle reddedin; süresi içinde yanıtlanmayan talep kendiliğinden onaylanır.</p>
