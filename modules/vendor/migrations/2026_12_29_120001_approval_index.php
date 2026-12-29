<?php
declare(strict_types=1);

use Sp\Core\Database\Schema;

// Vitrin sorgularında sık kullanılan sıralama ve süzme sütunlarına indeks: satıcı ürünlerinin onay durumu.
// Varsa atlanır (MySQL'de CREATE INDEX IF NOT EXISTS yok; aynı adlı indeks hatası yutulur).
return [
    'up' => function (Schema $schema) {
        $db = $schema->db();
        $idx = [
            'products_approval_status_ix' => ['products', ['approval_status']],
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
        foreach (['products_approval_status_ix'] as $name) {
            try {
                $db->pdo()->exec($db->driver() === 'sqlite' ? 'DROP INDEX IF EXISTS ' . $db->ident($name) : 'DROP INDEX ' . $db->ident($name) . ' ON ' . $db->ident('products'));
            } catch (\PDOException) {
            }
        }
    },
];
