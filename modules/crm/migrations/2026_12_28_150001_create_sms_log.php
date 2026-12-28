<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// SMS gönderim kaydı (firma, numaranın son dört hanesi, sonuç); eski tek firmalı SMS ayarları yeni firma bazlı ayarlara taşınır
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasTable('sms_log')) {
            $schema->create('sms_log', function (Blueprint $t) {
                $t->id();
                $t->string('provider', 20);
                $t->string('phone', 20);
                $t->string('kind', 20);       // otp | campaign | test | info
                $t->boolean('ok');
                $t->string('response', 255);
                $t->dateTime('created_at')->nullable()->index();
            });
        }
    },
    'down' => function (Schema $schema) {
        $schema->drop('sms_log');
    },
];
