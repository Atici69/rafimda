<?php
declare(strict_types=1);

use Sp\Core\Database\Schema;

// Vitrin sorgularında sık kullanılan sıralama ve süzme sütunlarına indeks: çok satanlar ve yeni gelenler.
// Varsa atlanır (MySQL'de CREATE INDEX IF NOT EXISTS yok; aynı adlı indeks hatası yutulur).
return [
    'up' => function (Schema $schema) {
        $db = $schema->db();
        $idx = [
            'products_active_sold_count_ix' => ['products', ['active', 'sold_count']],
            'products_active_created_at_ix' => ['products', ['active', 'created_at']],
        ];
        foreach ($idx as $name => [$table, $cols]) {
            if (!$db->tableExists($table)) {
                continue;
            }
            foreach ($cols as $c) {
                if (!$schema->hasColumn($table, $c)) {
                    continue 2;
                }
            }
            try {
                $db->pdo()->exec('CREATE INDEX ' . $db->ident($name) . ' ON ' . $db->ident($table) . ' (' . implode(', ', array_map(fn($c) => $db->ident($c), $cols)) . ')');
            } catch (\PDOException) {
                // indeks zaten var
            }
        }
    },
    'down' => function (Schema $schema) {
        $db = $schema->db();
        foreach (['products_active_sold_count_ix', 'products_active_created_at_ix'] as $name) {
            try {
                $db->pdo()->exec($db->driver() === 'sqlite' ? 'DROP INDEX IF EXISTS ' . $db->ident($name) : 'DROP INDEX ' . $db->ident($name) . ' ON ' . $db->ident('products'));
            } catch (\PDOException) {
            }
        }
    },
];
