<?php /** @var array $rows */ use Sp\Modules\Vendor\Complaints; ?>
<p class="muted small">Ürünleriniz hakkında Rafımda'nın size ilettiği şikâyetler. Süresi içinde yanıt vermeyen şikâyetler elimizdeki bilgilerle sonuçlandırılır.</p>
<section class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>No</th><th>Ürün</th><th>Konu</th><th>Durum</th><th>Son yanıt tarihi</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $c): ?>
        <tr><td><a href="<?= e(url('/satici-paneli/sikayetler/' . $c['id'])) ?>"><strong><?= e($c['number']) ?></strong></a></td><td><?= e($c['product_name'] ?? '-') ?></td>
            <td class="small"><?= e(Complaints::REASONS[$c['reason']] ?? $c['reason']) ?></td><td><?= e(Complaints::STATUSES[$c['status']] ?? $c['status']) ?></td>
            <td class="small"><?= $c['status'] === 'forwarded' && $c['seller_due_at'] ? e(date('d.m.Y', strtotime((string) $c['seller_due_at']))) : '' ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="muted">Şikâyet yok.</td></tr><?php endif; ?>
    </tbody>
</table></div></section>
