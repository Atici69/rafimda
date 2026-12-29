<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Uyuşmazlık: satıcının reddettiği iade/değişim talebine müşteri itirazı, satıcı açıklaması, yönetim kararı.
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasTable('disputes')) {
            $schema->create('disputes', function (Blueprint $t) {
                $t->id();
                $t->foreignId('return_request_id')->index();
                $t->foreignId('order_id')->index();
                $t->foreignId('vendor_id')->index();
                $t->foreignId('customer_id');
                $t->text('reason');
                $t->text('seller_reply');
                $t->string('status', 20)->default('open')->index();   // open | resolved_customer | resolved_seller
                $t->text('decision_note');
                $t->foreignId('decided_by');
                $t->dateTime('replied_at')->nullable();
                $t->dateTime('decided_at')->nullable();
                $t->timestamps();
            });
        }
    },
    'down' => function (Schema $schema) {
        $schema->drop('disputes');
    },
];
