<?php /** @var array $groups @var string $supportUrl */ ?>
<section class="card">
    <input type="search" placeholder="Konu ara: ör. komisyon, kargo, iade" data-help-search style="width:100%" aria-label="Yardımda ara">
</section>
<?php foreach ($groups as $grp => $items): ?>
<section class="card" data-help-group>
    <h2><?= e($grp) ?></h2>
    <?php foreach ($items as $f): ?><details data-help-item><summary><?= e($f['question']) ?></summary><div><?= clean_html((string) $f['answer']) ?></div></details><?php endforeach; ?>
</section>
<?php endforeach; ?>
<?php if (!$groups): ?><section class="card muted">Henüz yardım konusu yok.</section><?php endif; ?>
<?php if ($wa = setting('vendor.support_whatsapp')): $digits = preg_replace('/\D+/', '', $wa); $digits = str_starts_with($digits, '0') ? '9' . $digits : $digits; ?>
<section class="card"><p>Satıcı destek hattı: <a class="btn" href="https://wa.me/<?= e($digits) ?>" target="_blank" rel="noopener">WhatsApp: <?= e($wa) ?></a></p></section>
<?php endif; ?>
<section class="card"><p>Aradığınızı bulamadıysanız<?php if ($supportUrl !== ''): ?> <a class="btn btn-primary" href="<?= e($supportUrl) ?>">destek talebi açın</a><?php else: ?> Rafımda'ya e-postayla yazın<?php endif; ?>.</p></section>
<script>
(function () {
    var box = document.querySelector('[data-help-search]');
    if (!box) { return; }
    box.addEventListener('input', function () {
        var q = box.value.trim().toLocaleLowerCase('tr-TR');
        document.querySelectorAll('[data-help-group]').forEach(function (g) {
            var shown = 0;
            g.querySelectorAll('[data-help-item]').forEach(function (d) {
                var hit = q === '' || d.textContent.toLocaleLowerCase('tr-TR').indexOf(q) !== -1;
                d.hidden = !hit; if (hit) { shown++; if (q !== '') { d.open = true; } }
            });
            g.hidden = shown === 0;
        });
    });
})();
</script>
