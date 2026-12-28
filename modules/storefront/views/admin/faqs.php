<?php /** @var array $faqs @var string $audience */ $audience = $audience ?? 'buyer'; ?>
<div class="tabs"><?php foreach (['buyer' => 'Alıcı yardımı', 'seller' => 'Satıcı yardımı'] as $k => $l): ?><a href="<?= e(url('/yonetim/sayfalar/sss?kitle=' . $k)) ?>" class="<?= $audience === $k ? 'is-on' : '' ?>"><?= e($l) ?></a><?php endforeach; ?></div>
<form class="form" method="post" action="<?= e(url('/yonetim/sayfalar/sss')) ?>">
    <?= csrf_field() ?>
    <p class="muted">Alıcı soruları <a href="<?= e(url('/yardim')) ?>" target="_blank" rel="noopener">yardım merkezinde</a>, satıcı soruları satıcı panelinde görünür. Metinde {komisyon} ve {hakedis_gun} yazarsanız güncel ayarla dolar. Soruyu silmek için soru alanını boşaltıp kaydedin.</p>
    <?php foreach (array_merge($faqs, [['id' => 'new', 'audience' => $audience, 'grp' => $audience === 'seller' ? 'Başvuru ve mağaza' : 'Siparişler', 'question' => '', 'answer' => '', 'sort' => 99, 'active' => 1]]) as $f): ?>
        <section class="card">
            <?php if ($f['id'] === 'new'): ?><h2>Yeni soru</h2><?php endif; ?>
            <div class="grid-4">
                <label>Grup<input name="faqs[<?= e((string) $f['id']) ?>][grp]" value="<?= e($f['grp']) ?>"></label>
                <label style="grid-column:span 2">Soru<input name="faqs[<?= e((string) $f['id']) ?>][question]" value="<?= e($f['question']) ?>"></label>
                <label>Sıra<input name="faqs[<?= e((string) $f['id']) ?>][sort]" value="<?= (int) $f['sort'] ?>"></label>
            </div>
            <input type="hidden" name="faqs[<?= e((string) $f['id']) ?>][audience]" value="<?= e((string) ($f['audience'] ?? $audience)) ?>">
            <label>Cevap<textarea name="faqs[<?= e((string) $f['id']) ?>][answer]" rows="3"><?= e($f['answer']) ?></textarea></label>
            <label class="check"><input type="checkbox" name="faqs[<?= e((string) $f['id']) ?>][active]" value="1" <?= $f['active'] ? 'checked' : '' ?>> Yayında</label>
        </section>
    <?php endforeach; ?>
    <div class="form-actions sticky"><button class="btn btn-primary">Kaydet</button></div>
</form>
