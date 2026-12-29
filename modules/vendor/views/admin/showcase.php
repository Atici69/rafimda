<?php
/** @var array $rows @var string $status @var \Sp\Modules\Vendor\Showcase $s @var array $packages @var array $rates @var array $catOptions @var int $running */
use Sp\Modules\Vendor\Showcase;
$rows ??= [];
$base = '/yonetim/ana-sayfa-vitrini';
?>
<section class="card">
    <p>Satıcılar ücretli paketle ürünlerini ana sayfadaki "Öne çıkan mağaza ürünleri" bandında ya da seçtikleri kategorinin sayfasında "Sponsorlu" etiketiyle sırayla gösterir. Şu an ana sayfada gösterilen kampanya: <strong><?= $running ?></strong>.
    Sınırlar, karıştırma ve havale bilgisi Ayarlar › Pazaryeri bölümünde.</p>
</section>
<div class="tabs">
    <?php foreach (['open' => 'İşlem bekleyen'] + Showcase::STATUSES + ['all' => 'Tümü'] as $k => $l): ?><a href="<?= e(url($base . '?durum=' . $k)) ?>" class="<?= $status === $k ? 'is-on' : '' ?>"><?= e($l) ?></a><?php endforeach; ?>
</div>
<section class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>Satıcı</th><th>Paket ve yer</th><th>Ücret</th><th>Durum</th><th>Tarih</th><th>Sonuç</th><th>İşlem</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $c): ?>
        <tr><td><strong><?= e($c['vendor_name']) ?></strong></td>
            <td><?= e($c['package_name']) ?><br><span class="small muted"><?= e($s->placeLabel($c)) ?></span></td>
            <td><?= e(money((float) $c['price'])) ?><br><span class="small muted"><?= e(Showcase::PAY[$c['pay_method']] ?? $c['pay_method']) ?><?= $c['payment_ref'] !== '' ? ' · ' . e($c['payment_ref']) : '' ?></span></td>
            <td><span class="badge <?= in_array($c['status'], ['pending', 'awaiting_payment'], true) ? 'badge-warn' : '' ?>"><?= e(Showcase::STATUSES[$c['status']] ?? $c['status']) ?></span><?= $c['note'] !== '' ? '<br><span class="small muted">' . e($c['note']) . '</span>' : '' ?></td>
            <td class="small"><?= $c['starts_at'] ? e(date('d.m.Y H:i', strtotime((string) $c['starts_at'])) . ' – ' . date('d.m.Y H:i', strtotime((string) $c['ends_at']))) : e(date('d.m.Y', strtotime((string) $c['created_at']))) ?></td>
            <td class="small"><?= (int) $c['impressions'] ?> gösterim · <?= (int) $c['clicks'] ?> tık · <?= (int) $c['sales_count'] ?> sipariş</td>
            <td>
                <?php if ($c['status'] === 'pending'): ?>
                    <form method="post" action="<?= e(url($base . '/' . $c['id'] . '/onayla')) ?>"><?= csrf_field() ?><button class="btn btn-primary btn-sm">Onayla</button></form>
                <?php endif; ?>
                <?php if ($c['status'] === 'awaiting_payment'): ?>
                    <form class="form inline" method="post" action="<?= e(url($base . '/' . $c['id'] . '/odeme-alindi')) ?>"><?= csrf_field() ?>
                        <input name="reference" placeholder="Dekont no" required maxlength="120" aria-label="Dekont numarası"><button class="btn btn-primary btn-sm">Ödeme alındı</button></form>
                <?php endif; ?>
                <?php if (in_array($c['status'], ['pending', 'awaiting_payment'], true)): ?>
                    <form class="form inline" method="post" action="<?= e(url($base . '/' . $c['id'] . '/reddet')) ?>"><?= csrf_field() ?>
                        <input name="reason" placeholder="Ret gerekçesi" required maxlength="255" aria-label="Ret gerekçesi"><button class="btn btn-sm">Reddet</button></form>
                <?php endif; ?>
                <?php if ($c['status'] === 'approved' && strtotime((string) $c['ends_at']) > time()): ?>
                    <form class="form inline" method="post" action="<?= e(url($base . '/' . $c['id'] . '/iptal')) ?>" onsubmit="return confirm('Kampanya iptal edilsin mi?')"><?= csrf_field() ?>
                        <input name="refund" value="<?= e(number_format($s->suggestedRefund($c), 2, ',', '')) ?>" inputmode="decimal" aria-label="İade tutarı (TL)" size="8">
                        <input name="reason" placeholder="İptal gerekçesi" required maxlength="255" aria-label="İptal gerekçesi"><button class="btn btn-danger btn-sm">İptal et</button></form>
                    <span class="small muted">Önerilen iade: kullanılmayan günler</span>
                <?php endif; ?>
            </td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="muted">Kayıt yok.</td></tr><?php endif; ?>
    </tbody>
</table></div></section>

<section class="card">
    <h2>Paketler</h2>
    <p class="muted">Kategori paketlerinin fiyatı, aşağıdaki kategori çarpanıyla çarpılır. Fiyat değişikliği yalnızca yeni taleplere uygulanır.</p>
    <form class="form" method="post" action="<?= e(url($base . '/paketler')) ?>"><?= csrf_field() ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Yer</th><th>Ad</th><th>Gün</th><th>Fiyat (TL)</th><th>Satışta</th></tr></thead>
            <tbody>
            <?php foreach ($packages as $i => $pk): ?>
                <tr><td><?= e(Showcase::PLACES[$pk['placement']] ?? $pk['placement']) ?><input type="hidden" name="packages[<?= $i ?>][id]" value="<?= (int) $pk['id'] ?>"></td>
                    <td><input name="packages[<?= $i ?>][name]" value="<?= e($pk['name']) ?>" maxlength="120" aria-label="Paket adı"></td>
                    <td><input name="packages[<?= $i ?>][days]" value="<?= (int) $pk['days'] ?>" inputmode="numeric" size="4" aria-label="Gün"></td>
                    <td><input name="packages[<?= $i ?>][price]" value="<?= e(number_format((float) $pk['price'], 2, ',', '')) ?>" inputmode="decimal" size="9" aria-label="Fiyat"></td>
                    <td><input type="checkbox" name="packages[<?= $i ?>][active]" value="1" <?= $pk['active'] ? 'checked' : '' ?> aria-label="Satışta"></td></tr>
            <?php endforeach; ?>
            <tr><td><select name="new[placement]" aria-label="Yeni paketin yeri"><?php foreach (Showcase::PLACES as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></td>
                <td><input name="new[name]" placeholder="Yeni paket adı" maxlength="120" aria-label="Yeni paket adı"></td>
                <td><input name="new[days]" inputmode="numeric" size="4" aria-label="Yeni paket günü"></td>
                <td><input name="new[price]" inputmode="decimal" size="9" aria-label="Yeni paket fiyatı"></td>
                <td><input type="checkbox" name="new[active]" value="1" checked aria-label="Yeni paket satışta"></td></tr>
            </tbody>
        </table></div>
        <button class="btn btn-primary">Paketleri kaydet</button>
    </form>
</section>

<section class="card">
    <h2>Kategori fiyat çarpanları</h2>
    <p class="muted">Kategori paketi fiyatı × çarpan. Çarpanı olmayan kategori, en yakın üst kategorinin çarpanını kullanır; hiçbirinde yoksa 1. Satırı silmek için 0 yazın.</p>
    <form class="form" method="post" action="<?= e(url($base . '/carpanlar')) ?>"><?= csrf_field() ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Kategori</th><th>Çarpan</th></tr></thead>
            <tbody>
            <?php foreach ($rates as $x): ?>
                <tr><td><?= e($x['path']) ?></td><td><input name="rates[<?= (int) $x['category_id'] ?>]" value="<?= e(number_format((float) $x['multiplier'], 2, ',', '')) ?>" inputmode="decimal" size="6" aria-label="Çarpan"></td></tr>
            <?php endforeach; ?>
            <tr><td><select name="new_category" aria-label="Kategori"><option value="">Kategori ekle</option><?php foreach ($catOptions as $id => $label): ?><option value="<?= (int) $id ?>"><?= e($label) ?></option><?php endforeach; ?></select></td>
                <td><input name="new_multiplier" placeholder="ör. 1,5" inputmode="decimal" size="6" aria-label="Yeni çarpan"></td></tr>
            </tbody>
        </table></div>
        <button class="btn btn-primary">Çarpanları kaydet</button>
    </form>
</section>
