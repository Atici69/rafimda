<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Satıcıya güven: satıcı soru-cevap, satıcı değerlendirmesi, mağaza takibi, satıcı puanı, iptali kimin yaptığı
return [
    'up' => function (Schema $schema) {
        $cols = [
            ['vendor_orders', 'cancelled_by', fn(Blueprint $t) => $t->string('cancelled_by', 12)],       // customer | seller | admin | system
            ['order_items', 'cancelled_by', fn(Blueprint $t) => $t->string('cancelled_by', 12)],
            ['vendors', 'score', fn(Blueprint $t) => $t->decimal('score', 4, 1)->nullable()],             // 0-10, az veriyle boş
            ['vendors', 'score_data', fn(Blueprint $t) => $t->text('score_data')],                       // JSON: bileşenler
            ['vendors', 'score_updated_at', fn(Blueprint $t) => $t->dateTime('score_updated_at')],
            ['vendors', 'follower_count', fn(Blueprint $t) => $t->integer('follower_count')],
        ];
        foreach ($cols as [$table, $col, $def]) {
            if ($schema->hasTable($table) && !$schema->hasColumn($table, $col)) {
                $schema->addColumn($table, $def);
            }
        }
        if ($schema->hasTable('product_questions') && $schema->hasColumn('product_questions', 'vendor_id')) {
            $schema->db()->query('UPDATE product_questions SET vendor_id = COALESCE((SELECT vendor_id FROM products WHERE products.id = product_questions.product_id), 0)');
        }
        if (!$schema->hasTable('vendor_reviews')) {
            $schema->create('vendor_reviews', function (Blueprint $t) {
                $t->id();
                $t->foreignId('vendor_order_id')->unique();     // paket başına bir değerlendirme
                $t->foreignId('vendor_id')->index();
                $t->foreignId('order_id');
                $t->foreignId('customer_id');
                $t->string('name', 120);
                $t->integer('rating');                          // 1-5
                $t->text('comment');
                $t->string('status', 12)->default('pending');   // pending | approved | rejected
                $t->text('reply');                              // satıcının cevabı
                $t->dateTime('replied_at')->nullable();
                $t->string('ip', 45);
                $t->timestamps();
            });
        }
        if (!$schema->hasTable('vendor_followers')) {
            $schema->create('vendor_followers', function (Blueprint $t) {
                $t->id();
                $t->foreignId('vendor_id');
                $t->foreignId('customer_id')->index();
                $t->dateTime('created_at')->nullable();
                $t->addIndex(['vendor_id', 'customer_id'], true);
            });
        }
    },
    'down' => function (Schema $schema) {
        $schema->drop('vendor_followers');
        $schema->drop('vendor_reviews');
    },
];
