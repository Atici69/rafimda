<?php
/** Ana sayfa vitrini: ücretli kampanyası süren mağazaların ürünleri, sırayla (etkin kampanya yoksa görünmez). @var array $section @var \Sp\Modules\Storefront\Storefront $store */
if (!app()->container->has('vendor.showcase')) {
    return;
}
$rows = app()->container->get('vendor.showcase')->band(max(1, min(24, (int) ($section['config']['limit'] ?? 12))));
echo $this->insert('partials/sponsored-band', ['rows' => $rows, 'title' => $section['title'] ?: 'Öne çıkan mağaza ürünleri', 'more' => url('/one-cikan-magaza-urunleri'), 'store' => $store]);
