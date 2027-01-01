<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Yorumlarda hangi satıcıdan alındığı ve "faydalı" oyu; Gemini ile yazılan yorum özeti ve özete verilen oy.
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasColumn('product_reviews', 'vendor_id')) {
            $schema->addColumn('product_reviews', fn(Blueprint $t) => $t->foreignId('vendor_id'));
        }
        if (!$schema->hasColumn('product_reviews', 'helpful_count')) {
            $schema->addColumn('product_reviews', fn(Blueprint $t) => $t->integer('helpful_count')->default(0));
        }
        if (!$schema->hasTable('review_votes')) {
            $schema->create('review_votes', function (Blueprint $t) {
                $t->id();
                $t->foreignId('review_id');
                $t->string('voter', 64);
                $t->dateTime('created_at')->nullable();
                $t->addIndex(['review_id', 'voter'], true);
            });
        }
        if (!$schema->hasTable('review_summaries')) {
            $schema->create('review_summaries', function (Blueprint $t) {
                $t->id();
                $t->foreignId('product_id')->unique();
                $t->text('summary');
                $t->integer('review_count')->default(0);
                $t->integer('helpful_yes')->default(0);
                $t->integer('helpful_no')->default(0);
                $t->dateTime('generated_at')->nullable();
            });
        }
        if (!$schema->hasTable('review_summary_votes')) {
            $schema->create('review_summary_votes', function (Blueprint $t) {
                $t->id();
                $t->foreignId('product_id');
                $t->string('voter', 64);
                $t->dateTime('created_at')->nullable();
                $t->addIndex(['product_id', 'voter'], true);
            });
        }
    },
    'down' => function (Schema $schema) {
        $schema->drop('review_summary_votes');
        $schema->drop('review_summaries');
        $schema->drop('review_votes');
    },
];
