<?php
declare(strict_types=1);

use Sp\Core\Database\Schema;

// Süpürgeci temizlik malzemeleri (Yakup, 1 Ocak 2027 akşamı: temizlik malzemelerini de ekleme sorusuna "Evet, ekle").
// Süpürgeci'nin "Robot Süpürge Temizlik Malzemeleri" bölümü Rafımda'da Robot Süpürge altındaki aynı adlı kategoriye gelir
// (Trendyol ağacında karşılığı yok; kategori yoksa oluşturulur). Fiyat ve stok beslemedeki gibidir. Kural "feeds.supplies"
// ayarına bağlıdır (yönetimden kapatılabilir). İlk aktarım bir sonraki zamanlanmış görevde yeniden başlar.
return [
    'up' => function (Schema $schema) {
        $db = $schema->db();
        if (!$db->tableExists('import_sources') || !$db->tableExists('categories')) {
            return;
        }
        $s = $db->first("SELECT id, options FROM import_sources WHERE url LIKE '%supurgeci.com.tr/feed/%' ORDER BY id LIMIT 1");
        if (!$s) {
            return;
        }
        $now = $db->now();
        $parent = 0;
        foreach ($db->all("SELECT id, parent_id FROM categories WHERE name = 'Robot Süpürge'") as $c) {
            // Elektrikli Ev Aletleri altındaki asıl kategori (aynı adlı başka kategori olabilir)
            if ($db->value('SELECT id FROM categories WHERE parent_id = ? LIMIT 1', [(int) $c['id']])) {
                $parent = (int) $c['id'];
                break;
            }
        }
        if ($parent && !$db->value("SELECT id FROM categories WHERE parent_id = ? AND name = 'Robot Süpürge Temizlik Malzemeleri'", [$parent])) {
            $slug = 'robot-supurge-temizlik-malzemeleri';
            for ($i = 2; $db->value('SELECT id FROM categories WHERE slug = ?', [$slug]); $i++) {
                $slug = 'robot-supurge-temizlik-malzemeleri-' . $i;
            }
            $db->insert('categories', ['parent_id' => $parent, 'name' => 'Robot Süpürge Temizlik Malzemeleri', 'slug' => $slug, 'description' => '', 'image_id' => 0,
                'sort' => 90, 'active' => 1, 'in_menu' => 1, 'seo_title' => '', 'seo_description' => '', 'legacy_id' => 0, 'created_at' => $now, 'updated_at' => $now]);
        }
        $o = json_decode((string) $s['options'], true) ?: [];
        $rules = (array) ($o['path_rules'] ?? []);
        $have = array_map(fn($r) => mb_strtolower((string) ($r['from'] ?? '')), $rules);
        if (!in_array(mb_strtolower('Robot Süpürge Temizlik Malzemeleri'), $have, true)) {
            $rules[] = ['from' => 'Robot Süpürge Temizlik Malzemeleri', 'to' => 'Robot Süpürge > Robot Süpürge Temizlik Malzemeleri', 'setting' => 'feeds.supplies'];
        }
        $o['path_rules'] = $rules;
        $db->update('import_sources', ['options' => json_encode($o, JSON_UNESCAPED_UNICODE),
            'name' => 'Süpürgeci ürün beslemesi (süpürgeler, yedek parçalar ve temizlik malzemeleri)', 'last_run_at' => null, 'updated_at' => $now], ['id' => $s['id']]);
    },
    'down' => function (Schema $schema) {
    },
];
