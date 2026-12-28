<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Teslim edilemeyen paket: kargo firması "iade/geri dönüş" bildirince işaretlenir; satıcı paketi geri aldığını onaylayınca iptal ve para iadesi
return [
    'up' => function (Schema $schema) {
        foreach ([['undelivered_at', fn(Blueprint $t) => $t->dateTime('undelivered_at')->nullable()], ['return_received_at', fn(Blueprint $t) => $t->dateTime('return_received_at')->nullable()]] as [$col, $def]) {
            if (!$schema->hasColumn('vendor_orders', $col)) {
                $schema->addColumn('vendor_orders', $def);
            }
        }
    },
    'down' => function (Schema $schema) {
    },
];
