<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Tek ürün sayfasında çok satıcı (Yakup, 29 Aralık): aynı barkodlu ürünlerden yalnızca öne çıkan teklif (buybox = 1) listede görünür.
// Kurulumda bütün ürünler 1; gruplar ilk zamanlanmış görevde ve her fiyat/stok değişikliğinde seçilir. Geri dönüşte sütun bırakılır.
return [
    'up' => function (Schema $schema) {
        $db = $schema->db();
        if ($db->tableExists('products') && !$schema->hasColumn('products', 'buybox')) {
            $schema->addColumn('products', fn(Blueprint $t) => $t->boolean('buybox')->default(1));
            $db->query('UPDATE products SET buybox = 1');
            foreach (['products_barcode_ix' => 'barcode', 'products_buybox_ix' => 'buybox'] as $name => $col) {
                try {
                    $db->pdo()->exec('CREATE INDEX ' . $db->ident($name) . ' ON ' . $db->ident('products') . ' (' . $db->ident($col) . ')');
                } catch (\PDOException) {
                }
            }
        }
    },
    'down' => function (Schema $schema) {
    },
];
