<?php /** @var array $t @var string $body */ ?>
<p><?= $t['kind'] === 'seller' ? 'Satıcı' : 'Müşteri' ?> <?= e($t['name']) ?> (<?= e($t['email']) ?>) yeni destek talebi açtı: <strong><?= e($t['subject']) ?></strong></p>
<blockquote style="border-left:3px solid #e3e9f1;margin:10px 0;padding:6px 12px"><?= nl2br(e($body)) ?></blockquote>
<p><a href="<?= e(url('/yonetim/destek/' . $t['id'])) ?>">Talebi yönetim panelinde aç</a></p>
