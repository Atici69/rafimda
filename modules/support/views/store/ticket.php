<?php /** @var string $title @var array $t @var array $messages @var string $base */
use Sp\Modules\Support\Support;
$this->extend('layout', ['title' => $title, 'canonical' => url('/destek'), 'noindex' => true, 'description' => '']); ?>
<div class="container shop-page narrow">
    <h1>Destek talebi <?= e($t['number']) ?></h1>
    <p><strong><?= e($t['subject']) ?></strong> · <?= e(Support::CUSTOMER_CATEGORIES[$t['category']] ?? '') ?> · <span class="badge"><?= e(Support::STATUSES[$t['status']] ?? $t['status']) ?></span></p>
    <p class="muted small">Bu sayfanın adresi gizlidir; başkasıyla paylaşmayın.</p>
    <?= $this->insert('support::thread', ['messages' => $messages, 'base' => $base, 'staff' => false]) ?>
    <form class="box form" method="post" action="<?= e(url($base)) ?>" enctype="multipart/form-data"><?= csrf_field() ?>
        <label>Mesajınız<textarea name="body" rows="4" required maxlength="5000"></textarea></label>
        <label>Ek (isteğe bağlı)<input type="file" name="files[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf"></label>
        <button class="btn btn-primary">Gönder</button>
    </form>
</div>
