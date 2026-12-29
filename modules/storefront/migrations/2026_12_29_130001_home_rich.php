<?php
declare(strict_types=1);

use Sp\Core\Database\Schema;

// Bol slider ve bol ürün vitrini (Yakup, 29 Aralık): üç ara slider, indirimli ve öne çıkan ürünler, ana kategorilerin ürün vitrinleri.
// Boş bölümler vitrinde görünmez (görseli olmayan slider, ürünü olmayan vitrin). Yalnızca 14 bölümlük varsayılan düzen hiç
// değiştirilmemişse uygulanır.
return [
    'up' => function (Schema $schema) {
        $db = $schema->db();
        if (!$db->tableExists('home_sections')) {
            return;
        }
        $rows = $db->all('SELECT type, title, active FROM home_sections ORDER BY sort, id');
        $was = ['hero', 'catstrip', 'deal', 'products', 'products', 'stores', 'foryou', 'brands', 'banners', 'trust', 'newsletter', 'why', 'faq'];
        $titles = ['Kampanyalar', 'Popüler kategoriler', 'Günün fırsatları', 'Çok satanlar', 'Yeni gelenler', 'Öne çıkan mağazalar', 'Sana özel öneriler',
            'Markalar', 'Kampanyalar ve avantajlar', 'Güvenli alışveriş', 'E-bülten', 'Neden Rafımda?', 'Sık sorulan sorular'];
        if (array_column($rows, 'type') !== $was || array_column($rows, 'title') !== $titles
            || array_map(fn($r) => (int) $r['active'], $rows) !== [1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 0, 0]) {
            return;
        }
        // ana kategori vitrinleri: önce bilinen ana kategoriler, eksikse yönetimdeki sırayla diğer ana kategoriler (en çok 8)
        $roots = $db->tableExists('categories') ? $db->all('SELECT id, name, slug FROM categories WHERE parent_id = 0 AND active = 1 ORDER BY sort, id') : [];
        $bySlug = array_column($roots, null, 'slug');
        $cats = [];
        foreach (['kadin', 'erkek', 'elektronik', 'ev-yasam', 'kozmetik-kisisel-bakim', 'anne-cocuk', 'supermarket', 'spor-outdoor'] as $slug) {
            if (isset($bySlug[$slug])) {
                $cats[] = $bySlug[$slug];
            }
        }
        foreach ($roots as $r) {
            if (count($cats) >= 8) {
                break;
            }
            if (!in_array($r, $cats, true)) {
                $cats[] = $r;
            }
        }
        $cat = function (int $i) use ($cats): ?array {
            return isset($cats[$i]) ? ['products', (string) $cats[$i]['name'], ['filter' => 'kategori', 'category' => (int) $cats[$i]['id'], 'limit' => 12], 1] : null;
        };
        $sections = array_values(array_filter([
            ['hero', 'Kampanyalar', [], 1], ['catstrip', 'Popüler kategoriler', ['limit' => 12], 1], ['deal', 'Günün fırsatları', [], 1],
            ['products', 'Çok satanlar', ['filter' => 'cok-satan', 'limit' => 12], 1],
            ['carousel', 'Ara slider 1', ['position' => 'band1'], 1],
            ['products', 'İndirimli ürünler', ['filter' => 'firsat', 'limit' => 12], 1],
            $cat(0), $cat(1),
            ['carousel', 'Ara slider 2', ['position' => 'band2'], 1],
            ['products', 'Yeni gelenler', ['filter' => 'yeni', 'limit' => 12], 1],
            $cat(2), $cat(3),
            ['stores', 'Öne çıkan mağazalar', [], 1],
            ['products', 'Öne çıkanlar', ['filter' => 'one-cikan', 'limit' => 12], 1],
            $cat(4), $cat(5),
            ['carousel', 'Ara slider 3', ['position' => 'band3'], 1],
            $cat(6), $cat(7),
            ['foryou', 'Sana özel öneriler', ['limit' => 12], 1], ['brands', 'Markalar', [], 1],
            ['banners', 'Kampanyalar ve avantajlar', [], 1], ['trust', 'Güvenli alışveriş', [], 1], ['newsletter', 'E-bülten', [], 1],
            ['why', 'Neden Rafımda?', [], 0], ['faq', 'Sık sorulan sorular', [], 0],
        ]));
        $db->query('DELETE FROM home_sections');
        foreach ($sections as $i => [$type, $title, $config, $on]) {
            $db->insert('home_sections', ['type' => $type, 'title' => $title, 'config' => json_encode((object) $config, JSON_UNESCAPED_UNICODE), 'sort' => $i, 'active' => $on]);
        }
    },
    'down' => function (Schema $schema) {
    },
];
