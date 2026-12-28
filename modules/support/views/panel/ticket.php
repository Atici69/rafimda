<?php /** @var array $t @var array $messages */ use Sp\Modules\Support\Support; ?>
<p><strong><?= e($t['subject']) ?></strong> · <?= e(Support::SELLER_CATEGORIES[$t['category']] ?? '') ?> · <span class="badge"><?= e(Support::STATUSES[$t['status']] ?? $t['status']) ?></span></p>
<?= $this->insert('support::thread', ['messages' => $messages, 'base' => '/satici-paneli/destek/' . $t['id'], 'staff' => false]) ?>
<section class="card"><form class="form" method="post" action="<?= e(url('/satici-paneli/destek/' . $t['id'])) ?>" enctype="multipart/form-data"><?= csrf_field() ?>
    <label>Mesajınız<textarea name="body" rows="4" required maxlength="5000"></textarea></label>
    <label>Ek (isteğe bağlı)<input type="file" name="files[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf"></label>
    <div class="form-actions"><button class="btn btn-primary">Gönder</button></div>
</form></section>
