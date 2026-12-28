<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Müşteri listeleri ("Listelerim"): favorilerden ayrı, adlandırılmış ürün listeleri; isterse bağlantıyla paylaşılır
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasTable('customer_lists')) {
            $schema->create('customer_lists', function (Blueprint $t) {
                $t->id();
                $t->foreignId('customer_id')->index();
                $t->string('name', 80);
                $t->boolean('is_public');
                $t->string('share_token', 40)->unique();
                $t->timestamps();
            });
        }
        if (!$schema->hasTable('customer_list_items')) {
            $schema->create('customer_list_items', function (Blueprint $t) {
                $t->id();
                $t->foreignId('list_id');
                $t->foreignId('product_id');
                $t->dateTime('created_at')->nullable();
                $t->addIndex(['list_id', 'product_id'], true);
            });
        }
    },
    'down' => function (Schema $schema) {
        $schema->drop('customer_list_items');
        $schema->drop('customer_lists');
    },
];
