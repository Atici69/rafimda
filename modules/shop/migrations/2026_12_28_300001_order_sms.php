<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Müşteri tercihi: sipariş ve kargo durumunu SMS ile alma (bilgilendirme, ticari ileti değil; varsayılan açık)
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasColumn('customers', 'notify_order_sms')) {
            $schema->addColumn('customers', fn(Blueprint $t) => $t->boolean('notify_order_sms')->default(1));
        }
    },
    'down' => function (Schema $schema) {
    },
];
