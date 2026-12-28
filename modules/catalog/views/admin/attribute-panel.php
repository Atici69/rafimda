<?php /** @var array|null $p @var string $fields */ ?>
<section class="card" id="attr-panel" data-endpoint="<?= e(url('/yonetim/kategori-ozellikleri/alanlar')) ?>" data-product="<?= (int) ($p['id'] ?? 0) ?>">
    <h2>Kategori özellikleri</h2>
    <p class="help">Özellikler ana kategoriye göre gelir; kategoriyi değiştirince yenilenir. Değerler ürün sayfasındaki teknik özelliklere ve liste filtrelerine yazılır.</p>
    <div data-attr-fields><?= $fields ?></div>
</section>
<script>
(function () {
    var panel = document.getElementById('attr-panel');
    var sel = panel && panel.closest('form') ? panel.closest('form').querySelector('select[name="category_id"]') : null;
    if (!sel) { return; }
    sel.addEventListener('change', function () {
        fetch(panel.dataset.endpoint + '/' + encodeURIComponent(sel.value) + '?urun=' + panel.dataset.product, {credentials: 'same-origin'})
            .then(function (r) { return r.ok ? r.text() : ''; })
            .then(function (html) { panel.querySelector('[data-attr-fields]').innerHTML = html; });
    });
})();
</script>
