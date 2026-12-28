<?php /** @var array $categories @var array|null $cat @var array $attrs @var string $path @var array|null $edit @var array $counts */
use Sp\Modules\Catalog\Attributes;
$e = $edit ?? ['id' => 0, 'name' => '', 'type' => 'select', 'options' => [], 'unit' => '', 'required' => false, 'variant' => false, 'filterable' => true, 'sort' => 0];
?>
<form class="filters" method="get">
    <select name="kategori" onchange="this.form.submit()"><option value="">Kategori seçin</option>
        <?php foreach ($categories as $id => $l): ?><option value="<?= (int) $id ?>" <?= $cat && (int) $cat['id'] === (int) $id ? 'selected' : '' ?>><?= e($l) ?><?= !empty($counts[$id]) ? ' (' . (int) $counts[$id] . ')' : '' ?></option><?php endforeach; ?>
    </select>
    <button class="btn">Aç</button>
</form>
<p class="help">Bir kategoriye eklenen özellik bütün alt kategorilerine geçer. Ürünler yalnızca en alt kategoriye eklenir; özellikleri ortak olan kategorilere (ör. Giyim) tanımlayın, farklı olanları alt kategoride ekleyin.</p>
<?php if ($cat): ?>
<section class="card">
    <h2><?= e($path) ?></h2>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Özellik</th><th>Tür</th><th>Değerler</th><th>İşaretler</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($attrs as $a): ?>
            <tr><td><strong><?= e($a['name']) ?></strong><?= $a['unit'] !== '' ? ' <span class="muted">(' . e($a['unit']) . ')</span>' : '' ?><?= $a['inherited'] ? '<br><span class="muted small">üst kategoriden geliyor</span>' : '' ?></td>
                <td class="small"><?= e(Attributes::TYPES[$a['type']] ?? $a['type']) ?></td>
                <td class="small"><?= e(implode(', ', array_slice($a['options'], 0, 12))) ?><?= count($a['options']) > 12 ? ' …' : '' ?></td>
                <td class="small"><?= $a['required'] ? 'Zorunlu · ' : '' ?><?= $a['variant'] ? 'Varyant · ' : '' ?><?= $a['filterable'] ? 'Filtrede' : 'Filtrede değil' ?></td>
                <td class="right nowrap"><?php if (!$a['inherited']): ?>
                    <a class="btn btn-sm" href="<?= e(url('/yonetim/kategori-ozellikleri?kategori=' . $cat['id'] . '&duzenle=' . $a['id'])) ?>">Düzenle</a>
                    <form class="inline-form" method="post" action="<?= e(url('/yonetim/kategori-ozellikleri/' . $a['id'] . '/sil')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-ghost" data-confirm="Özellik ve ürünlerdeki değerleri silinsin mi?">Sil</button></form>
                <?php else: ?><a class="small" href="<?= e(url('/yonetim/kategori-ozellikleri?kategori=' . $a['category_id'])) ?>">Üst kategoride düzenle</a><?php endif; ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$attrs): ?><tr><td colspan="5" class="muted">Bu kategoride özellik yok.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</section>
<form class="card form" method="post" action="<?= e(url('/yonetim/kategori-ozellikleri')) ?>"><?= csrf_field() ?>
    <h2><?= $e['id'] ? 'Özelliği düzenle' : 'Özellik ekle' ?></h2>
    <input type="hidden" name="id" value="<?= (int) $e['id'] ?>"><input type="hidden" name="category_id" value="<?= (int) $cat['id'] ?>">
    <div class="grid-2">
        <label>Ad (ör. Renk, Beden, Ekran boyutu)<input name="name" value="<?= e($e['name']) ?>" required maxlength="120"></label>
        <label>Tür<select name="type"><?php foreach (Attributes::TYPES as $k => $l): ?><option value="<?= e($k) ?>" <?= $e['type'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
        <label>Birim (sayıda, ör. inç, GB)<input name="unit" value="<?= e($e['unit']) ?>" maxlength="20"></label>
        <label>Sıra<input name="sort" value="<?= (int) $e['sort'] ?>" inputmode="numeric"></label>
    </div>
    <label>Değerler (listeden seçimli türlerde; her satıra bir değer)<textarea name="options" rows="6"><?= e(implode("\n", $e['options'])) ?></textarea></label>
    <label class="check"><input type="checkbox" name="required" value="1" <?= $e['required'] ? 'checked' : '' ?>> Zorunlu (satıcı boş bırakamaz)</label>
    <label class="check"><input type="checkbox" name="variant" value="1" <?= $e['variant'] ? 'checked' : '' ?>> Varyant oluşturur (renk, beden gibi seçenekler)</label>
    <label class="check"><input type="checkbox" name="filterable" value="1" <?= $e['filterable'] ? 'checked' : '' ?>> Liste sayfasında filtre olarak göster</label>
    <div class="form-actions"><button class="btn btn-primary">Kaydet</button><?php if ($e['id']): ?><a class="btn btn-ghost" href="<?= e(url('/yonetim/kategori-ozellikleri?kategori=' . $cat['id'])) ?>">Vazgeç</a><?php endif; ?></div>
</form>
<?php endif; ?>
