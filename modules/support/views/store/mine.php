<?php /** @var string $title @var array $rows */
use Sp\Modules\Support\Support;
$this->extend('layout', ['title' => $title, 'canonical' => url('/hesabim/destek'), 'noindex' => true, 'description' => '']); ?>
<div class="container shop-page narrow">
    <h1>Destek taleplerim</h1>
    <p><a class="btn btn-primary" href="<?= e(url('/destek')) ?>">Yeni talep aç</a></p>
    <div class="box"><table class="table"><thead><tr><th>No</th><th>Başlık</th><th>Durum</th><th>Tarih</th></tr></thead><tbody>
    <?php foreach ($rows as $t): ?><tr><td><a href="<?= e(url('/destek/' . $t['number'] . '/' . $t['token'])) ?>"><?= e($t['number']) ?></a></td><td><?= e($t['subject']) ?></td>
        <td><?= e(Support::STATUSES[$t['status']] ?? $t['status']) ?></td><td class="small"><?= e(date('d.m.Y', strtotime((string) $t['created_at']))) ?></td></tr><?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="4" class="muted">Henüz talebiniz yok.</td></tr><?php endif; ?>
    </tbody></table></div>
</div>
