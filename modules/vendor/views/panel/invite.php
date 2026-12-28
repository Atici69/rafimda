<?php /** @var string $code @var string $link @var array $invited @var float $earned */
use Sp\Modules\Vendor\Vendors;
$share = setting('vendor.invite_share', '2');
$shareDays = (int) (setting('vendor.invite_share_days', '365') ?: 0);
$disc = setting('vendor.invite_discount', '2');
$discDays = (int) (setting('vendor.invite_discount_days', '365') ?: 0);
?>
<section class="card">
    <h2>Davet bağlantınız</h2>
    <p>Tanıdığınız firmaları Rafımda'ya davet edin.
        <?php if ((float) str_replace(',', '.', $share) > 0 && $shareDays > 0): ?>Davet ettiğiniz satıcı mağazasını açtıktan sonra ilk <?= $shareDays ?> gün boyunca her teslim edilen satışının %<?= e($share) ?>'si cüzdanınıza eklenir (Rafımda'nın komisyonundan ödenir, davet ettiğiniz satıcıdan kesilmez).<?php endif; ?>
        <?php if ((float) str_replace(',', '.', $disc) > 0 && $discDays > 0): ?>Davetle gelen satıcının komisyonu da ilk <?= $discDays ?> gün <?= e($disc) ?> puan indirimli olur.<?php endif; ?></p>
    <label>Bağlantı<input value="<?= e($link) ?>" readonly onclick="this.select()"></label>
    <label>Davet kodu<input value="<?= e($code) ?>" readonly onclick="this.select()"></label>
    <p class="muted small">Toplu e-posta ya da SMS ile tanıtım göndermeyin: ticari ileti kurallarına (İYS) tabidir. Bağlantıyı tanıdıklarınızla birebir paylaşın.</p>
</section>
<section class="card">
    <h2>Davet ettikleriniz</h2>
    <p>Kazandığınız davet payı: <strong><?= e(money($earned)) ?></strong></p>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Mağaza</th><th>Başvuru</th><th>Durum</th></tr></thead>
        <tbody>
        <?php foreach ($invited as $i): ?>
            <tr><td><?= e($i['name']) ?></td><td class="small"><?= e(date('d.m.Y', strtotime((string) $i['created_at']))) ?></td><td><?= e(Vendors::STATUSES[$i['status']] ?? $i['status']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$invited): ?><tr><td colspan="3" class="muted">Henüz davetle gelen satıcı yok.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</section>
