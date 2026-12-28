<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Satıcı profili: ürün sayfasında görünen kargo notu ve şirket adresinden ayrı iade (teslim alma) adresi
return [
    'up' => function (Schema $schema) {
        $cols = [
            'ship_note' => fn(Blueprint $t) => $t->string('ship_note', 255),
            'return_name' => fn(Blueprint $t) => $t->string('return_name', 160),
            'return_phone' => fn(Blueprint $t) => $t->string('return_phone', 30),
            'return_city' => fn(Blueprint $t) => $t->string('return_city', 60),
            'return_district' => fn(Blueprint $t) => $t->string('return_district', 80),
            'return_address' => fn(Blueprint $t) => $t->text('return_address')->nullable(),
        ];
        foreach ($cols as $c => $def) {
            if (!$schema->hasColumn('vendors', $c)) {
                $schema->addColumn('vendors', $def);
            }
        }
    },
    'down' => function (Schema $schema) {
    },
];
