<?php /** @var array $feeds @var int $count @var bool $markup */
use Sp\Modules\Feeds\OutFeed;
$pct = fn($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ',');
$fields = function (?array $f) use ($pct) { ?>
    <div class="grid-3">
        <label>Hangi site için<input name="name" value="<?= e($f['name'] ?? '') ?>" maxlength="120" placeholder="Kendi sitem"></label>
        <label>Biçim<select name="format"><?php foreach (OutFeed::FORMATS as $k => $l): ?><option value="<?= $k ?>" <?= ($f['format'] ?? 'xml') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
        <label>Fiyata yüzde ekle<input name="percent" value="<?= e($pct($f['percent'] ?? 0)) ?>" inputmode="decimal"></label>
    </div>
    <label class="check"><input type="checkbox" name="only_stock" value="1" <?= !empty($f['only_stock']) ? 'checked' : '' ?>> Yalnızca stokta olan ürünler</label>
<?php }; ?>
<?= $this->insert('feeds::panel/tabs', ['on' => 'out']) ?>
<?php if ($markup && array_filter($feeds, fn($f) => (float) $f['percent'] !== 0.0)): ?><div class="alert alert-warning">Hem Rafımda'ya gelirken hem sitenize giderken fiyata yüzde ekliyorsunuz. Siteniz buradan çektiği ürünü geri gönderirse fiyat her turda artar.</div><?php endif; ?>
<?php foreach ($feeds as $f): $u = OutFeed::url($f); ?>
<section class="card">
    <div class="card-head"><h2><?= e($f['name']) ?></h2><span class="badge"><?= e(OutFeed::FORMATS[$f['format']] ?? '') ?></span></div>
    <div class="fd-link"><input readonly value="<?= e($u) ?>" aria-label="Bağlantı"><button class="btn btn-primary" type="button" data-copy>Kopyala</button></div>
    <p class="muted small"><?= $f['last_hit_at'] ? 'Siteniz en son ' . e(ago($f['last_hit_at'])) . ' çekti (toplam ' . (int) $f['hits'] . ' kez).' : 'Henüz çekilmedi.' ?> <a href="<?= e($u) ?>" target="_blank" rel="noopener">Dosyayı aç</a></p>
    <details><summary class="btn">Ayarlar</summary>
        <form class="form" method="post" action="<?= e(url('/satici-paneli/aktarim/siteme-cek/' . $f['id'])) ?>"><?= csrf_field() ?><?php $fields($f); ?><button class="btn btn-primary">Kaydet</button></form>
        <div class="toolbar" style="margin:14px 0 0">
            <form method="post" action="<?= e(url('/satici-paneli/aktarim/siteme-cek/' . $f['id'] . '/yenile')) ?>"><?= csrf_field() ?><button class="btn" data-confirm="Eski bağlantı hemen kapanır, sitenizdeki bağlantıyı da değiştirmeniz gerekir. Devam edilsin mi?">Bağlantıyı değiştir</button></form>
            <form method="post" action="<?= e(url('/satici-paneli/aktarim/siteme-cek/' . $f['id'] . '/sil')) ?>"><?= csrf_field() ?><button class="btn btn-danger" data-confirm="Bağlantı silinsin mi? Siteniz artık buradan ürün çekemez.">Sil</button></form></div>
    </details>
</section>
<?php endforeach; ?>
<section class="card"><h2><?= $feeds ? 'Yeni bağlantı' : 'Ürünlerinizi kendi sitenize çekin' ?></h2>
    <?php if (!$feeds): ?><p>Yayındaki <?= $count ?> ürününüz için size özel bir bağlantı oluşturun. Siteniz bu bağlantıdan ürünleri, fiyatı ve stoğu alır.</p><?php endif; ?>
    <form class="form" method="post" action="<?= e(url('/satici-paneli/aktarim/siteme-cek')) ?>"><?= csrf_field() ?><?php $fields(null); ?><button class="btn btn-primary">Bağlantı oluştur</button></form>
</section>
<section class="card"><h2>Sitenize nasıl eklenir</h2>
    <ol class="fd-steps"><li>Bağlantıyı kopyalayın.</li><li>Sitenizin yönetim panelinde "XML ile ürün aktarma" ya da "XML entegrasyonu" bölümünü açın.</li><li>Bağlantıyı yapıştırın, ürün ve kategori eşleştirmesini onaylayın.</li><li>Güncelleme sıklığını seçin. Dosya en fazla 15 dakikada bir yenilenir.</li></ol>
    <p class="muted small" style="margin-bottom:0">Bağlantı size özeldir, paylaşmayın. Yalnızca yayındaki ürünleriniz yer alır.</p></section>
