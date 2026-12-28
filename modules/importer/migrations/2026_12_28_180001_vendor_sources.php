<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Satıcıların kendi aktarım kaynakları: 0 = yönetimin kaynağı
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasColumn('import_sources', 'vendor_id')) {
            $schema->addColumn('import_sources', fn(Blueprint $t) => $t->foreignId('vendor_id')->index());
        }
        if (!$schema->hasColumn('import_links', 'variant_id')) {
            $schema->addColumn('import_links', fn(Blueprint $t) => $t->foreignId('variant_id'));
        }
    },
    'down' => function (Schema $schema) {
    },
];
