<?php
declare(strict_types=1);

use Sp\Core\Database\Schema;

// Ana sayfa 14 bölüm (talimat madde 3): üst şerit, başlık ve kategori menüsü temada; vitrin sırası slider, popüler kategoriler,
// günün fırsatları, çok satanlar, yeni gelenler, öne çıkan mağazalar, sana özel öneriler, markalar, kampanyalar ve avantajlar,
// güvenli alışveriş, e-bülten; altbilgi temada. Yalnızca bir önceki sürümün varsayılan düzeni hiç değiştirilmemişse uygulanır.
return [
    'up' => function (Schema $schema) {
        $db = $schema->db();
        if (!$db->tableExists('home_sections')) {
            return;
        }
        $rows = $db->all('SELECT type, active FROM home_sections ORDER BY sort, id');
        $was = ['hero', 'catstrip', 'deal', 'products', 'popular', 'stores', 'banners', 'categories', 'brands', 'trust', 'newsletter', 'why', 'faq'];
        $active = array_map(fn($r) => (int) $r['active'], $rows);
        if (array_column($rows, 'type') !== $was || $active !== [1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 0, 0]) {
            return;
        }
        $db->query('DELETE FROM home_sections');
        $sections = [
            ['hero', 'Kampanyalar', [], 1], ['catstrip', 'Popüler kategoriler', ['limit' => 12], 1], ['deal', 'Günün fırsatları', [], 1],
            ['products', 'Çok satanlar', ['filter' => 'cok-satan', 'limit' => 12], 1], ['products', 'Yeni gelenler', ['filter' => 'yeni', 'limit' => 12], 1],
            ['stores', 'Öne çıkan mağazalar', [], 1], ['foryou', 'Sana özel öneriler', ['limit' => 12], 1], ['brands', 'Markalar', [], 1],
            ['banners', 'Kampanyalar ve avantajlar', [], 1], ['trust', 'Güvenli alışveriş', [], 1], ['newsletter', 'E-bülten', [], 1],
            ['why', 'Neden Rafımda?', [], 0], ['faq', 'Sık sorulan sorular', [], 0],
        ];
        foreach ($sections as $i => [$type, $title, $config, $on]) {
            $db->insert('home_sections', ['type' => $type, 'title' => $title, 'config' => json_encode((object) $config, JSON_UNESCAPED_UNICODE), 'sort' => $i, 'active' => $on]);
        }
    },
    'down' => function (Schema $schema) {
    },
];
