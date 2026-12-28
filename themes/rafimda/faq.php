<?php
/** @var \Sp\Modules\Storefront\Storefront $store @var string $supportUrl */
$this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'description' => 'Sipariş, kargo, iade, ödeme ve hesabınızla ilgili sorularınızın cevapları.']);
$groups = $store->faqs('buyer');
$ld = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => []];
foreach ($groups as $items) {
    foreach ($items as $f) {
        $ld['mainEntity'][] = ['@type' => 'Question', 'name' => (string) $f['question'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => trim(strip_tags((string) $f['answer']))]];
    }
}
?>
<?php if ($ld['mainEntity']): $this->start('head') ?><script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script><?php $this->stop(); endif; ?>
<div class="container">
    <?= $this->insert('partials/crumbs', ['breadcrumbs' => [['label' => 'Yardım merkezi', 'url' => $canonical]]]) ?>
    <div class="page-box help" style="max-width:980px">
        <h1>Yardım merkezi</h1>
        <label class="help-search"><span class="sr-only">Yardımda ara</span>
            <input type="search" placeholder="Sorunuzu yazın: ör. iade, kargo, fatura" data-help-search autocomplete="off"></label>
        <nav class="chip-row" aria-label="Konular"><?php foreach (array_keys($groups) as $i => $grp): ?><a class="chip" href="#konu-<?= $i ?>"><?= e($grp) ?></a><?php endforeach; ?></nav>
        <div class="faq" style="grid-template-columns:1fr" data-help-list>
            <?php $i = 0; foreach ($groups as $grp => $items): ?>
                <div id="konu-<?= $i++ ?>" data-help-group><h2 style="margin-top:16px;font-size:1.15rem"><?= e($grp) ?></h2>
                    <?php foreach ($items as $f): ?><details data-help-item><summary><?= e($f['question']) ?></summary><div><?= clean_html((string) $f['answer']) ?></div></details><?php endforeach; ?>
                </div>
            <?php endforeach; ?>
            <p class="muted" data-help-empty hidden>Aramanızla eşleşen soru bulunamadı.</p>
        </div>
        <section class="box" style="margin-top:20px">
            <h2 style="font-size:1.1rem">Aradığınızı bulamadınız mı?</h2>
            <p><?php if ($supportUrl !== ''): ?><a class="btn btn-primary" href="<?= e($supportUrl) ?>">Destek talebi açın</a> <?php endif; ?><a class="btn" href="<?= e(url('/siparis-takip')) ?>">Siparişimi takip et</a></p>
            <?php if ($ph = setting('site.phone')): ?><p class="small">Müşteri hizmetleri: <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $ph)) ?>"><?= e($ph) ?></a></p><?php endif; ?>
            <p class="small muted">Satıcı mısınız? Satıcı yardım konuları <a href="<?= e(url('/satici-paneli/yardim')) ?>">satıcı panelinizde</a>.</p>
        </section>
    </div>
</div>
<script>
(function () {
    var box = document.querySelector('[data-help-search]');
    if (!box) { return; }
    var norm = function (s) { return s.toLocaleLowerCase('tr-TR'); };
    box.addEventListener('input', function () {
        var q = norm(box.value.trim()), any = false;
        document.querySelectorAll('[data-help-group]').forEach(function (g) {
            var shown = 0;
            g.querySelectorAll('[data-help-item]').forEach(function (d) {
                var hit = q === '' || norm(d.textContent).indexOf(q) !== -1;
                d.hidden = !hit;
                if (hit) { shown++; if (q !== '') { d.open = true; } } else { d.open = false; }
            });
            g.hidden = shown === 0;
            any = any || shown > 0;
        });
        document.querySelector('[data-help-empty]').hidden = any;
    });
})();
</script>
