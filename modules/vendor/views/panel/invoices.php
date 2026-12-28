<?php /** @var array $rows */ use Sp\Modules\Vendor\CommissionInvoices; ?>
<p class="muted small">Rafımda her ayın başında bir önceki ayın komisyon ve kargo hizmet bedeli için size fatura keser. Tutarlar hakedişinizden düşülmüştür; ayrıca ödeme yapmazsınız.</p>
<section class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>Dönem</th><th>Fatura no</th><th class="right">Komisyon</th><th class="right">Kargo</th><th class="right">Toplam (KDV dahil)</th><th>Durum</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $i): ?>
        <tr><td><?= e(CommissionInvoices::periodLabel((string) $i['period'])) ?></td><td class="small"><?= e($i['invoice_number'] !== '' ? $i['invoice_number'] : $i['number']) ?></td>
            <td class="right"><?= e(money((float) $i['commission_total'])) ?></td><td class="right"><?= e(money((float) $i['cargo_total'])) ?></td><td class="right"><strong><?= e(money((float) $i['grand_total'])) ?></strong></td>
            <td><?= e($i['status'] === 'issued' ? 'Kesildi' : 'Hazırlanıyor') ?></td>
            <td><a href="<?= e(url('/satici-paneli/finans/faturalar/' . $i['id'])) ?>" target="_blank" rel="noopener"><?= $i['status'] === 'issued' && ($i['pdf_path'] !== '' || $i['pdf_url'] !== '') ? 'İndir' : 'Dökümü gör' ?></a></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="muted">Henüz fatura yok.</td></tr><?php endif; ?>
    </tbody>
</table></div></section>
