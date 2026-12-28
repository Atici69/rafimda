<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Siparişe özel ön bilgilendirme formu ve mesafeli satış sözleşmesi: sipariş anındaki metin değişmeden saklanır (kalıcı veri saklayıcı)
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasTable('order_documents')) {
            $schema->create('order_documents', function (Blueprint $t) {
                $t->id();
                $t->foreignId('order_id')->index();
                $t->string('kind', 20);                  // preinfo | contract
                $t->longText('html');
                $t->string('hash', 64);                  // metnin özeti: sonradan değiştirilmediği gösterilir
                $t->dateTime('created_at')->nullable();
                $t->addIndex(['order_id', 'kind'], true);
            });
        }
    },
    'down' => function (Schema $schema) {
        $schema->drop('order_documents');
    },
];
