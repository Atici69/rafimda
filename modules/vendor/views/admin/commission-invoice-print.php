<?php /** @var array $inv @var array $data @var string $label */ ?>
<!doctype html><html lang="tr"><head><meta charset="utf-8"><title><?= e($inv['number']) ?></title><meta name="robots" content="noindex">
<style>body{font:14px/1.5 system-ui,sans-serif;color:#13233a;max-width:760px;margin:24px auto;padding:0 16px}table{width:100%;border-collapse:collapse}td,th{border-bottom:1px solid #e3e9f1;padding:6px;text-align:left}.r{text-align:right}.note{background:#fff7e6;border:1px solid #f5c26b;padding:8px 12px;border-radius:8px}</style></head><body>
<?php if ($inv['status'] !== 'issued'): ?><p class="note">Bu belge fatura değildir; fatura kesilince bu sayfada PDF olarak yer alacak.</p><?php endif; ?>
<h1><?= e(setting('site.name', 'Rafımda')) ?> · Hizmet bedeli dökümü</h1>
<p><strong>Dönem:</strong> <?= e($label) ?><br><strong>Belge no:</strong> <?= e($inv['number']) ?><?= $inv['invoice_number'] !== '' ? '<br><strong>Fatura no:</strong> ' . e($inv['invoice_number']) : '' ?></p>
<p><strong>Alıcı:</strong> <?= e($inv['legal_name']) ?><br>Vergi dairesi / no: <?= e($inv['tax_office']) ?> / <?= e($inv['tax_number']) ?><br><?= e(trim($inv['address'] . ' ' . $inv['district'] . ' / ' . $inv['city'])) ?></p>
<table><thead><tr><th>Hizmet</th><th class="r">KDV hariç</th><th class="r">KDV (%<?= (int) \Sp\Modules\Vendor\CommissionInvoices::VAT ?>)</th><th class="r">Toplam</th></tr></thead><tbody>
<?php foreach ($data['lines'] as $l): ?><tr><td><?= e($l['name']) ?></td><td class="r"><?= e(money($l['net'])) ?></td><td class="r"><?= e(money($l['vat'])) ?></td><td class="r"><?= e(money($l['total'])) ?></td></tr><?php endforeach; ?>
<tr><th>Toplam</th><th class="r"><?= e(money($data['net_total'])) ?></th><th class="r"><?= e(money($data['vat_total'])) ?></th><th class="r"><?= e(money($data['grand_total'])) ?></th></tr>
</tbody></table>
<p><?= e($data['note']) ?></p>
</body></html>
