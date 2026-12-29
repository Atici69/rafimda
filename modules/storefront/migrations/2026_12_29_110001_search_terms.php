<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Arama terimleri: popüler aramalar ve sonuçsuz aramalar raporu. Kimin aradığı tutulmaz.
return [
    'up' => function (Schema $schema) {
        if ($schema->hasTable('search_terms')) {
            return;
        }
        $schema->create('search_terms', function (Blueprint $t) {
            $t->id();
            $t->string('term', 100)->unique();
            $t->integer('hits')->default(0);
            $t->integer('results')->default(0);
            $t->boolean('hidden')->default(0);
            $t->dateTime('first_at');
            $t->dateTime('last_at')->index();
        });
    },
    'down' => function (Schema $schema) {
        $schema->drop('search_terms');
    },
];
