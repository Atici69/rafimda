<?php /** @var array $payable @var array $summary @var array $recent */ ?>
<section class="card">
    <h2>Mutabakat</h2>
    <div class="table-wrap"><table class="table">
        <tr><td>Müşterilerden tahsil edilen (ödenmiş siparişler)</td><td class="right"><?= e(money($summary['collected'])) ?></td></tr>
        <tr><td>Tamamen iade edilen siparişler</td><td class="right"><?= e(money($summary['refunded'])) ?></td></tr>
        <tr><td>Rafımda mağazasının teslim edilen satışı</td><td class="right"><?= e(money($summary['platform_sales'])) ?></td></tr>
        <tr><td>Satıcıların teslim bekleyen paketleri (tahmini hakediş)</td><td class="right"><?= e(money($summary['open_vendor'])) ?></td></tr>
        <tr><td>Satıcılara borç (defter bakiyesi, bekleme süresindekiler dahil)</td><td class="right"><strong><?= e(money($summary['owed'])) ?></strong></td></tr>
        <tr><td>Satıcılara ödenen</td><td class="right"><?= e(money($summary['paid'])) ?></td></tr>
        <tr><td>Komisyon geliri (iadeler düşülmüş)</td><td class="right"><?= e(money($summary['commission'])) ?></td></tr>
        <tr><td>Davet payları (komisyondan ödenen)</td><td class="right">−<?= e(money($summary['invite'])) ?></td></tr>
        <tr><td><strong>Net komisyon</strong></td><td class="right"><strong><?= e(money($summary['net_commission'])) ?></strong></td></tr>
    </table></div>
    <p class="help">Banka hesabındaki para; satıcılara borç, teslim bekleyen paketler ve Rafımda'nın kendi satışı ile net komisyonun toplamını karşılamalıdır. Ödeme kuruluşu kesintileri bu tabloya dahil değildir.</p>
</section>
<section class="card">
    <p class="muted small">Günlük tahsilat kontrolü: <a href="<?= e(url('/yonetim/mutabakat')) ?>">Günlük mutabakat</a> · Kargo fiyatları: <a href="<?= e(url('/yonetim/desi-tablosu')) ?>">Desi tablosu</a></p>
    <div class="card-head"><h2>Ödenebilir hakedişler</h2><a class="btn btn-ghost" href="<?= e(url('/yonetim/hakedisler/disa-aktar')) ?>">Banka listesi (CSV)</a></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Satıcı</th><th>IBAN</th><th class="right">Ödenebilir</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($payable as $v): ?>
            <tr><td><strong><?= e($v['name']) ?></strong><br><span class="muted small"><?= e($v['legal_name']) ?></span></td>
                <td class="small"><?= e($v['iban']) ?><br><?= e($v['iban_holder']) ?></td>
                <td class="right"><strong><?= e(money((float) $v['available'])) ?></strong></td>
                <td class="right"><a class="btn btn-sm" href="<?= e(url('/yonetim/hakedisler/satici/' . $v['id'])) ?>">Öde</a></td></tr>
        <?php endforeach; ?>
        <?php if (!$payable): ?><tr><td colspan="4" class="muted">Ödenebilir hakediş yok.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</section>
<?php if ($recent): ?>
<section class="card"><h2>Son ödemeler</h2><table class="table">
    <?php foreach ($recent as $po): ?><tr><td class="small"><?= e(date('d.m.Y', strtotime((string) $po['created_at']))) ?></td><td><?= e($po['vendor_name']) ?></td><td class="small"><?= e($po['reference']) ?></td><td class="right"><?= e(money((float) $po['amount'])) ?></td></tr><?php endforeach; ?>
</table></section>
<?php endif; ?>
