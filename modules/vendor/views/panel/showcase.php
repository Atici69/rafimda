<?php
/** @var bool $enabled @var \Sp\Modules\Vendor\Showcase $s @var array $home @var array $catPackages @var array $cats @var int $catId
 *  @var array $campaigns @var array $balance @var bool $canBuy @var string $bank */
use Sp\Modules\Vendor\Showcase;

$buyForm = function (array $packages, int $categoryId) use ($s, $balance, $canBuy, $bank): void { ?>
    <form class="form" method="post" action="<?= e(url('/satici-paneli/vitrin')) ?>"><?= csrf_field() ?>
        <input type="hidden" name="category_id" value="<?= $categoryId ?>">
        <fieldset><legend>Paket</legend>
            <?php foreach ($packages as $i => $pk): ?>
                <label class="check"><input type="radio" name="package_id" value="<?= (int) $pk['id'] ?>" <?= $i === 0 ? 'checked' : '' ?>>
                    <strong><?= (int) $pk['days'] ?> gün</strong> · <?= e(money($s->priceFor($pk, $categoryId))) ?> <span class="muted small"><?= e($pk['name']) ?></span></label>
            <?php endforeach; ?>
        </fieldset>
        <fieldset><legend>Ödeme</legend>
            <label class="check"><input type="radio" name="pay" value="balance" checked> Satıcı bakiyemden düşülsün <span class="muted small">(ödenebilir bakiye: <?= e(money($balance['available'])) ?>)</span></label>
            <label class="check"><input type="radio" name="pay" value="bank"> Havale / EFT ile ödeyeceğim<?= $bank !== '' ? ' <span class="muted small">' . e($bank) . '</span>' : '' ?></label>
        </fieldset>
        <label class="check"><input type="checkbox" name="accept" value="1" required> Kampanyanın Rafımda onayından sonra başlayacağını, sıra doluysa ilk boş tarihe planlanacağını ve satış garantisi olmadığını okudum.</label>
        <?php if ($canBuy): ?><button class="btn btn-primary">Kampanya talebi gönder</button><?php else: ?><p class="muted">Satın almak için mağaza sahibi ya da muhasebe yetkisi gerekir.</p><?php endif; ?>
    </form>
<?php };
?>
<section class="card">
    <h1>Vitrin ve sponsorluk</h1>
    <p>Ürünlerinizi belirli bir süre boyunca Rafımda ana sayfasında ya da seçtiğiniz kategorinin sayfasında öne çıkarın. Süre boyunca mağazanızdaki <strong>bütün ürünler</strong> sırayla gösterilir; her ziyarette farklı ürünleriniz görünür.</p>
    <?php if (!$enabled): ?><p class="badge badge-warn">Vitrin satışları şu an kapalı.</p><?php endif; ?>
</section>

<section class="card">
    <h2>Ana sayfada gösterilmenin faydaları</h2>
    <ul>
        <li><strong>Daha çok görünürlük:</strong> Ana sayfa, sitenin en çok ziyaret edilen sayfasıdır. Ürünleriniz siteye gelen müşterilerin ilk gördüğü yerde olur.</li>
        <li><strong>Bütün ürünleriniz sırayla:</strong> Bant her açılışta sıradaki ürünlerinizi gösterir; tek bir ürün değil, kataloğunuzun tamamı süre boyunca döner.</li>
        <li><strong>Mağaza tanınırlığı:</strong> Kartlarda mağaza adınız yazar. Müşteri mağazanızı tanır, takip eder, sonraki alışverişte sizi arar.</li>
        <li><strong>Daha çok tıklama ve sipariş fırsatı:</strong> Arama yapmadan gezen müşteriler de ürünlerinizi görür.</li>
        <li><strong>Kategori sponsorluğu:</strong> Belirli bir kategoride satıyorsanız, o kategorinin sayfasının en üstündeki "Sponsorlu ürünler" bandında yer alırsınız; o ürünü arayan müşteriye doğrudan görünürsünüz.</li>
        <li><strong>Ölçülebilir sonuç:</strong> Aşağıda her kampanyanın gösterim, tıklama ve vitrinden gelen sipariş sayısını görürsünüz.</li>
    </ul>
    <p class="muted small">Kartlar "Sponsorlu" etiketiyle gösterilir. Vitrin görünürlük sağlar; satış garantisi değildir. Satış; fiyat, stok, ürün fotoğrafı ve mağaza puanınıza da bağlıdır.</p>
</section>

<section class="card">
    <h2>Ana sayfa vitrini</h2>
    <p class="muted">Ürünleriniz ana sayfadaki "Öne çıkan mağaza ürünleri" bandında gösterilir. Bant birden çok mağaza arasında sırayla paylaşılır.</p>
    <?php if ($home): $buyForm($home, 0); else: ?><p class="muted">Şu an satışta paket yok.</p><?php endif; ?>
</section>

<section class="card">
    <h2>Kategori sponsorluğu</h2>
    <p class="muted">Ürünleriniz seçtiğiniz kategorinin ve alt kategorilerinin sayfasında en üstte gösterilir. Fiyat kategoriye göre değişir.</p>
    <?php if (!$cats): ?>
        <p class="muted">Kategori sponsorluğu için önce bir kategoriye ürün ekleyin.</p>
    <?php else: ?>
        <form class="form inline" method="get" action="<?= e(url('/satici-paneli/vitrin')) ?>">
            <label>Kategori <select name="kategori" onchange="this.form.submit()"><option value="">Seçin</option>
                <?php foreach ($cats as $id => $label): ?><option value="<?= (int) $id ?>" <?= $id === $catId ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
            </select></label>
            <noscript><button class="btn">Fiyatları göster</button></noscript>
        </form>
        <?php if ($catId && $catPackages): $buyForm($catPackages, $catId); elseif ($catId): ?><p class="muted">Şu an satışta kategori paketi yok.</p><?php endif; ?>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Kampanyalarım</h2>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Paket</th><th>Yer</th><th>Durum</th><th>Tarih</th><th>Gösterim</th><th>Tıklama</th><th>Sipariş</th><th>Ücret</th></tr></thead>
        <tbody>
        <?php foreach ($campaigns as $c): ?>
            <tr><td><?= (int) $c['days'] ?> gün · <?= e($c['package_name']) ?></td><td><?= e($s->placeLabel($c)) ?></td>
                <td><span class="badge <?= in_array($c['status'], ['pending', 'awaiting_payment'], true) ? 'badge-warn' : '' ?>"><?= e(Showcase::STATUSES[$c['status']] ?? $c['status']) ?></span><?= $c['note'] !== '' ? '<br><span class="small muted">' . e($c['note']) . '</span>' : '' ?></td>
                <td class="small"><?= $c['starts_at'] ? e(date('d.m.Y H:i', strtotime((string) $c['starts_at'])) . ' – ' . date('d.m.Y H:i', strtotime((string) $c['ends_at']))) : '—' ?></td>
                <td><?= (int) $c['impressions'] ?></td><td><?= (int) $c['clicks'] ?><?= (int) $c['impressions'] ? ' <span class="small muted">(%' . e(number_format(100 * (int) $c['clicks'] / (int) $c['impressions'], 1, ',', '.')) . ')</span>' : '' ?></td>
                <td><?= (int) $c['sales_count'] ?><?= (float) $c['sales_amount'] > 0 ? ' <span class="small muted">' . e(money((float) $c['sales_amount'])) . '</span>' : '' ?></td>
                <td><?= e(money((float) $c['price'])) ?><?= (float) $c['refunded'] > 0 ? '<br><span class="small muted">İade: ' . e(money((float) $c['refunded'])) . '</span>' : '' ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$campaigns): ?><tr><td colspan="8" class="muted">Henüz kampanyanız yok.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <p class="muted small">Gösterim: ürün kartınızın gösterilme sayısı. Tıklama: vitrinden ürününüze gelen ziyaret (aynı ziyaretçi bir kez sayılır). Sipariş: vitrinden tıklanıp 7 gün içinde sipariş edilen adet.</p>
</section>
