<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Kargoya veriliş süresi, son kargo tarihi, şikâyetler, iki adımlı giriş, IBAN değişikliği onayı, günlük mutabakat, paket desisi
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasColumn('vendors', 'ship_days')) {
            $schema->addColumn('vendors', fn(Blueprint $t) => $t->integer('ship_days')->default(2));   // varsayılan kargoya veriliş (iş günü)
        }
        if (!$schema->hasColumn('products', 'ship_days')) {
            $schema->addColumn('products', fn(Blueprint $t) => $t->integer('ship_days'));               // 0 = satıcının varsayılanı
        }
        if (!$schema->hasColumn('vendor_orders', 'ship_by')) {
            $schema->addColumn('vendor_orders', fn(Blueprint $t) => $t->dateTime('ship_by')->nullable()); // son kargoya veriliş tarihi
        }
        if (!$schema->hasTable('complaints')) {
            $schema->create('complaints', function (Blueprint $t) {
                $t->id();
                $t->string('number', 20)->unique();
                $t->foreignId('product_id')->index();
                $t->foreignId('vendor_id')->index();
                $t->foreignId('customer_id');
                $t->string('name', 160);
                $t->string('email', 190);
                $t->string('reason', 30);                   // counterfeit | ip | misleading | prohibited | price | other
                $t->text('detail');
                $t->string('file_path', 120);               // isteğe bağlı ekran görüntüsü / belge (gizli klasör)
                $t->string('file_mime', 60);
                $t->string('status', 20)->default('open')->index();   // open | forwarded | answered | resolved | rejected
                $t->text('seller_response');
                $t->dateTime('seller_due_at')->nullable();  // satıcının yanıt süresi
                $t->dateTime('answered_at')->nullable();
                $t->text('admin_note');                     // şikâyet edene giden karar açıklaması
                $t->boolean('product_removed');
                $t->string('ip', 45);
                $t->timestamps();
            });
        }
        // satıcı girişinde iki adımlı doğrulama (telefon) ve IBAN değişikliği onayı
        if (!$schema->hasColumn('vendor_users', 'phone')) {
            $schema->addColumn('vendor_users', function (Blueprint $t) {
                $t->string('phone', 30);
                $t->string('otp_hash', 64);
                $t->dateTime('otp_expires_at')->nullable();
                $t->integer('otp_attempts');
            });
        }
        if (!$schema->hasTable('vendor_change_requests')) {
            $schema->create('vendor_change_requests', function (Blueprint $t) {
                $t->id();
                $t->foreignId('vendor_id')->index();
                $t->string('field', 20);                    // iban
                $t->text('new_value');                      // JSON
                $t->text('old_value');                      // JSON
                $t->string('file_path', 120);
                $t->string('file_mime', 60);
                $t->string('status', 12)->default('pending');   // pending | approved | rejected
                $t->text('note');
                $t->foreignId('requested_by');
                $t->foreignId('decided_by');
                $t->dateTime('decided_at')->nullable();
                $t->timestamps();
            });
        }
        // ödeme kuruluşundan hesaba geçen paralar (günlük mutabakat için)
        if (!$schema->hasTable('vendor_settlements')) {
            $schema->create('vendor_settlements', function (Blueprint $t) {
                $t->id();
                $t->date('day')->index();
                $t->string('provider', 40);
                $t->decimal('amount');                      // hesaba geçen net tutar
                $t->decimal('fee');                         // ödeme kuruluşu kesintisi
                $t->string('note', 255);
                $t->foreignId('created_by');
                $t->dateTime('created_at')->nullable();
            });
        }
        if (!$schema->hasColumn('vendor_orders', 'desi')) {
            $schema->addColumn('vendor_orders', fn(Blueprint $t) => $t->decimal('desi', 8, 2));
        }
    },
    'down' => function (Schema $schema) {
        $schema->drop('vendor_settlements');
        $schema->drop('vendor_change_requests');
        $schema->drop('complaints');
    },
];
