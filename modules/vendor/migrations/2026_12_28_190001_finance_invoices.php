<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Finans: satıcının pakete eklediği müşteri faturası, Rafımda'nın satıcıya aylık komisyon ve kargo faturası
return [
    'up' => function (Schema $schema) {
        $cols = [
            ['vendor_orders', 'invoice_number', fn(Blueprint $t) => $t->string('invoice_number', 40)],
            ['vendor_orders', 'invoice_path', fn(Blueprint $t) => $t->string('invoice_path', 190)],   // storage/private/vendor-invoices altında PDF
            ['vendor_orders', 'invoice_url', fn(Blueprint $t) => $t->string('invoice_url', 500)],     // ya da satıcının e-arşiv bağlantısı (https)
            ['vendor_orders', 'invoice_at', fn(Blueprint $t) => $t->dateTime('invoice_at')],
        ];
        foreach ($cols as [$table, $col, $def]) {
            if (!$schema->hasColumn($table, $col)) {
                $schema->addColumn($table, $def);
            }
        }
        if (!$schema->hasTable('vendor_invoices')) {
            $schema->create('vendor_invoices', function (Blueprint $t) {
                $t->id();
                $t->foreignId('vendor_id');
                $t->string('period', 7);                        // YYYY-MM
                $t->string('number', 40)->unique();             // Rafımda iç numarası (RFK-2026-12-00001)
                $t->decimal('commission_total');                // dönem komisyonu, iadeler düşülmüş (KDV dahil)
                $t->decimal('cargo_total');                     // dönem kargo bedeli (KDV dahil)
                $t->decimal('net_total');
                $t->decimal('vat_total');
                $t->decimal('grand_total');
                $t->string('status', 12)->default('draft');     // draft | issued | failed
                $t->string('provider', 30);                     // e-fatura entegratörü ya da manual
                $t->string('invoice_number', 40);               // GİB fatura numarası
                $t->string('uuid', 64);
                $t->string('pdf_path', 190);
                $t->string('pdf_url', 500);
                $t->text('error');
                $t->dateTime('issued_at')->nullable();
                $t->timestamps();
                $t->addIndex(['vendor_id', 'period'], true);
            });
        }
    },
    'down' => function (Schema $schema) {
        $schema->drop('vendor_invoices');
    },
];
