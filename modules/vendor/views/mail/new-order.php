<?php /** @var array $vo */ use Sp\Modules\Vendor\Split; ?>
<p>Yeni bir siparişiniz var: <strong><?= e($vo['number']) ?></strong></p>
<table role="presentation" width="100%" cellpadding="6" cellspacing="0" style="border-collapse:collapse;font-size:14px">
<?php foreach ($vo['items'] as $i): ?>
<tr style="border-bottom:1px solid #e6ecf3"><td><?= e($i['name']) ?><?= $i['variant_label'] !== '' ? ' · ' . e($i['variant_label']) : '' ?></td><td align="right"><?= (int) $i['qty'] ?> adet</td><td align="right"><?= e(money((float) $i['line_total'])) ?></td></tr>
<?php endforeach; ?>
</table>
<p>Ürünleri hazırlayıp Rafımda anlaşmalı kargo koduyla gönderin<?php if ($code = Split::cargoCode(setting('vendor.cargo_carrier'))): ?> (kargo kodu: <strong><?= e($code) ?></strong>)<?php endif; ?>, takip numarasını panele girin.</p>
<p><a href="<?= e(url('/satici-paneli/siparisler/' . $vo['id'])) ?>" style="display:inline-block;background:#f27a1a;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none">Siparişi aç</a></p>
