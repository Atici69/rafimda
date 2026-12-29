<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Güvenilir mağaza: yönetim açarsa bu satıcının ürünleri onay kuyruğuna düşmeden yayınlanır (Süpürgeci gibi kendi mağazalarımız).
// Geri dönüşte sütun bırakılır (eski sürüm onu okumaz).
return [
    'up' => function (Schema $schema) {
        if ($schema->hasTable('vendors') && !$schema->hasColumn('vendors', 'auto_approve')) {
            $schema->addColumn('vendors', fn(Blueprint $t) => $t->boolean('auto_approve')->default(0));
        }
    },
    'down' => function (Schema $schema) {
    },
];
