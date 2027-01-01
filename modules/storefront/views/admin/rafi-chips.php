<?php /** @var array $chips @var array $kinds @var array $categories */
$row = function (string $name, array $c) use ($kinds, $categories): string {
    ob_start(); ?>
    <tr>
        <td><input name="<?= e($name) ?>[sort]" type="number" value="<?= (int) ($c['sort'] ?? 0) ?>" style="width:5rem" aria-label="Sıra"></td>
        <td><input name="<?= e($name) ?>[label]" value="<?= e((string) ($c['label'] ?? '')) ?>" maxlength="60" aria-label="Soru"></td>
        <td><select name="<?= e($name) ?>[kind]" aria-label="Tür"><?php foreach ($kinds as $k => $l): ?><option value="<?= e($k) ?>"<?= ($c['kind'] ?? '') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></td>
        <td><input name="<?= e($name) ?>[value]" value="<?= e((string) ($c['value'] ?? '')) ?>" maxlength="120" list="rafi-cats" aria-label="Değer" placeholder="Bütçe, kategori no ya da kelime"></td>
        <td><label><input type="checkbox" name="<?= e($name) ?>[active]" value="1"<?= !isset($c['active']) || $c['active'] ? ' checked' : '' ?>> Açık</label></td>
        <td><?php if (isset($c['id'])): ?><label><input type="checkbox" name="<?= e($name) ?>[delete]" value="1"> Sil</label><?php endif; ?></td>
    </tr>
    <?php return (string) ob_get_clean();
}; ?>
<section class="card">
    <div class="card-head"><h2>Hazır sorular</h2><span class="muted">Rafi penceresinde düğme olarak görünür</span></div>
    <p class="small muted">Müşteri bir soruya dokununca Rafi katalogdan, bütün satıcılardan, şu an stokta olan en fazla 6 ürünü gösterir. Ürün yoksa bunu açıkça söyler.
        Küçük sıra numarası önce görünür; en fazla 12 soru gösterilir. Yapay zekâ kullanılmaz.</p>
    <form method="post" action="<?= e(url('/yonetim/rafi')) ?>"><?= csrf_field() ?>
        <datalist id="rafi-cats"><?php foreach ($categories as $id => $n): ?><option value="<?= (int) $id ?>"><?= e($n) ?></option><?php endforeach; ?></datalist>
        <div class="table-wrap"><table class="table"><thead><tr><th>Sıra</th><th>Soru</th><th>Ne gösterir</th><th>Değer</th><th>Durum</th><th></th></tr></thead><tbody>
        <?php foreach ($chips as $c): ?><?= $row('chips[' . (int) $c['id'] . ']', $c) ?><?php endforeach; ?>
        </tbody><tbody><tr><th colspan="6">Yeni soru ekle</th></tr><?= $row('new', ['sort' => (count($chips) + 1) * 10]) ?></tbody></table></div>
        <p class="small muted">Değer: "Bütçeye göre" için en fazla TL (ör. 2000), "Kategori" için listeden kategori, "Kelimeyle arama" için aranacak kelime. Diğer türlerde boş kalır.</p>
        <button class="btn btn-primary">Kaydet</button>
    </form>
</section>
