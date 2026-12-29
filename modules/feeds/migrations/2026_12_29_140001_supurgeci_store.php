<?php
declare(strict_types=1);

use Sp\Core\Database\Schema;

// Süpürgeci mağazası (Yakup, 29 Aralık): "firma olarak süpürgeciyi ekle ve süpürgecinin ürünlerinden sadece robot süpürge ve dikey
// süpürgeleri süpürgeci olarak ekleyebilirsin. normal site fiyatları üzerinden".
// Onaylı bir satıcı mağazası ve Süpürgeci'nin ürün beslemesinden (/feed/urunler.xml; gerçek stok adedi taşır) günde bir aktarım kurulur. Kategori kuralı yalnızca
// "Robot Süpürgeler" ve "Dikey Süpürgeler" kategorilerini alır; yedek parça ve temizlik malzemeleri aktarılmaz. Fiyat ve stok
// beslemedeki gibidir (ek kâr yok). Ad başındaki "Süpürgeci" atılır (mağaza adı zaten görünür). Ürünler ilk zamanlanmış görevde gelir; vergi, IBAN ve iletişim bilgilerini yönetim doldurur.
// Mağaza zaten varsa (aynı adres) hiçbir şey yapılmaz; silinmişse yeniden kurulmaz.
return [
    'up' => function (Schema $schema) {
        $db = $schema->db();
        if (!$db->tableExists('vendors') || !$db->tableExists('import_sources') || !$schema->hasColumn('vendors', 'auto_approve')) {
            return;
        }
        if ($db->value("SELECT id FROM vendors WHERE slug = 'supurgeci'") || $db->value("SELECT id FROM import_sources WHERE url LIKE '%supurgeci.com.tr/feed/%'")) {
            return;
        }
        $now = $db->now();
        do {
            $code = strtoupper(substr(bin2hex(random_bytes(6)), 0, 8));
        } while ($db->value('SELECT id FROM vendors WHERE invite_code = ?', [$code]));
        $vid = $db->insert('vendors', [
            'slug' => 'supurgeci', 'name' => 'Süpürgeci', 'type' => 'company', 'legal_name' => '', 'tax_office' => '', 'tax_number' => '', 'mersis' => '', 'kep' => '',
            'iban' => '', 'iban_holder' => '', 'contact_name' => '', 'email' => '', 'phone' => '', 'city' => '', 'district' => '', 'address' => '', 'main_category_id' => 0,
            'logo_id' => 0, 'about' => 'Robot süpürge ve dikey süpürge mağazası.', 'status' => 'approved', 'status_reason' => '', 'free_shipping_limit' => 0, 'is_platform' => 0,
            'contract_version' => '', 'contract_ip' => '', 'approved_at' => $now, 'approved_by' => 0, 'invite_code' => $code, 'invited_by' => 0, 'auto_approve' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $options = [
            'currency' => 'TRY', 'prices_include_vat' => 1, 'default_vat' => 20, 'price_base' => 'price', 'default_percent' => 0, 'default_fixed' => 0, 'rounding' => 'none',
            'compare_mode' => 'source', 'compare_percent' => 0, 'decimal' => '', 'create_new' => 1, 'update_price' => 1, 'update_stock' => 1, 'update_info' => 0,
            'in_stock_qty' => 1, 'min_stock' => 0, 'price_guard' => 1, 'missing' => 'stock0', 'stock_binary' => 'no',
            'strip_name_prefix' => 'Süpürgeci',
            'path_rules' => [
                ['from' => 'Robot Süpürgeler', 'to' => 'Elektrikli Ev Aletleri > Robot Süpürge', 'default' => 'Robot Süpürge > Haritalamalı Robot Süpürge'],
                ['from' => 'Dikey Süpürgeler', 'to' => 'Elektrikli Ev Aletleri > Dikey Süpürge'],
            ],
        ];
        $db->insert('import_sources', [
            'name' => 'Süpürgeci ürün beslemesi (robot ve dikey süpürgeler)', 'type' => 'auto', 'url' => 'https://www.supurgeci.com.tr/feed/urunler.xml', 'file_path' => '',
            'supplier' => '', 'item_path' => '', 'mapping' => '{}', 'category_map' => '{}', 'rules' => '[]', 'options' => json_encode($options, JSON_UNESCAPED_UNICODE),
            'detected' => '{}', 'schedule_minutes' => 1440, 'active' => 1, 'last_status' => '', 'vendor_id' => $vid, 'created_at' => $now, 'updated_at' => $now,
        ]);
    },
    'down' => function (Schema $schema) {
    },
];
