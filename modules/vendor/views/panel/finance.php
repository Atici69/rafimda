<?php /** @var array $rows @var int $page @var int $pages @var array $balance @var array $payouts @var int $holdDays */
use Sp\Modules\Vendor\Ledger;
?>
<div class="stat-grid">
    <div class="stat tone-0"><span class="stat-label">Ödenebilir bakiye</span><span class="stat-value"><?= e(money($balance['available'])) ?></span></div>
    <div class="stat tone-1"><span class="stat-label">Bekleme süresinde</span><span class="stat-value"><?= e(money($balance['pending'])) ?></span><span class="stat-hint">Teslimden <?= $holdDays ?> gün sonra ödenebilir olur</span></div>
    <div class="stat tone-2"><span class="stat-label">Teslim bekleyen paketler</span><span class="stat-value"><?= e(money($balance['open'])) ?></span><span class="stat-hint">Tahmini, teslimde kesinleşir</span></div>
</div>
<p class="muted small">Ödemeler Rafımda tarafından kayıtlı IBAN'ınıza yapılır. IBAN değişikliği için Rafımda ile iletişime geçin.</p>
<section class="card"><h2>Hareketler</h2><div class="table-wrap"><table class="table">
    <thead><tr><th>Tarih</th><th>İşlem</th><th>Açıklama</th><th>Ödenebilir olduğu tarih</th><th class="right">Tutar</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $l): ?>
        <tr><td class="small"><?= e(date('d.m.Y H:i', strtotime((string) $l['created_at']))) ?></td><td><?= e(Ledger::TYPES[$l['type']] ?? $l['type']) ?></td><td class="small"><?= e($l['note']) ?></td>
            <td class="small"><?= $l['available_at'] ? e(date('d.m.Y', strtotime((string) $l['available_at']))) : '' ?></td>
            <td class="right <?= (float) $l['amount'] < 0 ? 'text-danger' : 'text-ok' ?>"><?= e(money((float) $l['amount'])) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="muted">Henüz hareket yok. Paketleriniz teslim edildikçe hakedişiniz burada görünür.</td></tr><?php endif; ?>
    </tbody>
</table></div></section>
<?= $this->insert('system::pagination', ['page' => $page, 'pages' => $pages]) ?>
<?php if ($payouts): ?>
<section class="card"><h2>Ödemeler</h2><table class="table">
    <?php foreach ($payouts as $po): ?><tr><td class="small"><?= e(date('d.m.Y', strtotime((string) $po['created_at']))) ?></td><td><?= e($po['reference']) ?></td><td class="right"><?= e(money((float) $po['amount'])) ?></td></tr><?php endforeach; ?>
</table></section>
<?php endif; ?>
