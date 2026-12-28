<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Pazaryeri: ürün sorusu ürünün satıcısına düşer (vendor_id), cevabı kimin verdiği (answered_by: '' yönetim | seller)
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasColumn('product_questions', 'vendor_id')) {
            $schema->addColumn('product_questions', fn(Blueprint $t) => $t->foreignId('vendor_id')->index());
        }
        if (!$schema->hasColumn('product_questions', 'answered_by')) {
            $schema->addColumn('product_questions', fn(Blueprint $t) => $t->string('answered_by', 12));
        }
        if ($schema->hasColumn('products', 'vendor_id')) {
            $schema->db()->query('UPDATE product_questions SET vendor_id = COALESCE((SELECT vendor_id FROM products WHERE products.id = product_questions.product_id), 0)');
        }
    },
    'down' => function (Schema $schema) {
    },
];
