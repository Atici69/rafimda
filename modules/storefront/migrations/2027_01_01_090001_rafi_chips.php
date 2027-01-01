<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Rafi'nin hazır soruları: müşteri tek dokunuşla "İndirimli ürünler", "Çok satanlar" gibi soruları sorar; yanıt katalogdan gelir.
return [
    'up' => function (Schema $schema) {
        if ($schema->hasTable('rafi_chips')) {
            return;
        }
        $schema->create('rafi_chips', function (Blueprint $t) {
            $t->id();
            $t->string('label', 60);
            $t->string('kind', 20);
            $t->string('value', 120)->default('');
            $t->integer('sort')->default(0);
            $t->boolean('active')->default(1);
            $t->timestamps();
        });
        $db = app()->db();
        $now = $db->now();
        foreach ([['İndirimli ürünler', 'discounted', ''], ['Çok satanlar', 'bestseller', ''], ['Yeni gelenler', 'new', ''], ['En beğenilenler', 'top_rated', ''],
            ['Hızlı kargo', 'fast', ''], ['Kargo bedava', 'free_shipping', ''], ['1.000 TL altı', 'budget', '1000'], ['5.000 TL altı', 'budget', '5000']] as $i => [$label, $kind, $value]) {
            $db->insert('rafi_chips', ['label' => $label, 'kind' => $kind, 'value' => $value, 'sort' => ($i + 1) * 10, 'active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
    },
    'down' => function (Schema $schema) {
        $schema->drop('rafi_chips');
    },
];
