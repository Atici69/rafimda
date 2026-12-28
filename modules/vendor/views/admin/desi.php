<?php /** @var array $table @var float $extra @var float $flat */
$rows = $table ?: [['max' => 1, 'price' => ''], ['max' => 3, 'price' => ''], ['max' => 5, 'price' => ''], ['max' => 10, 'price' => ''], ['max' => 20, 'price' => ''], ['max' => 30, 'price' => '']];
for ($i = count($rows); $i < count($rows) + 4; $i++) { $extraRows[] = ['max' => '', 'price' => '']; }
$rows = array_merge($rows, $extraRows); ?>
<p class="muted">Rafımda'nın kargo anlaşmasındaki fiyatları girin. Her satıcı paketinin desisi, ürünlerin desi değeri × adet olarak toplanır; bedel bu tablodan bulunup satıcının bakiyesinden düşülür. Tablo boşsa paket başına sabit bedel (şu an <?= e(money($flat)) ?>) kullanılır. Değişiklik yeni siparişlerden itibaren geçerlidir.</p>
<form class="card form" method="post" action="<?= e(url('/yonetim/desi-tablosu')) ?>"><?= csrf_field() ?>
    <table class="table"><thead><tr><th>Bu desiye kadar</th><th>Kargo bedeli (TL, KDV dahil)</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?>
        <tr><td><input name="max[]" inputmode="decimal" value="<?= e((string) $r['max']) ?>"></td><td><input name="price[]" inputmode="decimal" value="<?= e((string) $r['price']) ?>"></td></tr>
    <?php endforeach; ?>
    </tbody></table>
    <label>Son satırı aşan her desi için ek bedel (TL)<input name="extra" inputmode="decimal" value="<?= e((string) $extra) ?>"></label>
    <p class="muted small">Boş bıraktığınız satırlar silinir. Desi 1'in altındaki paketler 1 desi sayılır.</p>
    <div class="form-actions"><button class="btn btn-primary">Kaydet</button></div>
</form>
