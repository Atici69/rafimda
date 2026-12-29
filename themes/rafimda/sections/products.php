<?php
/** Ürün vitrini: sekmeli (config.tabs) veya tek filtre (config.filter). @var array $section @var \Sp\Modules\Storefront\Storefront $store */
$cfg = $section['config'];
$limit = (int) ($cfg['limit'] ?? 20);
$tabs = $cfg['tabs'] ?? [($cfg['filter'] ?? 'cok-satan') => $section['title']];
$panels = [];
foreach ($tabs as $key => $label) {
    $rows = match ((string) $key) {
        'manual' => $store->pickedProducts((array) ($cfg['ids'] ?? []), $limit),
        'kategori' => !empty($cfg['category']) ? $store->products('kategori', $limit, ['category' => (int) $cfg['category']]) : [],
        default => $store->products((string) $key, $limit),
    };
    // ana sayfa vitrini karıştırma ayarı açıksa organik vitrinlerde 6 kartta en çok 1 sponsorlu kart
    $rows = (array) app()->events()->filter('storefront.section_rows', $rows, ['section' => $section]);
    if ($rows) {
        $panels[$key] = ['label' => $label, 'rows' => $rows];
    }
}
if (!$panels) {
    return;
}
$uid = 'pv' . (int) $section['id'];
$catRow = ($cfg['filter'] ?? '') === 'kategori' ? (app()->container->get('catalog')->categories()[(int) ($cfg['category'] ?? 0)] ?? null) : null;
$more = $catRow ? \Sp\Modules\Catalog\Catalog::categoryUrl($catRow) : match ($cfg['filter'] ?? '') { 'used' => url('/ikinci-el'), 'yeni' => url('/urunler?sirala=yeni'), 'firsat' => url('/kampanyalar'), default => url('/urunler') };
?>
<section class="container section" data-tabs>
    <div class="section-head">
        <h2><?= e($section['title']) ?></h2>
        <?php if (count($panels) > 1): ?>
            <div class="tabs" role="tablist">
                <?php $first = true; foreach ($panels as $key => $pnl): ?>
                    <button type="button" role="tab" data-tab="<?= e($uid . '-' . $key) ?>" class="<?= $first ? 'is-active' : '' ?>"><?= e($pnl['label']) ?></button>
                <?php $first = false; endforeach; ?>
            </div>
        <?php else: ?><a class="more" href="<?= e($more) ?>">Tümünü gör →</a><?php endif; ?>
    </div>
    <?php $first = true; foreach ($panels as $key => $pnl): ?>
        <div class="tab-panel <?= $first ? 'is-active' : '' ?>" id="<?= e($uid . '-' . $key) ?>" role="tabpanel">
            <div class="grid"><?php foreach ($pnl['rows'] as $p): ?><?= $this->insert('partials/product-card', ['p' => $p, 'store' => $store]) ?><?php endforeach; ?></div>
        </div>
    <?php $first = false; endforeach; ?>
</section>
