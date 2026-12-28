<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Kategori özellikleri (renk, beden, ekran boyutu…) ve ürünlerin özellik değerleri; liste sayfasında kategoriye göre filtre
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasTable('category_attributes')) {
            $schema->create('category_attributes', function (Blueprint $t) {
                $t->id();
                $t->foreignId('category_id')->index();     // alt kategorilere de geçer
                $t->string('name', 120);
                $t->string('slug', 140);
                $t->string('type', 12)->default('select');  // select | multiselect | text | number
                $t->longText('options');                    // JSON: izin verilen değerler (seçmeli türlerde)
                $t->string('unit', 20);                     // sayısal değerde birim (inç, GB, W…)
                $t->boolean('required');
                $t->boolean('variant');                     // varyant oluşturan özellik (renk, beden)
                $t->boolean('filterable')->default(1);      // liste sayfasında filtre olarak görünür
                $t->integer('sort');
                $t->timestamps();
                $t->addIndex(['category_id', 'slug'], true, 'catattr_cat_slug_uq');
            });
        }
        if (!$schema->hasTable('product_attribute_values')) {
            $schema->create('product_attribute_values', function (Blueprint $t) {
                $t->id();
                $t->foreignId('product_id')->index();
                $t->foreignId('attribute_id');
                $t->string('value', 190);
                $t->string('value_slug', 190);
                $t->addIndex(['attribute_id', 'value_slug'], false, 'pav_attr_val_idx');
            });
        }
    },
    'down' => function (Schema $schema) {
        $schema->drop('product_attribute_values');
        $schema->drop('category_attributes');
    },
];
