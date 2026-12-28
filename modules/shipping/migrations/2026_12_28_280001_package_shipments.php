<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Pazaryeri: her satıcı paketinin kendi gönderisi (Rafımda'nın kargo anlaşmasıyla)
return [
    'up' => function (Schema $schema) {
        if ($schema->hasTable('shipments') && !$schema->hasColumn('shipments', 'vendor_order_id')) {
            $schema->addColumn('shipments', fn(Blueprint $t) => $t->foreignId('vendor_order_id'));
        }
    },
    'down' => function (Schema $schema) {
    },
];
