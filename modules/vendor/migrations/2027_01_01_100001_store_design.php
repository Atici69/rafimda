<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Mağaza tasarımı: satıcının üst bant rengi ve mağaza ana sayfasının slayt, ürün, afiş ve yazı bölümleri.
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasColumn('vendors', 'store_color')) {
            $schema->addColumn('vendors', fn(Blueprint $t) => $t->string('store_color', 7)->default(''));
        }
        if (!$schema->hasTable('vendor_store_blocks')) {
            $schema->create('vendor_store_blocks', function (Blueprint $t) {
                $t->id();
                $t->foreignId('vendor_id')->index();
                $t->string('type', 12);
                $t->string('title', 80)->default('');
                $t->string('source', 20)->default('');
                $t->string('value', 500)->default('');
                $t->foreignId('media_id');
                $t->string('link', 255)->default('');
                $t->integer('sort')->default(0);
                $t->boolean('active')->default(1);
                $t->timestamps();
            });
        }
    },
    'down' => function (Schema $schema) {
        $schema->drop('vendor_store_blocks');
    },
];
