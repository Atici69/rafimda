<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Satıcının günlük iş listesi ve cezadan önce uyarı: kargo süresi dolmadan hatırlatma, ilk gecikmede puan yerine uyarı
return [
    'up' => function (Schema $schema) {
        $cols = [
            ['vendor_orders', 'ship_reminded_at', fn(Blueprint $t) => $t->dateTime('ship_reminded_at')->nullable()],
            ['vendor_orders', 'late_notified_at', fn(Blueprint $t) => $t->dateTime('late_notified_at')->nullable()],
            ['vendor_orders', 'late_excused', fn(Blueprint $t) => $t->boolean('late_excused')],   // ilk gecikme: puana yazılmaz, yalnızca uyarı
            ['vendors', 'late_grace_used', fn(Blueprint $t) => $t->boolean('late_grace_used')],
        ];
        foreach ($cols as [$table, $col, $def]) {
            if ($schema->hasTable($table) && !$schema->hasColumn($table, $col)) {
                $schema->addColumn($table, $def);
            }
        }
    },
    'down' => function (Schema $schema) {
    },
];
