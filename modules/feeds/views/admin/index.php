<?php /** @var array $rows @var int $page @var int $pages */ ?>
<section class="card"><p class="muted" style="margin-top:0">Satıcıların kendi sitelerinden ya da dosyalarından yaptığı aktarımlar.</p>
<table class="table"><thead><tr><th>Satıcı</th><th>Aktarım</th><th>Ürün</th><th>Son durum</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $s): ?>
    <tr class="<?= $s['active'] ? '' : 'is-muted' ?>"><td><a href="<?= e(url('/yonetim/saticilar/' . $s['vendor_id'])) ?>"><?= e($s['vendor_name']) ?></a></td><td><?= e($s['name']) ?><?php if ($s['url'] !== ''): ?><br><span class="muted small wrap"><?= e($s['url']) ?></span><?php endif; ?></td>
        <td><?= (int) $s['products'] ?></td><td class="small"><?= e($s['last_status'] ?: 'Başlatılmadı') ?><br><span class="muted"><?= $s['last_run_at'] ? e(ago($s['last_run_at'])) : '' ?></span></td>
        <td><form method="post" action="<?= e(url('/yonetim/satici-aktarimlari/' . $s['id'] . '/durum')) ?>"><?= csrf_field() ?><button class="btn btn-sm"><?= $s['active'] ? 'Durdur' : 'Aç' ?></button></form></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="5" class="muted">Henüz aktarım yok.</td></tr><?php endif; ?>
</tbody></table></section>
<?= $this->insert('system::pagination', ['page' => $page, 'pages' => $pages]) ?>
