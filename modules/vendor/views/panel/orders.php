<?php /** @var array $rows @var int $page @var int $pages @var array $counts @var array $filters */
use Sp\Modules\Vendor\Split;
$f = fn(string $k) => is_scalar($filters[$k] ?? null) ? (string) $filters[$k] : '';
?>
<div class="tabs">
    <a href="<?= e(url('/satici-paneli/siparisler')) ?>" class="<?= $f('durum') === '' ? 'is-on' : '' ?>">Tümü (<?= array_sum($counts) ?>)</a>
    <a href="<?= e(url('/satici-paneli/siparisler?fatura=eksik')) ?>" class="<?= $f('fatura') === 'eksik' ? 'is-on' : '' ?>">Faturası eksik (<?= (int) ($missingInvoices ?? 0) ?>)</a>
    <a href="<?= e(url('/satici-paneli/siparisler?durum=pending')) ?>" class="<?= $f('durum') === 'pending' ? 'is-on' : '' ?>" title="Ödeme onayı bekleniyor; ödeme gelince hazırlanacaklara düşer">Ödemesi beklenen (<?= (int) ($extra['pending'] ?? 0) ?>)</a>
    <a href="<?= e(url('/satici-paneli/siparisler?durum=geciken')) ?>" class="<?= $f('durum') === 'geciken' ? 'is-on' : '' ?>">Geciken (<?= (int) ($extra['late'] ?? 0) ?>)</a>
    <a href="<?= e(url('/satici-paneli/siparisler?durum=teslim-edilemedi')) ?>" class="<?= $f('durum') === 'teslim-edilemedi' ? 'is-on' : '' ?>">Teslim edilemeyen (<?= (int) ($extra['undelivered'] ?? 0) ?>)</a>
    <?php foreach (Split::STATUSES as $k => $l): if ($k === 'pending') { continue; } ?><a href="<?= e(url('/satici-paneli/siparisler?durum=' . $k)) ?>" class="<?= $f('durum') === $k ? 'is-on' : '' ?>"><?= e($l) ?> (<?= (int) ($counts[$k] ?? 0) ?>)</a><?php endforeach; ?>
</div>
<form class="filters" method="get"><?php if ($f('durum') !== ''): ?><input type="hidden" name="durum" value="<?= e($f('durum')) ?>"><?php endif; ?>
    <input name="q" value="<?= e($f('q')) ?>" placeholder="Paket no ya da müşteri"><button class="btn">Ara</button></form>
<section class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>Paket</th><th>Tarih</th><th>Müşteri</th><th>Durum</th><th>Son kargo</th><th class="right">Tutar</th><th class="right">Hakediş</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $vo): $ship = json_decode((string) $vo['shipping_address'], true) ?: []; ?>
        <tr><td><a href="<?= e(url('/satici-paneli/siparisler/' . $vo['id'])) ?>"><strong><?= e($vo['number']) ?></strong></a></td>
            <td class="small"><?= e(date('d.m.Y H:i', strtotime((string) $vo['ordered_at']))) ?></td>
            <td><?= e($vo['customer_name']) ?><br><span class="muted small"><?= e(($ship['district'] ?? '') . ' / ' . ($ship['city'] ?? '')) ?></span></td>
            <td><span class="badge <?= $vo['status'] === 'delivered' ? 'badge-ok' : ($vo['status'] === 'processing' ? 'badge-warn' : '') ?>"><?= e(Split::STATUSES[$vo['status']] ?? $vo['status']) ?></span></td>
            <td class="small"><?php if ($vo['status'] === 'processing' && $vo['ship_by']): $late = strtotime((string) $vo['ship_by']) < time(); ?><span class="<?= $late ? 'text-danger' : '' ?>"><?= e(date('d.m.Y', strtotime((string) $vo['ship_by']))) ?><?= $late ? ' · gecikti' : '' ?></span><?php endif; ?></td>
            <td class="right"><?= e(money((float) $vo['items_total'] + (float) $vo['shipping_total'])) ?></td>
            <td class="right"><strong><?= e(money((float) $vo['net_total'])) ?></strong></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="muted">Sipariş yok.</td></tr><?php endif; ?>
    </tbody>
</table></div></section>
<?= $this->insert('system::pagination', ['page' => $page, 'pages' => $pages]) ?>
