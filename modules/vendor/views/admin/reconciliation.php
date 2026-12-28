<?php /** @var array $rows @var array $settlements */ ?>
<p class="muted">Her gün müşteriden tahsil edilen tutar, ödeme kuruluşunun hesaba yatırdığı tutar ve kesintisiyle karşılaştırılır. Fark sıfırdan farklıysa ya ödeme henüz yatmamıştır ya da kontrol edilmesi gereken bir hareket vardır. Yatan tutarları banka hesap dökümünden ya da ödeme kuruluşunun raporundan girin.</p>
<form class="card form" method="post" action="<?= e(url('/yonetim/mutabakat')) ?>"><?= csrf_field() ?>
    <h2>Yatan tutar ekle</h2>
    <div class="grid-3">
        <label>Hangi günün tahsilatı<input type="date" name="day" required value="<?= e(date('Y-m-d', strtotime('-1 day'))) ?>"></label>
        <label>Ödeme kuruluşu<input name="provider" maxlength="60" placeholder="iyzico, PayTR, banka..."></label>
        <label>Hesaba yatan (TL)<input name="amount" inputmode="decimal" required></label>
        <label>Kuruluş kesintisi (TL)<input name="fee" inputmode="decimal" value="0"></label>
        <label>Not<input name="note" maxlength="255"></label>
    </div>
    <div class="form-actions"><button class="btn btn-primary">Kaydet</button></div>
</form>
<section class="card"><h2>Son 30 gün</h2><div class="table-wrap"><table class="table">
    <thead><tr><th>Gün</th><th class="right">Tahsil edilen</th><th class="right">Yatan</th><th class="right">Kesinti</th><th class="right">Fark</th><th class="right">Satıcılara doğan hakediş</th><th class="right">Satıcılara ödenen</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $x): $off = abs($x['diff']) >= 0.01; ?>
        <tr><td><?= e(date('d.m.Y', strtotime($x['day']))) ?></td><td class="right"><?= e(money($x['collected'])) ?></td><td class="right"><?= e(money($x['settled'])) ?></td>
            <td class="right"><?= e(money($x['fee'])) ?></td><td class="right <?= $off ? 'text-danger' : 'text-ok' ?>"><?= e(money($x['diff'])) ?></td>
            <td class="right"><?= e(money($x['accrued'])) ?></td><td class="right"><?= e(money($x['paid_out'])) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
</table></div></section>
<?php if ($settlements): ?>
<section class="card"><h2>Girilen tutarlar</h2><table class="table">
    <?php foreach ($settlements as $s): ?><tr><td><?= e(date('d.m.Y', strtotime((string) $s['day']))) ?></td><td><?= e($s['provider']) ?></td><td class="right"><?= e(money((float) $s['amount'])) ?></td>
        <td class="right muted"><?= e(money((float) $s['fee'])) ?></td><td class="small"><?= e($s['note']) ?></td>
        <td><form method="post" action="<?= e(url('/yonetim/mutabakat/' . $s['id'] . '/sil')) ?>" onsubmit="return confirm('Kayıt silinsin mi?')"><?= csrf_field() ?><button class="btn btn-ghost btn-sm">Sil</button></form></td></tr>
    <?php endforeach; ?>
</table></section>
<?php endif; ?>
