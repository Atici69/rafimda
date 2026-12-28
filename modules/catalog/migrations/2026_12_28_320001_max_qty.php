<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Bir siparişte alınabilecek en fazla adet (0 = sınır yok)
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasColumn('products', 'max_qty')) {
            $schema->addColumn('products', fn(Blueprint $t) => $t->integer('max_qty')->default(0));
        }
    },
    'down' => function (Schema $schema) {
    },
];
