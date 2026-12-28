<?php /** @var array $v */ ?>
<p><?= e($v['name']) ?> mağazanız Rafımda'da kalıcı olarak kapatıldı.</p>
<p>Sebep: <?= nl2br(e((string) $v['status_reason'])) ?></p>
<p>Ödenmemiş hakedişiniz inceleme tamamlanınca değerlendirilecektir. Karara itiraz etmek için bu e-postaya yanıt verebilir ya da satıcı panelinden destek talebi açabilirsiniz.</p>
