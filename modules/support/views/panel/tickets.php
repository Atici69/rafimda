<?php /** @var array $rows @var array $categories */ use Sp\Modules\Support\Support; ?>
<section class="card"><h2>Yeni destek talebi</h2>
    <form class="form" method="post" action="<?= e(url('/satici-paneli/destek')) ?>" enctype="multipart/form-data"><?= csrf_field() ?>
        <div class="grid-2"><label>Konu<select name="category" required><option value="">Seçin</option><?php foreach ($categories as $k => $l): ?><option value="<?= e($k) ?>" <?= old('category') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
            <label>Başlık<input name="subject" required maxlength="190" value="<?= e(old('subject')) ?>"></label></div>
        <label>Açıklama<textarea name="body" rows="4" required minlength="10" maxlength="5000"><?= e(old('body')) ?></textarea></label>
        <label>Ek (isteğe bağlı, en çok 3)<input type="file" name="files[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf"></label>
        <div class="form-actions"><button class="btn btn-primary">Gönder</button></div>
    </form>
</section>
<section class="card"><h2>Taleplerim</h2><div class="table-wrap"><table class="table"><thead><tr><th>No</th><th>Başlık</th><th>Konu</th><th>Durum</th><th>Son hareket</th></tr></thead><tbody>
<?php foreach ($rows as $t): ?><tr><td><a href="<?= e(url('/satici-paneli/destek/' . $t['id'])) ?>"><strong><?= e($t['number']) ?></strong></a></td><td><?= e($t['subject']) ?></td>
    <td class="small"><?= e(Support::SELLER_CATEGORIES[$t['category']] ?? '') ?></td><td><?= e(Support::STATUSES[$t['status']] ?? $t['status']) ?></td>
    <td class="small"><?= $t['last_message_at'] ? e(date('d.m.Y H:i', strtotime((string) $t['last_message_at']))) : '' ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="5" class="muted">Henüz talebiniz yok.</td></tr><?php endif; ?>
</tbody></table></div></section>
