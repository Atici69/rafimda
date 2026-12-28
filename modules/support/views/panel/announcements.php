<?php /** @var array $rows */ ?>
<?php foreach ($rows as $a): ?>
<section class="card"<?= $a['important'] ? ' style="border-color:#f5c26b"' : '' ?>>
    <h2><?= $a['important'] ? '<span class="badge badge-warn">Önemli</span> ' : '' ?><?= e($a['title']) ?><?= !$a['read_at'] ? ' <span class="badge">Yeni</span>' : '' ?></h2>
    <p class="muted small"><?= e(date('d.m.Y H:i', strtotime((string) $a['published_at']))) ?></p>
    <p><?= nl2br(e((string) $a['body'])) ?></p>
</section>
<?php endforeach; ?>
<?php if (!$rows): ?><section class="card muted">Henüz duyuru yok.</section><?php endif; ?>
