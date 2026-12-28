<?php /** @var array $messages @var string $base ek indirme adresinin başı @var bool $staff */ ?>
<div class="support-thread">
<?php foreach ($messages as $m): $att = json_decode((string) $m['attachments'], true) ?: []; ?>
    <article style="border:1px solid <?= $m['internal'] ? '#f5c26b' : '#e3e9f1' ?>;border-radius:10px;padding:10px 12px;margin:0 0 10px;background:<?= $m['author'] === 'staff' ? ($m['internal'] ? '#fff8e6' : '#f4f8ff') : '#fff' ?>">
        <div class="small muted"><strong><?= e($m['author'] === 'staff' ? ($staff ? $m['author_name'] : setting('site.name', 'Rafımda') . ' destek') : $m['author_name']) ?></strong>
            · <?= e(date('d.m.Y H:i', strtotime((string) $m['created_at']))) ?><?= $m['internal'] ? ' · iç not (müşteri görmez)' : '' ?></div>
        <p style="margin:6px 0"><?= nl2br(e((string) $m['body'])) ?></p>
        <?php if ($att): ?><p class="small"><?php foreach ($att as $i => $a): ?><a href="<?= e(url($base . '/ek/' . $m['id'] . '/' . $i)) ?>" target="_blank" rel="noopener">📎 <?= e($a['name']) ?></a> <?php endforeach; ?></p><?php endif; ?>
    </article>
<?php endforeach; ?>
</div>
