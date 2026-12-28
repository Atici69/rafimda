<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Çok satıcılı pazaryeri: satıcılar, belgeler, satıcı personeli, alt siparişler, komisyon kuralları, cüzdan defteri, ödemeler
return [
    'up' => function (Schema $schema) {
        $schema->create('vendors', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 190)->unique();
            $t->string('name', 190);                        // mağaza adı (vitrinde görünen)
            $t->string('type', 12)->default('company');     // company (şirket) | sole (şahıs şirketi)
            $t->string('legal_name', 255);                  // ticari ünvan
            $t->string('tax_office', 120);
            $t->string('tax_number', 20)->index();
            $t->string('mersis', 20);
            $t->string('kep', 190);
            $t->string('iban', 34);
            $t->string('iban_holder', 255);
            $t->string('contact_name', 160);
            $t->string('email', 190)->index();
            $t->string('phone', 30);
            $t->string('city', 60);
            $t->string('district', 80);
            $t->text('address');
            $t->foreignId('main_category_id');              // başvuruda seçilen ana satış kategorisi (bilgi)
            $t->foreignId('logo_id');
            $t->text('about');
            $t->string('status', 16)->default('pending')->index();   // pending | approved | rejected | suspended
            $t->text('status_reason');                      // ret ya da askı sebebi (satıcıya gösterilir)
            $t->decimal('free_shipping_limit');             // 0 = Rafımda'nın genel sınırı
            $t->boolean('is_platform');                     // Rafımda'nın kendi mağazası
            $t->string('contract_version', 20);
            $t->dateTime('contract_accepted_at')->nullable();
            $t->string('contract_ip', 45);
            $t->dateTime('approved_at')->nullable();
            $t->foreignId('approved_by');
            $t->string('invite_code', 16)->unique();        // satıcının kendi davet kodu
            $t->foreignId('invited_by')->index();           // davet eden satıcı (Rafımda'nın kendi kodu = Rafımda mağazası)
            $t->timestamps();
        });
        $schema->create('vendor_documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vendor_id')->index();
            $t->string('kind', 30);                         // tax_plate | signature | trade_registry | id_card | other
            $t->string('original_name', 190);
            $t->string('path', 120);                        // storage/private/vendor-docs altında, rastgele ad
            $t->string('mime', 60);
            $t->integer('size');
            $t->dateTime('created_at')->nullable();
        });
        $schema->create('vendor_users', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vendor_id')->index();
            $t->string('email', 190)->unique();
            $t->string('password', 255);
            $t->string('name', 120);
            $t->string('role', 20)->default('owner');       // owner | manager | catalog | orders | finance
            $t->boolean('active')->default(1);
            $t->string('reset_token_hash', 64)->index();
            $t->dateTime('reset_expires_at')->nullable();
            $t->dateTime('last_login_at')->nullable();
            $t->timestamps();
        });
        $schema->create('vendor_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->index();
            $t->foreignId('vendor_id')->index();
            $t->string('number', 40)->unique();             // ana sipariş no + "-1", "-2"
            $t->string('status', 20)->default('pending')->index();   // pending | processing | shipped | delivered | cancelled | refunded
            $t->decimal('items_total');                     // KDV dahil ürün tutarı
            $t->decimal('shipping_total');                  // müşterinin bu paket için ödediği kargo
            $t->decimal('commission_total');
            $t->decimal('cargo_cost');                      // Rafımda anlaşmalı kargo bedeli (satıcıdan düşülür)
            $t->decimal('net_total');                       // satıcının hakedişi
            $t->string('carrier', 40);
            $t->string('tracking_number', 80);
            $t->string('cargo_code', 80);                   // gönderide kullanılan Rafımda anlaşma kodu
            $t->dateTime('shipped_at')->nullable();
            $t->dateTime('delivered_at')->nullable();
            $t->dateTime('cancelled_at')->nullable();
            $t->dateTime('payout_available_at')->nullable();
            $t->text('vendor_note');
            $t->timestamps();
        });
        $schema->create('vendor_commission_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('category_id')->unique();
            $t->decimal('rate', 5, 2);
            $t->timestamps();
        });
        // Cüzdan defteri: kayıtlar yalnızca eklenir, değiştirilmez ve silinmez. Bakiye = toplam.
        $schema->create('vendor_ledger', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vendor_id')->index();
            $t->foreignId('vendor_order_id');
            $t->foreignId('order_id');
            $t->string('type', 24);                         // sale | shipping_income | commission | cargo | refund | commission_reversal | shipping_reversal | payout | adjustment
            $t->decimal('amount');                          // + satıcı lehine, - satıcı aleyhine
            $t->dateTime('available_at')->nullable();       // bu tarihten sonra ödenebilir
            $t->foreignId('payout_id');
            $t->string('ref', 60)->unique();                // aynı kayıt iki kez yazılmasın (ör. vo:12:sale)
            $t->string('note', 255);
            $t->foreignId('created_by');
            $t->dateTime('created_at')->nullable();
            $t->addIndex(['vendor_id', 'available_at']);
        });
        $schema->create('vendor_payouts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vendor_id')->index();
            $t->decimal('amount');
            $t->string('iban', 34);
            $t->string('iban_holder', 255);
            $t->string('reference', 120);                   // banka işlem/dekont no
            $t->string('note', 255);
            $t->foreignId('created_by');
            $t->dateTime('created_at')->nullable();
        });

        if (!$schema->hasColumn('products', 'vendor_id')) {
            $schema->addColumn('products', function (Blueprint $t) {
                $t->foreignId('vendor_id')->index();
                $t->string('seller_sku', 80);
                $t->string('approval_status', 12)->default('approved');   // approved | pending | rejected
                $t->string('reject_reason', 255);
                $t->decimal('commission_rate', 5, 2)->default(-1);        // ürüne özel oran (-1 = kategori kuralı)
                $t->boolean('vendor_paused');                              // satıcı askıya alındığı için kapatıldı
            });
        }
        if (!$schema->hasColumn('order_items', 'vendor_id')) {
            $schema->addColumn('order_items', function (Blueprint $t) {
                $t->foreignId('vendor_id')->index();
                $t->foreignId('vendor_order_id');
                $t->decimal('commission_rate', 5, 2);
                $t->decimal('commission_amount');
                $t->boolean('vendor_restocked');                           // paket iptalinde stoğu geri eklendi
            });
        }
    },
    'down' => function (Schema $schema) {
        foreach (['vendor_payouts', 'vendor_ledger', 'vendor_commission_rules', 'vendor_orders', 'vendor_users', 'vendor_documents', 'vendors'] as $t) {
            $schema->drop($t);
        }
    },
];
