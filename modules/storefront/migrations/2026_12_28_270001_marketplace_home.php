<?php
declare(strict_types=1);

use Sp\Core\Database\Schema;

// Pazaryeri ana sayfası (Trendyol tarzı sıra): slider, yuvarlak kategori şeridi, fırsat, ürün sekmeleri, popüler markalar ve kategoriler,
// öne çıkan mağazalar, kampanya alanı, markalar, hizmet şeridi, e-bülten. Yalnızca yönetici ana sayfaya hiç dokunmamışsa (ilk kurulumdaki
// bölümler aynen duruyorsa) uygulanır; "Neden Rafımda?" ve SSS kapatılır, silinmez.
return [
    'up' => function (Schema $schema) {
        $db = $schema->db();
        if (!$db->tableExists('home_sections')) {
            return;
        }
        $types = array_column($db->all('SELECT type FROM home_sections ORDER BY sort, id'), 'type');
        if ($types !== ['hero', 'trust', 'categories', 'products', 'banners', 'brands', 'why', 'faq', 'newsletter']) {
            return;
        }
        foreach ([['catstrip', 'Kategoriler', '{"limit":12}'], ['deal', 'Günün fırsatı', '{}'], ['popular', 'Popüler markalar ve kategoriler', '{}'], ['stores', 'Öne çıkan mağazalar', '{}']] as [$type, $title, $cfg]) {
            $db->insert('home_sections', ['type' => $type, 'title' => $title, 'config' => $cfg, 'sort' => 0, 'active' => 1]);
        }
        $order = ['hero', 'catstrip', 'deal', 'products', 'popular', 'stores', 'banners', 'categories', 'brands', 'trust', 'newsletter', 'why', 'faq'];
        foreach ($db->all('SELECT id, type FROM home_sections') as $s) {
            $pos = array_search($s['type'], $order, true);
            $db->update('home_sections', ['sort' => $pos === false ? 99 : $pos, 'active' => in_array($s['type'], ['why', 'faq'], true) ? 0 : 1], ['id' => (int) $s['id']]);
        }
    },
    'down' => function (Schema $schema) {
    },
];
