<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Satıcı ürün araçları: ürün güvenliği bilgileri, arşiv, tatil modu, toplu yükleme kayıtları
return [
    'up' => function (Schema $schema) {
        $cols = [
            ['products', 'origin', fn(Blueprint $t) => $t->string('origin', 60)],               // menşei
            ['products', 'manufacturer', fn(Blueprint $t) => $t->string('manufacturer', 255)],   // üretici adı ve adresi
            ['products', 'importer_info', fn(Blueprint $t) => $t->string('importer_info', 255)], // ithalatçı adı ve adresi
            ['products', 'safety_info', fn(Blueprint $t) => $t->text('safety_info')],            // güvenlik uyarıları
            ['products', 'vendor_archived', fn(Blueprint $t) => $t->boolean('vendor_archived')],
            ['products', 'vacation_hidden', fn(Blueprint $t) => $t->boolean('vacation_hidden')], // satıcı tatildeyken satıştan kaldırıldı
            ['products', 'approved_at', fn(Blueprint $t) => $t->dateTime('approved_at')],      // bir kez onaylandıysa düzenlemede satışta kalır
            ['vendors', 'vacation_until', fn(Blueprint $t) => $t->date('vacation_until')->nullable()],
            ['vendors', 'vacation_note', fn(Blueprint $t) => $t->string('vacation_note', 255)],
        ];
        foreach ($cols as [$table, $col, $def]) {
            if (!$schema->hasColumn($table, $col)) {
                $schema->addColumn($table, $def);
            }
        }
        $schema->db()->query("UPDATE products SET approved_at = COALESCE(updated_at, created_at) WHERE approval_status = 'approved' AND approved_at IS NULL");
        if (!$schema->hasTable('vendor_imports')) {
            $schema->create('vendor_imports', function (Blueprint $t) {
                $t->id();
                $t->foreignId('vendor_id')->index();
                $t->string('kind', 20);                 // products | prices
                $t->string('file_name', 190);
                $t->integer('total');
                $t->integer('created');
                $t->integer('updated');
                $t->integer('failed');
                $t->longText('errors');                 // JSON: [{row, message}]
                $t->foreignId('user_id');
                $t->dateTime('created_at')->nullable();
            });
        }
    },
    'down' => function (Schema $schema) {
        $schema->drop('vendor_imports');
    },
];
