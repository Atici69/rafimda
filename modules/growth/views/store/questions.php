<?php /** @var array $p @var array $questions @var array|null $customer */
$db = app()->db();
$seller = (int) ($p['vendor_id'] ?? 0) && $db->tableExists('vendors') ? (string) $db->value('SELECT name FROM vendors WHERE id = ?', [(int) $p['vendor_id']]) : '';
$seller = $seller !== '' ? $seller : (string) setting('site.name', 'Rafımda'); ?>
<div class="qa">
    <?php if (!$questions): ?><p class="muted">Bu ürünle ilgili sorunuzu satıcıya yazın; cevap e-posta adresinize gelir ve ürün sayfasında yayınlanır.</p><?php endif; ?>
    <?php foreach ($questions as $q): ?>
        <article class="qa-item">
            <p class="qa-q"><b>Soru:</b> <?= nl2br(e($q['question'])) ?> <span class="muted small">· <?= e(mb_substr((string) $q['name'], 0, 1)) ?>***</span></p>
            <p class="qa-a"><b><?= e($seller) ?>:</b> <?= nl2br(e($q['answer'])) ?></p>
            <?php if (!empty($q['id'])): ?><details class="rv-report small"><summary>Bildir</summary>
                <form method="post" action="<?= e(url('/soru/' . $q['id'] . '/bildir')) ?>"><?= csrf_field() ?>
                    <select name="reason" required aria-label="Bildirme sebebi"><option value="">Sebep seçin</option><?php foreach (\Sp\Modules\Growth\Growth::REPORT_REASONS as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select>
                    <button class="btn btn-sm">Gönder</button></form></details><?php endif; ?>
        </article>
    <?php endforeach; ?>
    <form class="rv-form" method="post" action="<?= e(url('/urun/' . $p['id'] . '/soru')) ?>">
        <?= csrf_field() ?>
        <h3>Satıcıya sor</h3>
        <?php if (!$customer): ?>
            <div class="grid-2"><label>Adınız<input name="name" maxlength="80" value="<?= e(old('name')) ?>"></label><label>E-posta (cevap buraya gelir)<input type="email" name="email" required value="<?= e(old('email')) ?>"></label></div>
        <?php endif; ?>
        <label>Sorunuz<textarea name="question" rows="3" minlength="10" maxlength="1000" required placeholder="ör. Kutusunda neler var? Garantisi kaç yıl?"><?= e(old('question')) ?></textarea></label>
        <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">
        <button class="btn btn-primary">Gönder</button>
        <p class="muted small">Cevaplanan sorular, adınızın yalnızca ilk harfiyle ürün sayfasında görünebilir.</p>
    </form>
</div>
