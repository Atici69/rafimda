<?php
declare(strict_types=1);

namespace Sp\Modules\Storefront;

use Sp\Core\Http\Controller;
use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Catalog\Catalog;

class StoreController extends Controller
{
    protected function catalog(): Catalog
    {
        return $this->app->container->get('catalog');
    }

    protected function maintenance(): ?Response
    {
        if ($this->app->settings()->bool('site.maintenance') && !$this->app->auth()->check()) {
            return $this->view('maintenance', [], 503)->withHeader('Retry-After', '3600');
        }
        return null;
    }

    public function home(Request $r): Response
    {
        return $this->maintenance() ?? $this->view('home', [
            'title' => setting('seo.title', setting('site.name', 'Rafımda') . ' · Güvenilir satıcılar, binlerce ürün'),
            'description' => setting('seo.description', 'Rafımda pazaryerinde binlerce ürünü satıcılar arasında karşılaştır, güvenle satın al.'),
            'canonical' => url('/'),
        ]);
    }

    public function all(Request $r): Response
    {
        return $this->listing($r, [], 'Tüm ürünler', url('/urunler'));
    }

    public function deals(Request $r): Response
    {
        return $this->listing($r, ['discounted' => true], 'Kampanyalı ürünler', url('/kampanyalar'));
    }

    public function secondHand(Request $r): Response
    {
        return $this->listing($r, ['condition' => 'used'], 'İkinci el ürünler', url('/ikinci-el'), [
            'intro' => 'Kondisyonu ve kutu içeriği açıkça yazılmış ikinci el ürünler.',
        ]);
    }

    public function search(Request $r): Response
    {
        $q = mb_substr($r->str('q'), 0, 100);
        return $this->listing($r, ['q' => $q], $q !== '' ? "“{$q}” için sonuçlar" : 'Arama', url('/ara?q=' . rawurlencode($q)), ['noindex' => true]);
    }

    public function suggest(Request $r): Response
    {
        $q = mb_substr($r->str('q'), 0, 60);
        if (mb_strlen($q) < 2) {
            return Response::json(['items' => []]);
        }
        $res = $this->catalog()->query(['q' => $q], 1, 6);
        $media = $this->app->container->get('media');
        // ürünlerin yanında eşleşen kategori, marka ve (pazaryerinde) mağaza
        $like = '%' . str_replace(['%', '_', '\\'], '', tr_lower($q)) . '%';
        $filled = $this->catalog()->filledCategoryIds();
        $cats = [];
        foreach ($this->catalog()->categories() as $c) {
            if (count($cats) < 4 && $c['active'] && isset($filled[(int) $c['id']]) && str_contains(tr_lower((string) $c['name']), tr_lower($q))) {
                $cats[] = ['name' => $c['name'], 'url' => Catalog::categoryUrl($c), 'path' => implode(' › ', array_column(array_slice($this->catalog()->categoryPath((int) $c['id']), 0, -1), 'name'))];
            }
        }
        $brands = array_map(fn($b) => ['name' => $b['name'], 'url' => Catalog::brandUrl($b)],
            $this->app->db()->all('SELECT b.id, b.name, b.slug FROM brands b WHERE b.active = 1 AND LOWER(b.name) LIKE ? AND EXISTS (SELECT 1 FROM products p WHERE p.brand_id = b.id AND p.active = 1) ORDER BY b.name LIMIT 4', [$like]));
        $groups = (array) $this->app->events()->filter('storefront.suggest_groups', ['categories' => $cats, 'brands' => $brands], ['q' => $q, 'like' => $like]);
        return Response::json(['items' => array_map(fn($p) => ['name' => $p['name'], 'url' => Catalog::productUrl($p), 'price' => money($p['price']),
            'image' => $p['image'] ? $media->url($p['image'], 'thumb') : null], $res['rows']), 'total' => $res['total']] + $groups);
    }

    public function category(Request $r): Response
    {
        $c = null;
        foreach ($this->catalog()->categories() as $cat) {
            if ($cat['slug'] === $r->param('slug') && $cat['active']) {
                $c = $cat;
                break;
            }
        }
        if (!$c) {
            throw new HttpException(404);
        }
        // Cihaz köklerinin altında marka adını taşıyan kategori (ör. Robot Süpürgeler › Roborock): markanın bütün ürünleri
        // marka sayfasında, Robot / Dikey / Yedek Parça başlıklarıyla durur
        $hub = new \Sp\Modules\Catalog\BrandHub($this->app);
        if ((new \Sp\Modules\Catalog\CategoryLayout($this->app))->applied() && ($brandOf = $hub->brandForCategory($c))) {
            return Response::redirect(url('/marka/' . $brandOf['slug']), 301);
        }
        $all = $this->catalog()->categories();
        $filled = $this->catalog()->filledCategoryIds();
        $base = ['category' => (int) $c['id']];
        $brandLinks = [];
        if ((int) $c['parent_id'] === 0 && in_array($c['slug'], [\Sp\Modules\Catalog\CategoryLayout::ROBOT, \Sp\Modules\Catalog\CategoryLayout::DIKEY], true)) {
            $section = $c['slug'] === \Sp\Modules\Catalog\CategoryLayout::ROBOT ? 'robot' : 'dikey';
            foreach ($hub->brandsIn((string) $c['slug']) as $b) {
                $brandLinks[] = ['label' => $b['name'], 'url' => url('/marka/' . $b['slug'] . '?bolum=' . $section)];
            }
        }
        if (in_array($c['slug'], [\Sp\Modules\Catalog\CategoryLayout::ROBOT_PARTS, \Sp\Modules\Catalog\CategoryLayout::DIKEY_PARTS], true)) {
            $base['rank_categories'] = (new \Sp\Modules\Catalog\CategoryLayout($this->app))->rankIds((string) $c['slug']);
        }
        return $this->listing($r, $base, (string) $c['name'], url('/kategori/' . $c['slug']), [
            'category' => $c,
            'breadcrumbs' => array_map(fn($x) => ['label' => $x['name'], 'url' => Catalog::categoryUrl($x)], $this->catalog()->categoryPath((int) $c['id'])),
            'subcategories' => array_values(array_filter(array_map(fn($id) => $all[$id], $c['children']),
                fn($x) => $x['active'] && isset($filled[(int) $x['id']]) && !$hub->brandForCategory($x))),
            'brand_links' => $brandLinks,
            'seo_title' => $c['seo_title'], 'seo_description' => $c['seo_description'], 'bottom_text' => $c['description'], 'auto_seo' => true,
        ]);
    }

    public function brand(Request $r): Response
    {
        $b = $this->app->db()->first('SELECT b.*, m.path AS logo FROM brands b LEFT JOIN media m ON m.id = b.logo_id WHERE b.slug = ? AND b.active = 1', [$r->param('slug')]);
        if (!$b) {
            throw new HttpException(404);
        }
        // Markanın bütün ürünleri: Robot Süpürge, Dikey Süpürge ve Yedek Parça başlıkları (?bolum=robot|dikey|parca)
        $hub = new \Sp\Modules\Catalog\BrandHub($this->app);
        // eski tek mağaza düzeni uygulanmamışsa (pazaryeri) marka sayfası düz marka filtresidir
        $legacy = (new \Sp\Modules\Catalog\CategoryLayout($this->app))->applied();
        $scopes = $legacy ? $hub->scopes($b) : [];
        $counts = $legacy ? $hub->counts($b) : [];
        $section = $r->str('bolum');
        if (!isset($counts[$section])) {
            $section = '';
        }
        $brandUrl = url('/marka/' . $b['slug']);
        $base = ['scopes' => $section !== '' ? $scopes[$section] : array_merge(...array_values(array_intersect_key($scopes, $counts ?: $scopes)))];
        if (!$counts) {
            $base = ['brand' => (int) $b['id']];   // markanın hiçbir kökte ürünü yok (eski düzen): marka filtresi yeter
        }
        $parts = $scopes['parca'] ?? [];
        if ($section === '' && $parts && isset($counts['parca']) && count($counts) > 1) {
            // "Tümü"nde önce süpürgeler, sonra parçalar
            $partCats = array_values(array_unique(array_merge(...array_map(fn($s) => $s['cats'], $parts))));
            $base['demote_categories'] = array_values(array_unique(array_merge($partCats, $this->cleaningCategoryIds())));
        }
        $chips = [];
        if (count($counts) > 1 || $section !== '') {
            $chips[] = ['label' => 'Tümü (' . number_format(array_sum($counts), 0, ',', '.') . ')', 'url' => $brandUrl, 'active' => $section === ''];
            foreach ($counts as $key => $n) {
                $chips[] = ['label' => \Sp\Modules\Catalog\BrandHub::SECTIONS[$key] . ' (' . number_format($n, 0, ',', '.') . ')',
                    'url' => $brandUrl . '?bolum=' . $key, 'active' => $section === $key];
            }
        }
        $crumbs = [['label' => 'Markalar', 'url' => url('/markalar')], ['label' => $b['name'], 'url' => $brandUrl]];
        $title = (string) $b['name'];
        if ($section !== '') {
            $crumbs[] = ['label' => \Sp\Modules\Catalog\BrandHub::SECTIONS[$section], 'url' => $brandUrl . '?bolum=' . $section];
            $title .= ' ' . \Sp\Modules\Catalog\BrandHub::SECTIONS[$section] . ($section === 'parca' ? 'ları' : 'leri');
        }
        return $this->listing($r, $base, $title, $section !== '' ? $brandUrl . '?bolum=' . $section : $brandUrl, [
            'brand' => $b, 'seo_title' => $section === '' ? $b['seo_title'] : '', 'seo_description' => $section === '' ? $b['seo_description'] : '',
            'bottom_text' => $section === '' ? $b['description'] : '', 'auto_seo' => true,
            'breadcrumbs' => $crumbs, 'chips' => $chips,
        ]);
    }

    public function brands(Request $r): Response
    {
        return $this->maintenance() ?? $this->view('brands', ['title' => 'Markalar', 'canonical' => url('/markalar')]);
    }

    public function product(Request $r): Response
    {
        if ($m = $this->maintenance()) {
            return $m;
        }
        $p = $this->catalog()->findBySlug($r->param('slug'));
        if (!$p) {
            throw new HttpException(404);
        }
        $this->app->events()->dispatch('storefront.product_viewed', ['id' => (int) $p['id']]);
        $path = $this->catalog()->categoryPath((int) $p['category_id']);
        $related = $p['category_id'] ? array_values(array_filter($this->catalog()->query(['category' => (int) $p['category_id'], 'in_stock' => true], 1, 9)['rows'],
            fn($x) => (int) $x['id'] !== (int) $p['id'])) : [];
        return $this->view('product', [
            'p' => $p,
            'title' => Seo::productTitle($p),
            'description' => Seo::productDescription($p, $path ? (string) end($path)['name'] : ''),
            'keywords' => Seo::productKeywords($p, $path ? (string) end($path)['name'] : ''),
            'category_name' => $path ? (string) end($path)['name'] : '',
            'canonical' => Catalog::productUrl($p),
            'breadcrumbs' => array_merge(array_map(fn($x) => ['label' => $x['name'], 'url' => Catalog::categoryUrl($x)], $path), [['label' => $p['name'], 'url' => Catalog::productUrl($p)]]),
            'related' => array_slice($related, 0, 8),
            'og_image' => $p['images'] ? $this->app->container->get('media')->url($p['images'][0]['path'], 'large') : '',
        ]);
    }

    public function page(Request $r): Response
    {
        $page = $this->app->db()->first('SELECT * FROM pages WHERE slug = ? AND active = 1', [$r->param('slug')]);
        if (!$page) {
            throw new HttpException(404);
        }
        // Sözleşme sayfaları: yönetici metin yazmadıysa genel sözleşme örneği (siparişe özel metin ödeme adımında oluşur)
        $kind = array_search($page['slug'], \Sp\Modules\Shop\Contracts::PAGES, true);
        if ($kind !== false && trim(strip_tags((string) $page['body'])) === '' && $this->app->container->has('shop.contracts')) {
            $page['body'] = '<p><em>Bu, sözleşmenin genel örneğidir. Siparişinize özel metin, satıcı ve ürün bilgileriyle birlikte ödeme adımında gösterilir ve siparişle saklanır.</em></p>'
                . $this->app->container->get('shop.contracts')->fromCart((string) $kind);
        }
        return $this->maintenance() ?? $this->view('page', ['page' => $page, 'title' => $page['seo_title'] ?: $page['title'],
            'description' => $page['seo_description'], 'canonical' => url('/sayfa/' . $page['slug'])]);
    }

    public function faq(Request $r): Response
    {
        return $this->maintenance() ?? $this->view('faq', ['title' => 'Yardım merkezi', 'canonical' => url('/yardim'),
            'supportUrl' => $this->app->modules()->isEnabled('support') ? url('/destek') : '']);
    }

    public function newsletter(Request $r): Response
    {
        $email = mb_strtolower($r->str('email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !$r->input('consent')) {
            $this->app->session()->flash('Geçerli bir e-posta yazın ve onay kutusunu işaretleyin.', 'error');
            return $this->back($r);
        }
        if (!$this->app->db()->value('SELECT id FROM newsletter_subscribers WHERE email = ?', [$email])) {
            $this->app->db()->insert('newsletter_subscribers', ['email' => $email, 'ip' => $r->ip(), 'active' => 1, 'created_at' => $this->app->db()->now()]);
        }
        $this->app->events()->dispatch('consent.given', ['email' => $email, 'phone' => '', 'email_ok' => true, 'sms_ok' => false, 'source' => 'bulten', 'ip' => $r->ip()]);
        $this->app->session()->flash('Teşekkürler, e-bültene kaydoldunuz.');
        return $this->back($r);
    }

    /** @param array<string, mixed> $base @param array<string, mixed> $extra */
    /** Temizlik malzemeleri kökü ve altındaki kategoriler. @return list<int> */
    protected function cleaningCategoryIds(): array
    {
        $root = (int) $this->app->db()->value('SELECT id FROM categories WHERE slug = ?', [\Sp\Modules\Catalog\CategoryLayout::OTHER]);
        return $root ? $this->catalog()->descendantIds($root) : [];
    }

    protected function listing(Request $r, array $base, string $title, string $canonical, array $extra = []): Response
    {
        if ($m = $this->maintenance()) {
            return $m;
        }
        $f = $base;
        $brands = array_values(array_filter(array_map('intval', (array) ($r->query['marka'] ?? []))));
        if ($brands && empty($base['brand'])) {
            $f['brand'] = $brands;
        }
        if ($r->str('min') !== '') {
            $f['min'] = (float) $r->str('min');
        }
        if ($r->str('max') !== '') {
            $f['max'] = (float) $r->str('max');
        }
        if ($r->str('stok') === '1') {
            $f['in_stock'] = true;
        }
        if ($r->str('kondisyon') !== '' && empty($base['condition'])) {
            $f['condition'] = $r->str('kondisyon');
        }
        if (in_array($r->str('puan'), ['3', '4', '4.5'], true)) {
            $f['rating_min'] = (float) $r->str('puan');
        }
        $freeLimit = setting_float('store.free_shipping_limit');
        if ($r->str('kargo') === 'bedava' && $freeLimit > 0) {
            $f['free_shipping_over'] = $freeLimit;
        }
        // modüllerin filtreleri (ör. pazaryeri: ?satici[]=3, ?hizli=1)
        $f = (array) $this->app->events()->filter('storefront.listing_filters', $f, ['query' => $r->query, 'base' => $base]);
        // kategori sayfasında kategorinin özellik filtreleri (?oz[renk][]=kirmizi)
        $attrFacets = [];
        if (!empty($base['category']) && $this->app->container->has('catalog.attributes')) {
            $attrs = $this->app->container->get('catalog.attributes');
            if ($af = $attrs->filterFromQuery((int) $base['category'], (array) ($r->query['oz'] ?? []))) {
                $f['attrs'] = $af;
            }
            $attrFacets = $attrs->facets((int) $base['category']);
        }
        $sort = $r->str('sirala', 'onerilen');
        $f['sort'] = isset(Catalog::SORTS[$sort]) ? $sort : 'onerilen';
        if (!isset($f['demote_categories'])) {
            // temizlik setleri (mop bezi + deterjan) asıl ürünlerin önüne geçmesin; kendi kategorilerinde normal sıra
            $clean = $this->cleaningCategoryIds();
            if ($clean && !(isset($f['category']) && in_array((int) $f['category'], $clean, true))) {
                $f['demote_categories'] = $clean;
            }
        }
        $result = $this->catalog()->query($f, $r->int('sayfa', 1), 24);
        // Filtre panelindeki markalar: bu listedeki ürünlerin markaları
        $facetBase = $base;
        unset($facetBase['brand']);
        $facetRows = $this->catalog()->query($facetBase + ['active' => true], 1, 200)['rows'];
        $brandFacet = $this->brandFacet($facetRows);
        $filtered = (bool) array_diff_key($r->query, ['q' => 1, 'bolum' => 1]);   // marka sayfası başlıkları dizine girer
        $extraFacets = (array) $this->app->events()->filter('storefront.listing_facets', [], ['query' => $r->query, 'base' => $facetBase, 'rows' => $facetRows]);
        $chips = $this->filterChips($r->query, $brandFacet, $attrFacets, $freeLimit);
        $chips = (array) $this->app->events()->filter('storefront.listing_chips', $chips, ['query' => $r->query]);
        return $this->view('listing', $result + $extra + [
            'title' => !empty($extra['auto_seo']) ? Seo::listingTitle($title, (string) ($extra['seo_title'] ?? '')) : (($extra['seo_title'] ?? '') ?: $title),
            'heading' => $title,
            'description' => !empty($extra['auto_seo']) ? Seo::listingDescription($title, (int) ($result['total'] ?? 0), (string) ($extra['seo_description'] ?? ''))
                : (($extra['seo_description'] ?? '') ?: "$title · " . setting('site.name', 'Rafımda')),
            'canonical' => $canonical,
            'noindex' => !empty($extra['noindex']) || $filtered,
            'brandFacet' => $brandFacet,
            'attrFacets' => $attrFacets,
            'extraFacets' => $extraFacets,
            'filterChips' => $chips,
            'pricePresets' => self::pricePresets(array_map(fn($p) => (float) $p['price'], $facetRows)),
            'freeShippingLimit' => $freeLimit,
            'selectedBrands' => $brands,
            'sort' => $f['sort'],
            'query' => $r->query,
            'breadcrumbs' => $extra['breadcrumbs'] ?? [['label' => $title, 'url' => $canonical]],
        ]);
    }

    /** @param array<string, mixed> $f @return list<array<string, mixed>> */
    private function brandFacet(array $rows): array
    {
        $count = [];
        foreach ($rows as $p) {
            if ((int) $p['brand_id'] > 0) {
                $count[(int) $p['brand_id']] = ($count[(int) $p['brand_id']] ?? 0) + 1;
            }
        }
        if (!$count) {
            return [];
        }
        // en çok ürünü olan markalar üstte, sonra alfabetik
        $list = $this->app->db()->all('SELECT id, name FROM brands WHERE active = 1 AND id IN (' . implode(',', array_keys($count)) . ') ORDER BY name');
        foreach ($list as &$b) {
            $b['n'] = $count[(int) $b['id']] ?? 0;
        }
        unset($b);
        usort($list, fn($a, $b) => [$b['n'], tr_lower((string) $a['name'])] <=> [$a['n'], tr_lower((string) $b['name'])]);
        return $list;
    }

    /**
     * Seçili filtreler: her biri kaldırma bağlantısıyla (üstte etiket olarak gösterilir).
     * @return list<array{label: string, url: string}>
     */
    private function filterChips(array $query, array $brandFacet, array $attrFacets, float $freeLimit): array
    {
        $chips = [];
        $without = function (string $key, ?string $value = null, ?string $sub = null) use ($query): string {
            $q = $query;
            unset($q['sayfa']);
            if ($sub !== null) {
                $q[$key][$sub] = array_values(array_diff((array) ($q[$key][$sub] ?? []), [$value]));
                if (!$q[$key][$sub]) {
                    unset($q[$key][$sub]);
                }
            } elseif ($value !== null) {
                $q[$key] = array_values(array_diff((array) ($q[$key] ?? []), [$value]));
                if (!$q[$key]) {
                    unset($q[$key]);
                }
            } else {
                unset($q[$key]);
            }
            return '?' . http_build_query($q);
        };
        $brandNames = array_column($brandFacet, 'name', 'id');
        foreach ((array) ($query['marka'] ?? []) as $b) {
            if (isset($brandNames[(int) $b])) {
                $chips[] = ['label' => (string) $brandNames[(int) $b], 'url' => $without('marka', (string) $b)];
            }
        }
        foreach ($attrFacets as $fc) {
            $slug = (string) $fc['attribute']['slug'];
            $names = array_column($fc['values'], 'value', 'slug');
            foreach ((array) ($query['oz'][$slug] ?? []) as $v) {
                if (is_string($v) && isset($names[$v])) {
                    $chips[] = ['label' => $fc['attribute']['name'] . ': ' . $names[$v], 'url' => $without('oz', $v, $slug)];
                }
            }
        }
        $min = is_scalar($query['min'] ?? null) ? trim((string) $query['min']) : '';
        $max = is_scalar($query['max'] ?? null) ? trim((string) $query['max']) : '';
        if ($min !== '' || $max !== '') {
            $q = $query;
            unset($q['min'], $q['max'], $q['sayfa']);
            $chips[] = ['label' => ($min !== '' ? $min : '0') . ' – ' . ($max !== '' ? $max : '…') . ' TL', 'url' => '?' . http_build_query($q)];
        }
        if (in_array($query['puan'] ?? '', ['3', '4', '4.5'], true)) {
            $chips[] = ['label' => str_replace('.', ',', (string) $query['puan']) . ' yıldız ve üstü', 'url' => $without('puan')];
        }
        if (($query['kargo'] ?? '') === 'bedava' && $freeLimit > 0) {
            $chips[] = ['label' => 'Kargo bedava', 'url' => $without('kargo')];
        }
        if (($query['stok'] ?? '') === '1') {
            $chips[] = ['label' => 'Stoktakiler', 'url' => $without('stok')];
        }
        $cond = is_scalar($query['kondisyon'] ?? null) ? (string) $query['kondisyon'] : '';
        if ($cond !== '' && isset(Catalog::CONDITIONS[$cond])) {
            $chips[] = ['label' => Catalog::CONDITIONS[$cond], 'url' => $without('kondisyon')];
        }
        return $chips;
    }

    /**
     * Listedeki fiyatlardan 4 hazır fiyat aralığı (çeyrekler, yuvarlanmış).
     * @param list<float> $prices
     * @return list<array{min: int, max: int}>
     */
    public static function pricePresets(array $prices): array
    {
        $prices = array_values(array_filter($prices, fn($x) => $x > 0));
        if (count($prices) < 8) {
            return [];
        }
        sort($prices);
        $nice = function (float $v): int {
            $mag = 10 ** max(0, (int) floor(log10(max(1, $v))) - 1);
            return (int) (round($v / $mag) * $mag);
        };
        $cuts = [];
        foreach ([0.25, 0.5, 0.75] as $q) {
            $cuts[] = $nice($prices[(int) floor($q * (count($prices) - 1))]);
        }
        $cuts = array_values(array_unique(array_filter($cuts)));
        $out = [];
        $prev = 0;
        foreach ($cuts as $c) {
            if ($c > $prev) {
                $out[] = ['min' => $prev, 'max' => $c];
                $prev = $c;
            }
        }
        $out[] = ['min' => $prev, 'max' => 0];
        return count($out) >= 2 ? $out : [];
    }
}
