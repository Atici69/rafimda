<?php /** @var array $inv */ use Sp\Modules\Vendor\CommissionInvoices; ?>
<p><?= e(CommissionInvoices::periodLabel((string) $inv['period'])) ?> dönemi komisyon ve kargo hizmet bedeli faturanız kesildi<?= $inv['invoice_number'] !== '' ? ' (' . e($inv['invoice_number']) . ')' : '' ?>.</p>
<p>Toplam: <strong><?= e(money((float) $inv['grand_total'])) ?></strong> (KDV dahil). Tutar hakedişinizden düşülmüştür; ayrıca ödeme yapmazsınız.</p>
<p>Faturayı satıcı panelinde Finans › Faturalarım bölümünden indirebilirsiniz.</p>
