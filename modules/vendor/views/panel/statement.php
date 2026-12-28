<?php /** @var array $st @var string $base */ use Sp\Modules\Vendor\Ledger; ?>
<form class="form inline-form" method="get" action="<?= e(url($base)) ?>">
    <label>Başlangıç<input type="date" name="bas" value="<?= e($st['from']) ?>"></label>
    <label>Bitiş<input type="date" name="bit" value="<?= e($st['to']) ?>"></label>
    <button class="btn btn-light">Göster</button>
    <a class="btn btn-light" href="<?= e(url($base . '?bas=' . $st['from'] . '&bit=' . $st['to'] . '&indir=1')) ?>">Excel indir</a>
</form>
<div class="stat-grid">
    <div class="stat"><span class="stat-label">Açılış bakiyesi (<?= e(date('d.m.Y', strtotime($st['from']))) ?>)</span><span class="stat-value"><?= e(money($st['opening'])) ?></span></div>
    <div class="stat"><span class="stat-label">Kapanış bakiyesi (<?= e(date('d.m.Y', strtotime($st['to']))) ?>)</span><span class="stat-value"><?= e(money($st['closing'])) ?></span></div>
</div>
<?php if ($st['totals']): ?>
<section class="card"><h2>Dönem özeti</h2><table class="table">
    <?php foreach ($st['totals'] as $type => $sum): ?><tr><td><?= e(Ledger::TYPES[$type] ?? $type) ?></td><td class="right"><?= e(money($sum)) ?></td></tr><?php endforeach; ?>
</table></section>
<?php endif; ?>
<section class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>Tarih</th><th>İşlem</th><th>Paket</th><th>Açıklama</th><th class="right">Tutar</th><th class="right">Bakiye</th></tr></thead>
    <tbody>
    <?php foreach ($st['rows'] as $l): ?>
        <tr><td class="small"><?= e(date('d.m.Y H:i', strtotime((string) $l['created_at']))) ?></td><td><?= e(Ledger::TYPES[$l['type']] ?? $l['type']) ?></td><td class="small"><?= e((string) ($l['number'] ?? '')) ?></td>
            <td class="small"><?= e($l['note']) ?></td><td class="right <?= (float) $l['amount'] < 0 ? 'text-danger' : 'text-ok' ?>"><?= e(money((float) $l['amount'])) ?></td><td class="right"><?= e(money((float) $l['balance'])) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$st['rows']): ?><tr><td colspan="6" class="muted">Bu tarihlerde hareket yok.</td></tr><?php endif; ?>
    </tbody>
</table></div></section>
