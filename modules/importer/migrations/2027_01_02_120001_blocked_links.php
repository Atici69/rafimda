<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Yönetimden toplu silinen aktarım ürünleri bir daha eklenmesin (Yakup, 2 Ocak 2027: "Bir daha getirmesin").
// Bağlantı kaydı kalır, blocked = 1 olur; beslemede yeni çıkan ürünler yine gelir.
return [
    'up' => function (Schema $schema) {
        if ($schema->hasTable('import_links') && !$schema->hasColumn('import_links', 'blocked')) {
            $schema->addColumn('import_links', fn(Blueprint $t) => $t->integer('blocked'));
        }
    },
];
