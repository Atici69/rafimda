<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema) {
        $schema->create('support_tickets', function (Blueprint $t) {
            $t->id();
            $t->string('number', 20)->unique();                 // DST-000123
            $t->string('token', 40)->unique();                  // üye olmayan müşterinin gizli takip bağlantısı
            $t->string('kind', 10)->index();                    // customer | seller
            $t->foreignId('customer_id')->index();
            $t->foreignId('vendor_id')->index();
            $t->foreignId('order_id');
            $t->string('name', 120);
            $t->string('email', 190);
            $t->string('category', 30);
            $t->string('subject', 190);
            $t->string('status', 20)->default('open')->index();  // open | answered | waiting | closed
            $t->string('priority', 10)->default('normal');       // normal | high
            $t->foreignId('assigned_to');
            $t->dateTime('due_at')->nullable();                  // ilk yanıt hedefi
            $t->dateTime('first_reply_at')->nullable();
            $t->dateTime('last_message_at')->nullable();
            $t->dateTime('closed_at')->nullable();
            $t->timestamps();
        });
        $schema->create('support_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->index();
            $t->string('author', 10);                            // customer | seller | staff
            $t->foreignId('user_id');
            $t->string('author_name', 120);
            $t->text('body');
            $t->text('attachments');                             // JSON: [{path, name, mime}] gizli klasörde
            $t->boolean('internal');                             // yalnızca ekibin gördüğü not
            $t->dateTime('created_at')->nullable();
        });
        $schema->create('announcements', function (Blueprint $t) {
            $t->id();
            $t->string('audience', 10)->default('sellers');
            $t->string('title', 190);
            $t->text('body');
            $t->boolean('important');
            $t->integer('emailed');                              // e-posta gönderilen satıcı sayısı
            $t->foreignId('created_by');
            $t->dateTime('published_at')->nullable();
            $t->timestamps();
        });
        $schema->create('announcement_reads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('announcement_id');
            $t->foreignId('vendor_id');
            $t->dateTime('read_at')->nullable();
            $t->addIndex(['announcement_id', 'vendor_id'], true);
        });
    },
    'down' => function (Schema $schema) {
        foreach (['announcement_reads', 'announcements', 'support_messages', 'support_tickets'] as $t) {
            $schema->drop($t);
        }
    },
];
