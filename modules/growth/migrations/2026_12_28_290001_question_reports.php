<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Soru-cevap bildirme: aynı kişi bir kez bildirir; sınıra ulaşınca soru yayından kalkar ve yönetim inceler (durum: reported)
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasColumn('product_questions', 'reports')) {
            $schema->addColumn('product_questions', fn(Blueprint $t) => $t->integer('reports')->default(0));
        }
        if (!$schema->hasTable('question_reports')) {
            $schema->create('question_reports', function (Blueprint $t) {
                $t->id();
                $t->foreignId('question_id');
                $t->string('reporter', 64);
                $t->string('reason', 30);
                $t->dateTime('created_at')->nullable();
                $t->addIndex(['question_id', 'reporter'], true);
            });
        }
    },
    'down' => function (Schema $schema) {
        $schema->drop('question_reports');
    },
];
