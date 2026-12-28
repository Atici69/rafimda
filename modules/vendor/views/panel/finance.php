<?php /** @var array $rows @var int $page @var int $pages @var array $balance @var array $payouts @var int $holdDays @var array $vendor @var array|null $ibanRequest @var bool $canChange @var array $calendar */
use Sp\Modules\Vendor\Finance;
use Sp\Modules\Vendor\Ledger;
?>
<?php if (!empty($vendor['payout_hold'])): ?><div class="alert alert-warning">Hakediş ödemeleriniz inceleme nedeniyle bekletiliyor. Bakiyeniz korunur; inceleme bitince ödemeler devam eder.</div><?php endif; ?>
<p class="small"><a href="<?= e(url('/satici-paneli/finans/ekstre')) ?>">Hesap ekstresi</a> · <a href="<?= e(url('/satici-paneli/finans/faturalar')) ?>">Rafımda'nın komisyon faturaları</a></p>
<div class="stat-grid">
    <div class="stat tone-0"><span class="stat-label">Ödenebilir bakiye</span><span class="stat-value"><?= e(money($balance['available'])) ?></span></div>
    <div class="stat tone-1"><span class="stat-label">Bekleme süresinde</span><span class="stat-value"><?= e(money($balance['pending'])) ?></span><span class="stat-hint">Teslimden <?= $holdDays ?> gün sonra ödenebilir olur</span></div>
    <div class="stat tone-2"><span class="stat-label">Teslim bekleyen paketler</span><span class="stat-value"><?= e(money($balance['open'])) ?></span><span class="stat-hint">Tahmini, teslimde kesinleşir</span></div>
</div>
<section class="card">
    <h2>Ödeme takvimi</h2>
    <p class="muted small">Ödeme günleri: <?= e(implode(', ', array_map(fn($d) => Finance::DAY_NAMES[$d], Finance::payoutWeekdays()))) ?>. Ödenebilir bakiye ilk ödeme gününde, bekleme süresindeki tutarlar ödenebilir oldukları günden sonraki ilk ödeme gününde hesabınıza gönderilir. Tarihler tahminidir; banka tatillerinde bir sonraki iş gününe kayar.</p>
    <?php if ($calendar): ?>
    <table class="table"><thead><tr><th>Tahmini ödeme günü</th><th class="right">Tutar</th></tr></thead><tbody>
        <?php foreach ($calendar as $c): ?><tr><td><?= e(date('d.m.Y', strtotime($c['date']))) ?> <?= e(Finance::DAY_NAMES[(int) date('N', strtotime($c['date']))]) ?></td><td class="right"><?= e(money($c['amount'])) ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <?php else: ?><p class="muted">Yakında ödenecek tutar yok.</p><?php endif; ?>
</section>
<section class="card">
    <h2>Hakediş hesabı</h2>
    <p>Ödemeler Rafımda tarafından bu hesaba yapılır: <strong><?= e($vendor['iban']) ?></strong> · <?= e($vendor['iban_holder']) ?></p>
    <?php if ($ibanRequest): ?>
        <div class="alert alert-warning">IBAN değişikliği talebiniz inceleniyor (<?= e($ibanRequest['new']['iban'] ?? '') ?>). Onaylanana kadar ödemeler yukarıdaki hesaba yapılır.</div>
    <?php elseif ($canChange): ?>
        <details><summary>IBAN değiştir</summary>
        <form class="form" method="post" action="<?= e(url('/satici-paneli/finans/iban')) ?>" enctype="multipart/form-data"><?= csrf_field() ?>
            <div class="grid-2">
                <label>Yeni IBAN<input name="iban" required maxlength="34" placeholder="TR.."></label>
                <label>Hesap sahibi (ticari ünvanla aynı olmalı)<input name="iban_holder" required maxlength="255" value="<?= e($vendor['legal_name']) ?>"></label>
            </div>
            <label>Hesabın firmaya ait olduğunu gösteren belge (PDF, JPG, PNG)<input type="file" name="document" accept=".pdf,.jpg,.jpeg,.png" required></label>
            <p class="muted small">Talep Rafımda tarafından incelenir ve kayıtlı e-posta adresinize bilgi verilir. Güvenliğiniz için IBAN değişikliği onaysız uygulanmaz.</p>
            <div class="form-actions"><button class="btn btn-primary">Talep gönder</button></div>
        </form></details>
    <?php endif; ?>
</section>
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
