<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Müşteri ile satıcı arasında sipariş paketi üzerinden yazışma.
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasTable('order_messages')) {
            $schema->create('order_messages', function (Blueprint $t) {
                $t->id();
                $t->foreignId('vendor_order_id')->index();
                $t->foreignId('order_id')->index();
                $t->foreignId('vendor_id')->index();
                $t->string('sender', 10);          // customer | seller
                $t->text('body');
                $t->dateTime('read_at')->nullable();
                $t->dateTime('created_at')->nullable();
            });
        }
    },
    'down' => function (Schema $schema) {
        $schema->drop('order_messages');
    },
];
