<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Satıcının yazdığı yeni marka onaya düşer (brands.requested_by); risk uyarıları (ani fiyat düşüşü, hızlı büyüyen yeni mağaza)
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasColumn('brands', 'requested_by')) {
            $schema->addColumn('brands', fn(Blueprint $t) => $t->foreignId('requested_by'));
        }
        if (!$schema->hasTable('vendor_alerts')) {
            $schema->create('vendor_alerts', function (Blueprint $t) {
                $t->id();
                $t->foreignId('vendor_id')->index();
                $t->foreignId('product_id');
                $t->string('kind', 30);              // price_drop | fast_growth
                $t->string('message', 255);
                $t->string('status', 10);            // open | closed
                $t->foreignId('closed_by');
                $t->dateTime('closed_at')->nullable();
                $t->timestamps();
                $t->index(['status']);
            });
        }
    },
    'down' => function (Schema $schema) {
        $schema->drop('vendor_alerts');
    },
];
