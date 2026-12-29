<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Ücretli vitrin (Yakup, 29 Aralık): satıcı sabit ücretli paket alır, paket süresince ürünleri ana sayfada "Öne çıkan mağaza
// ürünleri" bandında ya da seçtiği kategorinin liste sayfasında "Sponsorlu" etiketiyle sırayla gösterilir. Paketler ve kategori
// fiyat çarpanları yönetimden düzenlenir; varsayılan fiyatlar onayına sunuldu.
return [
    'up' => function (Schema $schema) {
        $db = $schema->db();
        if (!$schema->hasTable('showcase_packages')) {
            $schema->create('showcase_packages', function (Blueprint $t) {
                $t->id();
                $t->string('placement', 12)->default('home');   // home (ana sayfa) | category (kategori; fiyat çarpanla değişir)
                $t->string('name', 120);
                $t->integer('days');
                $t->decimal('price');
                $t->boolean('active')->default(true);
                $t->integer('sort')->default(0);
                $t->timestamps();
            });
            $rows = [['home', 15, 7500, 'ana sayfa vitrini'], ['home', 20, 10000, 'ana sayfa vitrini'], ['home', 30, 14000, 'ana sayfa vitrini'],
                ['category', 15, 2500, 'kategori sponsorluğu'], ['category', 20, 3250, 'kategori sponsorluğu'], ['category', 30, 4500, 'kategori sponsorluğu']];
            foreach ($rows as $i => [$place, $days, $price, $label]) {
                $db->insert('showcase_packages', ['placement' => $place, 'name' => "$days günlük $label", 'days' => $days, 'price' => $price, 'active' => 1, 'sort' => $i,
                    'created_at' => $db->now(), 'updated_at' => $db->now()]);
            }
        }
        if (!$schema->hasTable('showcase_campaigns')) {
            $schema->create('showcase_campaigns', function (Blueprint $t) {
                $t->id();
                $t->foreignId('vendor_id')->index();
                $t->foreignId('package_id');
                $t->string('placement', 12)->default('home')->index();
                $t->foreignId('category_id')->index();      // kategori sponsorluğunda: kategori (alt kategorileri de kapsar)
                $t->string('package_name', 120);
                $t->integer('days');
                $t->decimal('price');
                $t->string('pay_method', 12);                  // balance (satıcı bakiyesi) | bank (havale/EFT)
                $t->string('payment_ref', 120);
                $t->string('status', 20)->default('pending')->index();   // awaiting_payment | pending | approved | ended | cancelled | rejected
                $t->dateTime('starts_at')->nullable()->index();
                $t->dateTime('ends_at')->nullable()->index();
                $t->integer('cursor')->default(0);             // sıradaki ürün (bütün ürünler sırayla gösterilir)
                $t->integer('impressions')->default(0);
                $t->integer('clicks')->default(0);
                $t->integer('sales_count')->default(0);
                $t->decimal('sales_amount')->default(0);
                $t->decimal('refunded')->default(0);
                $t->string('note', 255);
                $t->foreignId('created_by');
                $t->foreignId('decided_by');
                $t->dateTime('decided_at')->nullable();
                $t->timestamps();
            });
        }
        if (!$schema->hasTable('showcase_category_rates')) {
            // kategori fiyat çarpanı: kategori sponsorluğu paket fiyatı × çarpan; çarpanı olmayan kategori üst kategorininkini kullanır
            $schema->create('showcase_category_rates', function (Blueprint $t) {
                $t->id();
                $t->foreignId('category_id')->unique();
                $t->decimal('multiplier')->default(1);
                $t->timestamps();
            });
        }
        // ana sayfa bölümü: ilk ürün vitrininden önce (yoksa sona); yönetim yerini değiştirebilir, kapatabilir
        if ($db->tableExists('home_sections') && !$db->value("SELECT id FROM home_sections WHERE type = 'showcase'")) {
            $at = $db->value("SELECT MIN(sort) FROM home_sections WHERE type = 'products'");
            if ($at === null) {
                $at = (int) $db->value('SELECT COALESCE(MAX(sort), 0) + 1 FROM home_sections');
            } else {
                $db->query('UPDATE home_sections SET sort = sort + 1 WHERE sort >= ?', [(int) $at]);
            }
            $db->insert('home_sections', ['type' => 'showcase', 'title' => 'Öne çıkan mağaza ürünleri', 'config' => json_encode(['limit' => 12]), 'sort' => (int) $at, 'active' => 1]);
        }
    },
    'down' => function (Schema $schema) {
        $db = $schema->db();
        if ($db->tableExists('home_sections')) {
            $db->query("DELETE FROM home_sections WHERE type = 'showcase'");
        }
        $schema->drop('showcase_category_rates');
        $schema->drop('showcase_campaigns');
        $schema->drop('showcase_packages');
    },
];
