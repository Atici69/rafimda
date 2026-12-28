<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Para iadeleri (ödeme kuruluşu üzerinden otomatik ya da elle), iade taleplerinde fotoğraf ve ret sebebi,
// iade edilemeyen kategoriler (hijyen, kişiye özel), sipariş kaleminin iptali
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasTable('refunds')) {
            $schema->create('refunds', function (Blueprint $t) {
                $t->id();
                $t->foreignId('order_id');
                $t->string('ref', 80)->unique();         // aynı iade iki kez yapılmasın: cancel:item:5, return:12, order:7
                $t->decimal('amount');
                $t->string('reason', 255);
                $t->string('source', 20);                // cancel | return | order | admin
                $t->string('status', 12)->default('pending')->index();  // pending | done | failed
                $t->string('gateway', 30);
                $t->string('gateway_ref', 120);
                $t->string('message', 255);
                $t->foreignId('created_by');
                $t->timestamps();
            });
        }
        $cols = [
            ['return_requests', 'photos', fn(Blueprint $t) => $t->longText('photos')],                 // JSON: gizli klasördeki fotoğraf yolları
            ['return_requests', 'reject_reason', fn(Blueprint $t) => $t->string('reject_reason', 255)],
            ['return_requests', 'decided_at', fn(Blueprint $t) => $t->dateTime('decided_at')],
            ['return_requests', 'decided_by', fn(Blueprint $t) => $t->string('decided_by', 20)],     // seller | admin | auto
            ['order_items', 'cancelled', fn(Blueprint $t) => $t->boolean('cancelled')],
            ['order_items', 'cancel_reason', fn(Blueprint $t) => $t->string('cancel_reason', 120)],
            ['categories', 'no_return', fn(Blueprint $t) => $t->boolean('no_return')],               // hijyen, kişiye özel: cayma hakkı yok
        ];
        foreach ($cols as [$table, $col, $def]) {
            if ($schema->hasTable($table) && !$schema->hasColumn($table, $col)) {
                $schema->addColumn($table, $def);
            }
        }
    },
    'down' => function (Schema $schema) {
        $schema->drop('refunds');
    },
];
