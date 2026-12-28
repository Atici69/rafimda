<?php /** @var array $rows @var string $period @var array $periods @var array $missing @var bool $auto */ use Sp\Modules\Vendor\CommissionInvoices; ?>
<p class="muted small">Her ayın ilk günü bir önceki ayın komisyon (iadelerde geri verilen komisyon düşülür) ve Rafımda kargo bedeli için satıcı başına fatura hazırlanır.
    Tutarlar KDV dahil kabul edilir. <?= $auto ? 'E-fatura entegratörü açık: faturalar entegratörden kesilip satıcıya e-postayla gider.' : 'E-fatura entegratörü kapalı: faturaları muhasebe programınızdan kesip "Kesildi" olarak işaretleyin.' ?></p>
<form class="form inline-form" method="get" action="<?= e(url('/yonetim/komisyon-faturalari')) ?>">
    <label>Dönem<input type="month" name="donem" value="<?= e($period) ?>"></label><button class="btn btn-light">Göster</button>
</form>
<form class="inline-form" method="post" action="<?= e(url('/yonetim/komisyon-faturalari/hazirla')) ?>"><?= csrf_field() ?><input type="hidden" name="period" value="<?= e($period) ?>">
    <button class="btn btn-primary"><?= e(CommissionInvoices::periodLabel($period)) ?> faturalarını hazırla</button></form>
<section class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>Satıcı</th><th>No</th><th class="right">Komisyon</th><th class="right">Kargo</th><th class="right">Toplam</th><th>Durum</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $i): ?>
        <tr><td><?= e($i['vendor_name']) ?><br><span class="muted small"><?= e($i['legal_name']) ?></span></td><td class="small"><?= e($i['number']) ?><?= $i['invoice_number'] !== '' ? '<br>' . e($i['invoice_number']) : '' ?></td>
            <td class="right"><?= e(money((float) $i['commission_total'])) ?></td><td class="right"><?= e(money((float) $i['cargo_total'])) ?></td><td class="right"><strong><?= e(money((float) $i['grand_total'])) ?></strong></td>
            <td><span class="badge <?= $i['status'] === 'failed' ? 'badge-err' : ($i['status'] === 'draft' ? 'badge-warn' : '') ?>"><?= e(CommissionInvoices::STATUSES[$i['status']] ?? $i['status']) ?></span>
                <?php if ($i['error'] !== ''): ?><br><span class="small text-danger"><?= e($i['error']) ?></span><?php endif; ?></td>
            <td class="small"><a href="<?= e(url('/yonetim/komisyon-faturalari/' . $i['id'])) ?>" target="_blank" rel="noopener">Döküm / PDF</a>
                <?php if ($i['status'] !== 'issued'): ?>
                    <?php if ($auto): ?><form class="inline-form" method="post" action="<?= e(url('/yonetim/komisyon-faturalari/' . $i['id'] . '/kes')) ?>"><?= csrf_field() ?><button class="btn btn-light btn-sm">Entegratörden kes</button></form><?php endif; ?>
                    <details><summary>Kesildi olarak işaretle</summary>
                        <form class="form" method="post" action="<?= e(url('/yonetim/komisyon-faturalari/' . $i['id'] . '/isaretle')) ?>" enctype="multipart/form-data"><?= csrf_field() ?>
                            <label>Fatura numarası<input name="invoice_number" required maxlength="40"></label>
                            <label>PDF (isteğe bağlı)<input type="file" name="pdf" accept="application/pdf"></label><button class="btn btn-light btn-sm">Kaydet</button></form>
                    </details>
                <?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="muted">Bu dönem için fatura yok.</td></tr><?php endif; ?>
    </tbody>
</table></div></section>
<section class="card"><h2>Faturası eksik satıcı paketleri (<?= count($missing) ?>)</h2>
    <p class="muted small">Kargoya verilmiş ya da teslim edilmiş, satıcının henüz müşteri faturası eklemediği paketler.</p>
    <table class="table"><thead><tr><th>Paket</th><th>Satıcı</th><th>Durum</th><th>Kargoya verildi</th></tr></thead><tbody>
    <?php foreach ($missing as $m): ?><tr><td><?= e($m['number']) ?></td><td><?= e($m['vendor_name']) ?></td><td><?= e(\Sp\Modules\Vendor\Split::STATUSES[$m['status']] ?? $m['status']) ?></td><td class="small"><?= $m['shipped_at'] ? e(date('d.m.Y', strtotime((string) $m['shipped_at']))) : '' ?></td></tr><?php endforeach; ?>
    <?php if (!$missing): ?><tr><td colspan="4" class="muted">Eksik fatura yok.</td></tr><?php endif; ?>
    </tbody></table>
</section>
