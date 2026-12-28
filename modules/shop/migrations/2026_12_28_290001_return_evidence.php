<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// İade reddinde satıcının kanıt fotoğrafları (gizli klasör, JSON yol listesi)
return [
    'up' => function (Schema $schema) {
        if ($schema->hasTable('return_requests') && !$schema->hasColumn('return_requests', 'seller_photos')) {
            $schema->addColumn('return_requests', fn(Blueprint $t) => $t->longText('seller_photos')->nullable());
        }
    },
    'down' => function (Schema $schema) {
    },
];
