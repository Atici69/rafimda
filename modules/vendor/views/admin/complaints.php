<?php /** @var array $rows @var int $page @var int $pages @var array $counts @var array $filters */
use Sp\Modules\Vendor\Complaints;
$f = fn(string $k) => is_scalar($filters[$k] ?? null) ? (string) $filters[$k] : '';
?>
<div class="tabs">
    <a href="<?= e(url('/yonetim/sikayetler')) ?>" class="<?= $f('durum') === '' ? 'is-on' : '' ?>">Tümü (<?= array_sum($counts) ?>)</a>
    <?php foreach (Complaints::STATUSES as $k => $l): ?><a href="<?= e(url('/yonetim/sikayetler?durum=' . $k)) ?>" class="<?= $f('durum') === $k ? 'is-on' : '' ?>"><?= e($l) ?> (<?= (int) $counts[$k] ?>)</a><?php endforeach; ?>
</div>
<section class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>No</th><th>Ürün</th><th>Satıcı</th><th>Konu</th><th>Durum</th><th>Tarih</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $c): $late = $c['status'] === 'forwarded' && $c['seller_due_at'] && strtotime((string) $c['seller_due_at']) < time(); ?>
        <tr><td><a href="<?= e(url('/yonetim/sikayetler/' . $c['id'])) ?>"><strong><?= e($c['number']) ?></strong></a></td><td><?= e($c['product_name'] ?? '-') ?></td><td><?= e($c['vendor_name'] ?? '-') ?></td>
            <td class="small"><?= e(Complaints::REASONS[$c['reason']] ?? $c['reason']) ?></td>
            <td><span class="badge <?= $late ? 'badge-err' : ($c['status'] === 'open' || $c['status'] === 'answered' ? 'badge-warn' : '') ?>"><?= e(Complaints::STATUSES[$c['status']] ?? $c['status']) ?><?= $late ? ' · süre doldu' : '' ?></span></td>
            <td class="small"><?= e(date('d.m.Y', strtotime((string) $c['created_at']))) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="muted">Şikâyet yok.</td></tr><?php endif; ?>
    </tbody>
</table></div></section>
<?= $this->insert('system::pagination', ['page' => $page, 'pages' => $pages]) ?>
