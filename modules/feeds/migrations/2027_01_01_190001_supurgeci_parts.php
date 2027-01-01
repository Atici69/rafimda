<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Süpürgeci yedek parçaları (Yakup, 1 Ocak 2027): "süpürgeci sitesindeki yedek parçaları da rafımdaya ekleyelim".
// Süpürgeci aktarımına iki kural eklenir: "Robot Süpürge Yedek Parçaları" ve "Dikey Süpürge Yedek Parçaları" kendi yedek parça kategorilerine gelir.
// Fiyat ve stok beslemedeki gibidir (29 Aralık kuralı: site fiyatları). Kurallar "feeds.parts" ayarına bağlıdır; yönetim kapatırsa
// parçalar aktarılmaz ve aktarılmış olanlar satışa kapanır, açınca geri döner. Temizlik malzemeleri alınmaz.
// Parçalar ilk aktarımda gelsin diye kaynağın son çalışma zamanı sıfırlanır (bir sonraki zamanlanmış görevde başlar).
return [
    'up' => function (Schema $schema) {
        $db = $schema->db();
        if ($db->tableExists('products') && !$schema->hasColumn('products', 'source_hidden')) {
            $schema->addColumn('products', fn(Blueprint $t) => $t->boolean('source_hidden'));   // aktarım kaynağında kapatılan bölüm yüzünden kapandı
        }
        if (!$db->tableExists('import_sources')) {
            return;
        }
        $s = $db->first("SELECT id, options FROM import_sources WHERE url LIKE '%supurgeci.com.tr/feed/%' ORDER BY id LIMIT 1");
        if (!$s) {
            return;
        }
        $o = json_decode((string) $s['options'], true) ?: [];
        $rules = (array) ($o['path_rules'] ?? []);
        $have = array_map(fn($r) => mb_strtolower((string) ($r['from'] ?? '')), $rules);
        foreach ([
            ['from' => 'Robot Süpürge Yedek Parçaları', 'to' => 'Robot Süpürge > Robot Süpürge Yedek Parça', 'setting' => 'feeds.parts'],
            ['from' => 'Dikey Süpürge Yedek Parçaları', 'to' => 'Süpürge > Süpürge Yedek Parça', 'setting' => 'feeds.parts'],
        ] as $rule) {
            if (!in_array(mb_strtolower($rule['from']), $have, true)) {
                $rules[] = $rule;
            }
        }
        $o['path_rules'] = $rules;
        $db->update('import_sources', ['options' => json_encode($o, JSON_UNESCAPED_UNICODE), 'name' => 'Süpürgeci ürün beslemesi (süpürgeler ve yedek parçalar)',
            'last_run_at' => null, 'updated_at' => $db->now()], ['id' => $s['id']]);
    },
    'down' => function (Schema $schema) {
    },
];
