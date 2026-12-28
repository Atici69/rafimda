<?php /** @var array $attrs @var array $values özellik id => değerler */ ?>
<input type="hidden" name="attr_present" value="1">
<?php if (!$attrs): ?><p class="muted small">Bu kategori için tanımlı özellik yok.</p><?php endif; ?>
<div class="grid-2 attr-fields">
<?php foreach ($attrs as $a): $id = (int) $a['id']; $cur = $values[$id] ?? []; $label = e($a['name']) . ($a['unit'] !== '' ? ' (' . e($a['unit']) . ')' : '') . ($a['required'] ? ' *' : '') . ($a['variant'] ? ' <span class="muted small">(varyant: birden çok değer için aşağıdaki Varyantlar bölümünü kullanın)</span>' : '');
    if ($a['variant']) { $a['required'] = false; } // varyant seçeneği olarak da girilebildiği için tarayıcı zorlamaz; sunucu denetler ?>
    <?php if ($a['type'] === 'select'): ?>
        <label><?= $label ?><select name="attr[<?= $id ?>]" <?= $a['required'] ? 'required' : '' ?>><option value="">Seçin</option>
            <?php foreach ($a['options'] as $o): ?><option value="<?= e($o) ?>" <?= in_array($o, $cur, true) ? 'selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select></label>
    <?php elseif ($a['type'] === 'multiselect'): ?>
        <fieldset class="attr-multi"><legend><?= $label ?></legend>
            <?php foreach ($a['options'] as $o): ?><label class="check"><input type="checkbox" name="attr[<?= $id ?>][]" value="<?= e($o) ?>" <?= in_array($o, $cur, true) ? 'checked' : '' ?>> <?= e($o) ?></label><?php endforeach; ?></fieldset>
    <?php else: ?>
        <label><?= $label ?><input name="attr[<?= $id ?>]" value="<?= e($cur[0] ?? '') ?>" <?= $a['type'] === 'number' ? 'inputmode="decimal"' : '' ?> maxlength="190" <?= $a['required'] ? 'required' : '' ?>></label>
    <?php endif; ?>
<?php endforeach; ?>
</div>
