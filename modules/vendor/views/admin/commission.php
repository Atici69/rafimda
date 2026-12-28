<?php /** @var array $rows @var array $categories @var float $default @var bool $onShipping @var int $overrides */
$fmt = fn(float $r) => rtrim(rtrim(number_format($r, 2, ',', ''), '0'), ',');
?>
<form class="card form" method="post" action="<?= e(url('/yonetim/komisyon')) ?>"><?= csrf_field() ?>
    <h2>Genel</h2>
    <div class="grid-2">
        <label>Varsayılan komisyon (%)<input name="default_rate" value="<?= e($fmt($default)) ?>" inputmode="decimal" required></label>
        <label class="check"><input type="checkbox" name="on_shipping" value="1" <?= $onShipping ? 'checked' : '' ?>> Müşterinin ödediği kargo ücretine de komisyon uygula</label>
    </div>
    <p class="help">Oran sırası: ürüne özel oran (ürün düzenleme ekranı, şu an <?= $overrides ?> ürün) › kategori oranı (en yakın alt kategori) › varsayılan oran. Rafımda'nın kendi mağazasından komisyon alınmaz. Davetle gelen satıcıya indirim Ayarlar › Pazaryeri bölümünde.</p>
    <button class="btn btn-primary">Kaydet</button>
</form>
<section class="card">
    <h2>Kategori oranları</h2>
    <form class="inline-form" method="post" action="<?= e(url('/yonetim/komisyon')) ?>"><?= csrf_field() ?>
        <select name="category_id" required><option value="">Kategori seçin</option><?php foreach ($categories as $id => $l): ?><option value="<?= (int) $id ?>"><?= e($l) ?></option><?php endforeach; ?></select>
        <input name="rate" placeholder="Oran %" size="6" inputmode="decimal" required> <button class="btn">Ekle / güncelle</button>
    </form>
    <p class="help">Bir ana kategoriye verilen oran, kendi oranı olmayan bütün alt kategorilerine de geçer.</p>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Kategori</th><th class="right">Oran</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr><td><?= e($r['path']) ?></td><td class="right">%<?= e($fmt((float) $r['rate'])) ?></td>
                <td class="right"><form method="post" action="<?= e(url('/yonetim/komisyon/sil/' . $r['category_id'])) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-ghost">Kaldır</button></form></td></tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="3" class="muted">Kategori oranı yok; bütün ürünlerde %<?= e($fmt($default)) ?> uygulanır.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</section>
<section class="card">
    <h2>Satıcılara kapalı kategoriler</h2>
    <p class="help">Kapalı kategoride (alt kategorileri dahil) satıcılar ürün ekleyemez; var olan satıcı ürünleri vitrinden çekilir. Rafımda'nın kendi mağazası etkilenmez. Örnek: ilaç, silah, canlı hayvan.</p>
    <form class="inline-form" method="post" action="<?= e(url('/yonetim/komisyon/kapali')) ?>"><?= csrf_field() ?>
        <select name="category_id" required><option value="">Kategori seçin</option><?php foreach ($categories as $id => $l): ?><option value="<?= (int) $id ?>"><?= e($l) ?></option><?php endforeach; ?></select>
        <button class="btn btn-danger">Satıcılara kapat</button>
    </form>
    <div class="table-wrap"><table class="table"><tbody>
        <?php foreach ($banned ?? [] as $b): ?><tr><td><?= e($b['path']) ?></td><td class="right"><form method="post" action="<?= e(url('/yonetim/komisyon/kapali/sil/' . $b['id'])) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-ghost">Yeniden aç</button></form></td></tr><?php endforeach; ?>
        <?php if (empty($banned)): ?><tr><td class="muted">Kapalı kategori yok.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>
