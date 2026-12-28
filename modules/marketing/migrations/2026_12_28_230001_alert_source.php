<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Fiyat alarmının kaynağı: '' (müşteri kurdu) | favorite (favorideki ürün, bildirim tercihine bağlı)
return [
    'up' => function (Schema $schema) {
        if ($schema->hasTable('product_alerts') && !$schema->hasColumn('product_alerts', 'source')) {
            $schema->addColumn('product_alerts', fn(Blueprint $t) => $t->string('source', 12));
        }
    },
    'down' => function (Schema $schema) {
    },
];
