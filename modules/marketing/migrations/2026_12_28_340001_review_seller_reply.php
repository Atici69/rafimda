<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Ürün yorumuna satıcı yanıtı (yönetimin yanıtından ayrı)
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasColumn('product_reviews', 'seller_reply')) {
            $schema->addColumn('product_reviews', fn(Blueprint $t) => $t->text('seller_reply')->nullable());
        }
        if (!$schema->hasColumn('product_reviews', 'seller_replied_at')) {
            $schema->addColumn('product_reviews', fn(Blueprint $t) => $t->dateTime('seller_replied_at')->nullable());
        }
    },
    'down' => function (Schema $schema) {
    },
];
