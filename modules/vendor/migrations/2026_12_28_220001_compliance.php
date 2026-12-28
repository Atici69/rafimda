<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Uyum: silinmeyen karar kaydı, ödeme bekletme, kalıcı kapatma, belge süresi, marka yetkisi
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasTable('vendor_decisions')) {
            // Pazaryeri kararları (onay, ret, askı, kapatma, ürün kararı, şikâyet, ödeme bekletme...): yalnızca eklenir, silinmez
            $schema->create('vendor_decisions', function (Blueprint $t) {
                $t->id();
                $t->foreignId('vendor_id')->index();
                $t->foreignId('product_id');
                $t->string('kind', 30);          // vendor | product | complaint | payout | document | brand | iban
                $t->string('decision', 40);      // approved | rejected | suspended | banned | hold | release | restricted ...
                $t->text('reason');
                $t->string('ref', 60);
                $t->foreignId('user_id');        // 0: sistem
                $t->string('ip', 45);
                $t->dateTime('created_at')->nullable();
            });
        }
        $cols = [
            ['vendors', 'payout_hold', fn(Blueprint $t) => $t->boolean('payout_hold')],
            ['vendors', 'payout_hold_reason', fn(Blueprint $t) => $t->string('payout_hold_reason', 255)],
            ['vendors', 'docs_expired', fn(Blueprint $t) => $t->boolean('docs_expired')],
            ['vendor_documents', 'expires_at', fn(Blueprint $t) => $t->date('expires_at')->nullable()],
            ['vendor_documents', 'reminded_at', fn(Blueprint $t) => $t->dateTime('reminded_at')->nullable()],
            ['vendor_documents', 'replaced', fn(Blueprint $t) => $t->boolean('replaced')],
            ['brands', 'restricted', fn(Blueprint $t) => $t->boolean('restricted')],   // yalnızca yetkili satıcılar satabilir
        ];
        foreach ($cols as [$table, $col, $def]) {
            if ($schema->hasTable($table) && !$schema->hasColumn($table, $col)) {
                $schema->addColumn($table, $def);
            }
        }
        if (!$schema->hasTable('brand_authorizations')) {
            $schema->create('brand_authorizations', function (Blueprint $t) {
                $t->id();
                $t->foreignId('vendor_id')->index();
                $t->foreignId('brand_id')->index();
                $t->string('role', 12);                         // owner (marka sahibi) | authorized (yetkili satıcı)
                $t->string('status', 12)->default('pending');   // pending | approved | rejected
                $t->string('document_path', 120);
                $t->string('document_mime', 60);
                $t->date('expires_at')->nullable();
                $t->text('note');
                $t->text('reason');
                $t->foreignId('decided_by');
                $t->dateTime('decided_at')->nullable();
                $t->timestamps();
            });
        }
    },
    'down' => function (Schema $schema) {
        $schema->drop('brand_authorizations');
    },
];
