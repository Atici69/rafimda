<?php /** @var array $t @var string $body */ ?>
<p>Merhaba <?= e($t['name']) ?>,</p>
<p><?= e($t['number']) ?> numaralı talebinize yanıt verdik:</p>
<blockquote style="border-left:3px solid #e3e9f1;margin:10px 0;padding:6px 12px"><?= nl2br(e($body)) ?></blockquote>
<?php if ($t['kind'] === 'customer'): ?><p>Yanıt yazmak için: <a href="<?= e(url('/destek/' . $t['number'] . '/' . $t['token'])) ?>">Talebi aç</a></p>
<?php else: ?><p>Yanıt yazmak için satıcı panelinde Destek bölümüne girin.</p><?php endif; ?>
