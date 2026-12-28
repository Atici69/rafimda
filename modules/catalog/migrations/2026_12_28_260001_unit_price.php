<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Birim fiyat: pakette kaç adet / kg / litre / metre var; vitrinde "258 TL / adet" gibi gösterilir
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasColumn('products', 'unit_amount')) {
            $schema->addColumn('products', fn(Blueprint $t) => $t->decimal('unit_amount', 10, 3));
        }
        if (!$schema->hasColumn('products', 'unit_type')) {
            $schema->addColumn('products', fn(Blueprint $t) => $t->string('unit_type', 8));   // adet | g | kg | ml | l | m
        }
    },
    'down' => function (Schema $schema) {
    },
];
