<?php
/**
 * Kategori / marka / arama / tüm ürünler listesi.
 * @var \Sp\Modules\Storefront\Storefront $store @var array $rows @var int $total @var int $page @var int $pages
 * @var string $heading @var array $brandFacet @var array $selectedBrands @var string $sort @var array $query
 */
require_once __DIR__ . '/icons.php';
use Sp\Modules\Catalog\Catalog;

$this->extend('layout', ['title' => $title, 'description' => $description, 'canonical' => $canonical, 'noindex' => $noindex ?? false, 'query' => $query]);
$q = fn(string $k) => is_scalar($query[$k] ?? null) ? (string) $query[$k] : '';
$sorts = ['onerilen' => 'Önerilen', 'cok-satan' => 'Çok satanlar', 'yeni' => 'En yeniler', 'ucuz' => 'Fiyat: artan', 'pahali' => 'Fiyat: azalan'];
$pageUrl = function (int $n) use ($query) {
    $qq = $query;
    $qq['sayfa'] = $n;
    if ($n === 1) {
        unset($qq['sayfa']);
    }
    return '?' . http_build_query($qq);
};
?>
<div class="container">
    <?= $this->insert('partials/crumbs', ['breadcrumbs' => $breadcrumbs]) ?>
    <?= $bandHtml ?? '' /* mağaza sayfasının üst bandı (modül kaçışlar) */ ?>
    <div class="listing">
        <form class="filters" id="filters" method="get">
            <?php if ($q('q') !== ''): ?><input type="hidden" name="q" value="<?= e($q('q')) ?>"><?php endif; ?>
            <?php if ($q('bolum') !== ''): ?><input type="hidden" name="bolum" value="<?= e($q('bolum')) ?>"><?php endif; ?>
            <div style="display:flex;justify-content:space-between;align-items:center"><h3>Filtrele</h3><button class="btn btn-ghost filter-toggle" type="button" data-open="#filters" aria-label="Kapat"><?= ic('close') ?></button></div>
            <?php if ($brandFacet && empty($brand)): ?>
                <section class="facet-brand"><h3>Marka</h3>
                    <?php if (count($brandFacet) > 8): ?><input type="search" class="facet-search" placeholder="Marka ara" aria-label="Marka ara" data-facet-search><?php endif; ?>
                    <div class="facet-list">
                    <?php foreach ($brandFacet as $b): ?><label data-facet-item="<?= e(tr_lower((string) $b['name'])) ?>"><input type="checkbox" name="marka[]" value="<?= (int) $b['id'] ?>" <?= in_array((int) $b['id'], $selectedBrands, true) ? 'checked' : '' ?>> <?= e($b['name']) ?><?= !empty($b['n']) ? ' <span class="muted">(' . (int) $b['n'] . ')</span>' : '' ?></label><?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
            <?= implode('', $extraFacets ?? []) /* modüllerin kendi kaçışladığı filtre bölümleri (ör. satıcı, hızlı kargo) */ ?>
            <?php foreach ($attrFacets ?? [] as $fc): $a = $fc['attribute']; $sel = (array) ($query['oz'][$a['slug']] ?? []); ?>
                <section class="facet-attr"><h3><?= e($a['name']) ?><?= $a['unit'] !== '' ? ' (' . e($a['unit']) . ')' : '' ?></h3>
                    <?php foreach (array_slice($fc['values'], 0, 40) as $fv): ?><label><input type="checkbox" name="oz[<?= e($a['slug']) ?>][]" value="<?= e($fv['slug']) ?>" <?= in_array($fv['slug'], $sel, true) ? 'checked' : '' ?>> <?= e($fv['value']) ?> <span class="muted">(<?= (int) $fv['count'] ?>)</span></label><?php endforeach; ?>
                </section>
            <?php endforeach; ?>
            <section><h3>Fiyat (TL)</h3>
                <?php if (!empty($pricePresets)): ?>
                    <div class="price-presets"><?php foreach ($pricePresets as $pr): $pq = array_diff_key($query, ['min' => 1, 'max' => 1, 'sayfa' => 1]) + array_filter(['min' => $pr['min'] ?: null, 'max' => $pr['max'] ?: null]); ?>
                        <a href="?<?= e(http_build_query($pq)) ?>" class="<?= $q('min') === (string) ($pr['min'] ?: '') && $q('max') === (string) ($pr['max'] ?: '') ? 'is-on' : '' ?>"><?= $pr['max'] ? e(number_format($pr['min'], 0, ',', '.') . ' – ' . number_format($pr['max'], 0, ',', '.') . ' TL') : e(number_format($pr['min'], 0, ',', '.') . ' TL ve üzeri') ?></a>
                    <?php endforeach; ?></div>
                <?php endif; ?>
                <div class="range"><input name="min" value="<?= e($q('min')) ?>" placeholder="En az" inputmode="numeric" aria-label="En az fiyat"><input name="max" value="<?= e($q('max')) ?>" placeholder="En çok" inputmode="numeric" aria-label="En çok fiyat"></div>
            </section>
            <section><h3>Ürün puanı</h3>
                <?php foreach (['4.5' => '4,5 yıldız ve üstü', '4' => '4 yıldız ve üstü', '3' => '3 yıldız ve üstü'] as $k => $l): ?><label><input type="radio" name="puan" value="<?= $k ?>" <?= $q('puan') === $k ? 'checked' : '' ?>> <?= e($l) ?></label><?php endforeach; ?>
                <?php if ($q('puan') !== ''): ?><label><input type="radio" name="puan" value=""> Hepsi</label><?php endif; ?>
            </section>
            <section><h3>Durum</h3>
                <?php if (($freeShippingLimit ?? 0) > 0): ?><label><input type="checkbox" name="kargo" value="bedava" <?= $q('kargo') === 'bedava' ? 'checked' : '' ?>> Kargo bedava</label><?php endif; ?>
                <label><input type="checkbox" name="stok" value="1" <?= $q('stok') === '1' ? 'checked' : '' ?>> Yalnızca stoktakiler</label>
                <?php if (empty($intro)): /* ikinci el sayfasında kondisyon zaten sabit */ ?>
                    <?php foreach (Catalog::CONDITIONS as $k => $l): ?><label><input type="radio" name="kondisyon" value="<?= e($k) ?>" <?= $q('kondisyon') === $k ? 'checked' : '' ?>> <?= e($l) ?></label><?php endforeach; ?>
                    <label><input type="radio" name="kondisyon" value="" <?= $q('kondisyon') === '' ? 'checked' : '' ?>> Hepsi</label>
                <?php endif; ?>
            </section>
            <input type="hidden" name="sirala" value="<?= e($sort) ?>">
            <button class="btn btn-primary btn-block" type="submit">Uygula</button>
            <?php $keep = array_filter(['q' => $q('q'), 'bolum' => $q('bolum')], fn($v) => $v !== ''); ?>
            <?php if (array_diff_key($query, ['q' => 1, 'bolum' => 1])): ?><a class="btn btn-ghost btn-block" href="?<?= e(http_build_query($keep)) ?>">Filtreleri temizle</a><?php endif; ?>
        </form>

        <div>
            <?php if (!empty($search_note)): ?>
                <p class="search-note">“<?= e($search_note['original']) ?>” için sonuç bulunamadı. “<?= e($search_note['corrected']) ?>” sonuçlarını gösteriyoruz.
                    <a href="<?= e(url('/ara?q=' . rawurlencode($search_note['original']) . '&tam=1')) ?>">Yazdığım gibi ara</a></p>
            <?php endif; ?>
            <div class="list-head">
                <div><h1><?= e($heading) ?></h1><span class="count"><?= number_format($total, 0, ',', '.') ?> ürün</span></div>
                <div style="display:flex;gap:8px">
                    <button class="btn btn-light filter-toggle" type="button" data-open="#filters"><?= ic('filter', 18) ?> Filtrele</button>
                    <form method="get" id="sort-form">
                        <?php /* iç içe filtreler (oz[renk][]) dahil bütün parametreler gizli alan olarak taşınır */
                        $keepSort = array_diff_key($query, ['sirala' => 1, 'sayfa' => 1]);
                        foreach (array_filter(explode('&', http_build_query($keepSort))) as $pair): [$hk, $hv] = array_pad(explode('=', $pair, 2), 2, ''); ?>
                            <input type="hidden" name="<?= e(urldecode($hk)) ?>" value="<?= e(urldecode($hv)) ?>">
                        <?php endforeach; ?>
                        <label class="sr-only" for="sirala">Sırala</label>
                        <select id="sirala" name="sirala" onchange="this.form.submit()">
                            <?php foreach ($sorts as $k => $l): ?><option value="<?= e($k) ?>" <?= $sort === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                        </select>
                    </form>
                </div>
            </div>
            <?php if (!empty($filterChips)): ?>
                <div class="filter-chips" aria-label="Seçili filtreler"><?php foreach ($filterChips as $fc): ?><a href="<?= e($fc['url']) ?>" title="Filtreyi kaldır"><?= e($fc['label']) ?> <span aria-hidden="true">×</span><span class="sr-only"> filtresini kaldır</span></a><?php endforeach; ?></div>
            <?php endif; ?>
            <?php if (!empty($intro)): ?><p class="muted" style="margin-top:-6px"><?= e($intro) ?></p><?php endif; ?>
            <?= $topHtml ?? '' /* modülün kendi kaçışladığı ek bilgi (ör. mağaza sayfasında satıcı bilgileri) */ ?>
            <?php if (!empty($lead)): ?><p class="muted" style="margin-top:-6px"><?= e($lead) ?></p><?php endif; ?>
            <?php if (!empty($chips)): ?>
                <div class="subcats chips"><?php foreach ($chips as $ch): ?><a href="<?= e($ch['url']) ?>" class="<?= $ch['active'] ? 'is-on' : '' ?>" <?= $ch['active'] ? 'aria-current="page"' : '' ?>><?= e($ch['label']) ?></a><?php endforeach; ?></div>
            <?php endif; ?>
            <?php if (!empty($subcategories)): ?>
                <?php
                // "Erkek Ayakkabı Spor Ayakkabı" gibi adlarda üst kategorinin adı tekrar yazılmaz
                $short = function (array $sc) use ($heading): string {
                    $n = (string) $sc['name'];
                    $s = trim((string) preg_replace('/\s*' . preg_quote((string) $heading, '/') . '\s*/iu', ' ', $n));
                    return mb_strlen($s) >= 2 ? $s : $n;
                };
                $firstSubs = array_slice($subcategories, 0, 12);
                $moreSubs = array_slice($subcategories, 12);
                ?>
                <div class="subcats"><?php foreach ($firstSubs as $sc): ?><a href="<?= e(Catalog::categoryUrl($sc)) ?>" title="<?= e($sc['name']) ?>"><?= e($short($sc)) ?></a><?php endforeach; ?></div>
                <?php if ($moreSubs): ?>
                    <details class="subcats-more"><summary><?= count($moreSubs) ?> kategori daha</summary>
                        <div class="subcats"><?php foreach ($moreSubs as $sc): ?><a href="<?= e(Catalog::categoryUrl($sc)) ?>" title="<?= e($sc['name']) ?>"><?= e($short($sc)) ?></a><?php endforeach; ?></div>
                    </details>
                <?php endif; ?>
            <?php endif; ?>

            <?php
            // kategori sponsorluğu: ilk sayfada üstte sponsorlu bant; ayar açıksa sonuçlarda 6 kartta en çok 1 sponsorlu kart
            if (!empty($category)) {
                $sponsored = $page === 1 ? (array) app()->events()->filter('storefront.category_sponsored', [], ['category' => (int) $category['id']]) : [];
                if ($sponsored) {
                    echo $this->insert('partials/sponsored-band', ['rows' => $sponsored, 'title' => 'Sponsorlu ürünler', 'more' => null, 'store' => $store, 'inner' => true]);
                }
                $rows = (array) app()->events()->filter('storefront.listing_rows', $rows, ['category' => (int) $category['id']]);
            }
            ?>
            <?php if ($rows): ?>
                <div class="grid cols-4"><?php foreach ($rows as $p): ?><?= $this->insert('partials/product-card', ['p' => $p, 'store' => $store]) ?><?php endforeach; ?></div>
                <?php if ($pages > 1): ?>
                    <nav class="pager" aria-label="Sayfalar">
                        <?php if ($page > 1): ?><a href="<?= e($pageUrl($page - 1)) ?>" rel="prev">‹</a><?php endif; ?>
                        <?php for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++): ?>
                            <?php if ($i === $page): ?><span class="is-on"><?= $i ?></span><?php else: ?><a href="<?= e($pageUrl($i)) ?>"><?= $i ?></a><?php endif; ?>
                        <?php endfor; ?>
                        <?php if ($page < $pages): ?><a href="<?= e($pageUrl($page + 1)) ?>" rel="next">›</a><?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php else: ?>
                <?php $hasFilter = (bool) array_filter(array_intersect_key($query, array_flip(['marka', 'min', 'max', 'stok', 'kondisyon'])), fn($v) => $v !== '' && $v !== []); ?>
                <div class="empty">
                    <?php if ($q('q') !== ''): ?>
                    <p><strong>"<?= e($q('q')) ?>" için ürün bulamadık.</strong></p>
                    <p>Başka bir kelimeyle ya da yalnızca model adıyla dene ya da daha genel bir kelimeyle ara.</p>
                    <?php if (!empty($popular_searches)): ?><div class="popular-searches"><strong>Popüler aramalar</strong><div class="subcats"><?php foreach ($popular_searches as $ps): ?><a href="<?= e(url('/ara?q=' . rawurlencode($ps))) ?>"><?= e($ps) ?></a><?php endforeach; ?></div></div><?php endif; ?>
                    <?php elseif ($hasFilter): ?>
                    <p><strong>Seçtiğin filtrelere uyan ürün yok.</strong></p>
                    <p>Filtreleri azaltmayı dene.</p>
                    <?php else: ?>
                    <p><strong>Bu bölümde şu an satışta ürün yok.</strong></p>
                    <p>Satıcılar ürün ekledikçe burada görünecek.<?php if (app()->container->has('vendors')): ?> Bu kategoride satış yapmak istersen <a href="<?= e(url('/satici-ol')) ?>">Rafımda'da mağaza açabilirsin</a>.<?php endif; ?></p>
                    <?php endif; ?>
                    <?php if ($wa = $store->whatsappLink('Merhaba, şu ürünü arıyorum: ' . $q('q'))): ?><a class="btn btn-wa" href="<?= e($wa) ?>" target="_blank" rel="noopener"><?= ic('wa', 18) ?> WhatsApp'tan sor</a><?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($bottom_text) && $page === 1): ?><div class="seo-text"><?= clean_html((string) $bottom_text) ?></div><?php endif; ?>
        </div>
    </div>
</div>
