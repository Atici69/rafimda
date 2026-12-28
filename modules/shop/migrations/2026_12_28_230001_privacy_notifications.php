<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// KVKK: hesabı silme (anonimleştirme) ve verilerimi indir; bildirim tercihleri (favorideki ürünün fiyatı düşünce)
return [
    'up' => function (Schema $schema) {
        $cols = [
            ['customers', 'notify_price_drop', fn(Blueprint $t) => $t->boolean('notify_price_drop')->default(1)],
            ['customers', 'deleted_at', fn(Blueprint $t) => $t->dateTime('deleted_at')->nullable()],
        ];
        foreach ($cols as [$table, $col, $def]) {
            if ($schema->hasTable($table) && !$schema->hasColumn($table, $col)) {
                $schema->addColumn($table, $def);
            }
        }
        if (!$schema->hasTable('privacy_requests')) {
            $schema->create('privacy_requests', function (Blueprint $t) {
                $t->id();
                $t->foreignId('customer_id')->index();
                $t->string('type', 10);                  // export | delete
                $t->string('email_hash', 64);            // silinen hesabın e-postası açık tutulmaz
                $t->string('ip', 45);
                $t->dateTime('created_at')->nullable();
            });
        }
    },
    'down' => function (Schema $schema) {
        $schema->drop('privacy_requests');
    },
];
