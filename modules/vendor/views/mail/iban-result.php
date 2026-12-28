<?php /** @var array $v @var bool $approved @var string $note @var string $iban */ ?>
<p>Merhaba <?= e($v['contact_name']) ?>,</p>
<?php if ($approved): ?>
<p>IBAN değişikliğiniz onaylandı. Bundan sonraki hakediş ödemeleri <?= e(substr($iban, 0, 4) . ' **** ' . substr($iban, -4)) ?> hesabına yapılacak.</p>
<?php else: ?>
<p>IBAN değişikliği talebiniz onaylanmadı. Ödemeler kayıtlı hesabınıza yapılmaya devam edecek.</p>
<p>Sebep: <?= e($note) ?></p>
<?php endif; ?>
