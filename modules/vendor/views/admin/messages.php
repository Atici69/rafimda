<?php /** @var array $rows @var string $q */ ?>
<form class="toolbar" method="get"><input name="q" value="<?= e($q) ?>" placeholder="Paket no, satıcı ya da metin" aria-label="Ara"><button class="btn">Ara</button></form>
<section class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>Paket</th><th>Satıcı</th><th>Yazan</th><th>Mesaj</th><th>Tarih</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $m): ?>
        <tr><td><?= e($m['number']) ?></td><td><?= e($m['vendor_name']) ?></td><td><?= $m['sender'] === 'customer' ? 'Müşteri' : 'Satıcı' ?></td>
            <td class="small"><?= nl2br(e((string) $m['body'])) ?></td><td class="small"><?= e(date('d.m.Y H:i', strtotime((string) $m['created_at']))) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="muted">Mesaj yok.</td></tr><?php endif; ?>
    </tbody>
</table></div></section>
