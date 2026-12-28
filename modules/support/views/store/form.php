<?php /** @var string $title @var string $canonical @var array|null $customer @var array|null $order @var array $categories @var array $old @var string $error */
$this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'description' => 'Sipariş, kargo, iade ve ödeme konularında destek talebi açın.']);
$v = fn(string $k) => is_scalar($old[$k] ?? null) ? (string) $old[$k] : ''; ?>
<div class="container shop-page narrow">
    <h1>Yardım ve destek</h1>
    <p class="muted">Önce <a href="<?= e(url('/sss')) ?>">sık sorulan sorulara</a> bakabilirsiniz. Talebinize en geç <?= \Sp\Modules\Support\Support::slaHours() ?> saat içinde e-postayla yanıt veriyoruz.</p>
    <?php if ($error !== ''): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <form class="box form" method="post" action="<?= e(url('/destek')) ?>" enctype="multipart/form-data"><?= csrf_field() ?>
        <?php if ($order): ?><input type="hidden" name="order_token" value="<?= e($order['track_token']) ?>"><p>Sipariş: <strong><?= e($order['number']) ?></strong></p><?php endif; ?>
        <?php if (!$customer): ?>
            <div class="grid-2"><label>Adınız soyadınız<input name="name" required maxlength="120" value="<?= e($v('name') ?: (string) ($order['customer_name'] ?? '')) ?>"></label>
                <label>E-posta<input type="email" name="email" required maxlength="190" value="<?= e($v('email') ?: (string) ($order['email'] ?? '')) ?>"></label></div>
        <?php endif; ?>
        <?php if (!$order): ?><label>Sipariş numarası (varsa)<input name="order_number" maxlength="40" value="<?= e($v('order_number')) ?>"></label><?php endif; ?>
        <label>Konu<select name="category" required><option value="">Seçin</option><?php foreach ($categories as $k => $l): ?><option value="<?= e($k) ?>" <?= $v('category') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
        <label>Başlık<input name="subject" required maxlength="190" value="<?= e($v('subject')) ?>"></label>
        <label>Açıklama<textarea name="body" rows="5" required minlength="10" maxlength="5000"><?= e($v('body')) ?></textarea></label>
        <label>Ekran görüntüsü ya da belge (isteğe bağlı, en çok 3, JPG/PNG/PDF)<input type="file" name="files[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf"></label>
        <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">
        <button class="btn btn-primary">Talebi gönder</button>
        <p class="muted small">Bilgileriniz yalnızca talebinizi yanıtlamak için kullanılır. Kart numarası, şifre gibi bilgileri yazmayın.</p>
    </form>
</div>
