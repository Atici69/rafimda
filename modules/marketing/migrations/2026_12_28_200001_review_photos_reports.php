<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Yorum fotoğrafları ve "yorumu bildir"
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasColumn('product_reviews', 'photos')) {
            $schema->addColumn('product_reviews', fn(Blueprint $t) => $t->text('photos'));        // JSON: medya yolları (en çok 3)
        }
        if (!$schema->hasColumn('product_reviews', 'reports')) {
            $schema->addColumn('product_reviews', fn(Blueprint $t) => $t->integer('reports'));    // bildirim sayısı
        }
        if (!$schema->hasTable('review_reports')) {
            $schema->create('review_reports', function (Blueprint $t) {
                $t->id();
                $t->foreignId('review_id');
                $t->string('reporter', 64);                      // müşteri no ya da IP özeti (aynı kişi bir kez bildirir)
                $t->string('reason', 30);
                $t->dateTime('created_at')->nullable();
                $t->addIndex(['review_id', 'reporter'], true);
            });
        }
    },
    'down' => function (Schema $schema) {
        $schema->drop('review_reports');
    },
];
