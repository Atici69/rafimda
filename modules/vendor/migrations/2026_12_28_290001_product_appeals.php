<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Kilitli ürün: Rafımda'nın kaldırdığı ürün satıcı tarafından düzenlenemez; satıcı belgesiyle kilit açma talebi (itiraz) gönderir
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasTable('product_appeals')) {
            $schema->create('product_appeals', function (Blueprint $t) {
                $t->id();
                $t->foreignId('product_id');
                $t->foreignId('vendor_id');
                $t->string('lock_reason', 255);
                $t->text('message');
                $t->string('file_path', 255);
                $t->string('file_mime', 60);
                $t->string('status', 20);          // pending | accepted | rejected
                $t->text('admin_note');
                $t->foreignId('decided_by');
                $t->dateTime('decided_at')->nullable();
                $t->timestamps();
                $t->index(['status']);
                $t->index(['product_id']);
            });
        }
    },
    'down' => function (Schema $schema) {
        $schema->dropIfExists('product_appeals');
    },
];
