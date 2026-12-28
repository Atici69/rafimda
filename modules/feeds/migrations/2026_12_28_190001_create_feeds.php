<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema) {
        // Satıcının kendi sitesine ürün çektiği gizli adresler
        $schema->create('vendor_feeds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vendor_id')->index();
            $t->string('name', 120);
            $t->string('token', 64)->unique();
            $t->string('format', 12)->default('xml');       // xml | google | xlsx | csv
            $t->boolean('only_stock');
            $t->decimal('percent', 6, 2);                   // satıcının kendi sitesindeki fiyat farkı (%)
            $t->boolean('active')->default(1);
            $t->integer('hits');
            $t->dateTime('last_hit_at')->nullable();
            $t->timestamps();
        });
        // Öğrenen kategori eşleme: satıcıların elle seçtiği eşleşmeler (kaynak kategori yolu → Rafımda kategorisi)
        $schema->create('feed_category_memory', function (Blueprint $t) {
            $t->id();
            $t->string('path_key', 190);
            $t->foreignId('vendor_id');
            $t->foreignId('category_id');
            $t->dateTime('updated_at')->nullable();
            $t->addIndex(['path_key', 'vendor_id'], true, 'feed_cat_memory_uq');
        });
        if (!$schema->hasColumn('product_variants', 'seller_sku')) {
            $schema->addColumn('product_variants', fn(Blueprint $t) => $t->string('seller_sku', 80));
            $schema->db()->pdo()->exec('CREATE INDEX product_variants_barcode_idx ON product_variants (barcode)');
        }
    },
    'down' => function (Schema $schema) {
        $schema->drop('feed_category_memory');
        $schema->drop('vendor_feeds');
    },
];
