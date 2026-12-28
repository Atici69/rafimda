<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Öne çıkan mağazalar: yöneticinin ana sayfada göstermek için seçtiği satıcılar
return [
    'up' => function (Schema $schema) {
        if ($schema->hasTable('vendors') && !$schema->hasColumn('vendors', 'featured')) {
            $schema->addColumn('vendors', fn(Blueprint $t) => $t->boolean('featured'));
        }
    },
    'down' => function (Schema $schema) {
    },
];
