<?php
declare(strict_types=1);

use Sp\Core\Database\Schema;

// Rafımda'nın kendi tanıtım slider ve bannerları (Yakup, 29 Aralık): satıcıya ve müşteriye yönelik, çizimli görseller
// (modules/storefront/data/promo, lisans: docs/GORSEL-LISANSLARI.md). Yalnızca o yerde hiç slider yoksa eklenir;
// yönetimde Vitrin › Slider ve bannerlar bölümünden düzenlenir, kapatılır ya da silinir.
return [
    'up' => function (Schema $schema) {
        $db = $schema->db();
        if (!$db->tableExists('sliders') || !$db->tableExists('media') || !function_exists('app') || !app()->container->has('media')
            || !app()->config->get('storefront.seed_promo', true)) {
            return;
        }
        $dir = dirname(__DIR__) . '/data/promo';
        $media = app()->container->get('media');
        // dosya olduğu gibi yükleme klasörüne kopyalanır (görseller zaten WebP ve doğru boyutta; kurulumda görsel işleme yapılmaz)
        $store = function (string $file, string $alt) use ($media, $dir, $db): int {
            $src = "$dir/$file.webp";
            $info = is_file($src) ? @getimagesize($src) : false;
            if (!$info) {
                return 0;
            }
            $checksum = hash_file('sha256', $src);
            if ($id = (int) $db->value('SELECT id FROM media WHERE checksum = ?', [$checksum])) {
                return $id;
            }
            $rel = 'promo/' . $file . '-' . substr($checksum, 0, 8) . '.webp';
            $abs = $media->absPath($rel);
            if (!is_dir(dirname($abs)) && !@mkdir(dirname($abs), 0775, true) && !is_dir(dirname($abs))) {
                return 0;
            }
            if (!@copy($src, $abs)) {
                return 0;
            }
            return (int) $db->insert('media', ['path' => $rel, 'original_name' => "rafimda-$file.webp", 'mime' => 'image/webp', 'size' => (int) filesize($abs),
                'width' => (int) $info[0], 'height' => (int) $info[1], 'alt' => mb_substr($alt, 0, 255), 'checksum' => $checksum, 'source_url' => '',
                'user_id' => 0, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        };
        // [konum, dosya, başlık (görselde yazılı; sayfada alt metin), bağlantı, mobil görsel var mı, yazı sayfada mı, alt yazı]
        $slides = [
            ['hero', 'hero-1-rafimda', 'Rafında yoksa, Rafımda var! Güvenilir mağazalar, tek sepet, tek ödeme', '/urunler', true, false, ''],
            ['hero', 'hero-2-satici-ol', 'Satıcı ol, kazan: mağaza açmak ücretsiz, aidat ve abonelik yok', '/satici-ol', true, false, ''],
            ['hero', 'hero-3-davet', 'Satıcı davet et, ilk yıl %2 kazan; davetinle gelen satıcıya ilk 12 ay %8 komisyon', '/satici-paneli/davet', true, false, ''],
            ['hero', 'hero-4-guvenli', 'Güvenli alışveriş: kart bilgilerin saklanmaz, satıcıya ödeme ürün teslim edildikten sonra yapılır', '/sayfa/odeme-ve-kargo', true, false, ''],
            ['hero', 'hero-5-teklif', 'Tek sayfada en uygun teklif: aynı ürünü satan mağazaları yan yana gör', '/urunler', true, false, ''],
            ['band1', 'band1-sepet', 'Aradığını bul, beklemeden sepete ekle: farklı mağazaların ürünleri tek sepette', '/urunler', true, false, ''],
            ['band2', 'band2-magaza', 'Mağazanı bugün aç: başvuru ücretsiz, ürünlerini Excel ile toplu yükle', '/satici-ol', true, false, ''],
            ['band3', 'band3-vitrin', 'Ürünlerini vitrine çıkar: ana sayfada ve kategori sayfalarında 15, 20 ya da 30 gün öne çık', '/satici-ol', true, false, ''],
            ['campaign', 'banner-1-satici-ol', 'Satıcı ol, kazan', '/satici-ol', false, true, 'Ücretsiz mağaza, aidat yok'],
            ['campaign', 'banner-2-guvenli', 'Güvenli alışveriş', '/sayfa/odeme-ve-kargo', false, true, 'Kart bilgilerin saklanmaz'],
            ['campaign', 'banner-3-rafi', 'Rafi alışveriş asistanı', '/urunler', false, true, 'Ne aradığını yaz, Rafi önersin'],
            ['campaign', 'banner-4-davet', 'Davet et, kazan', '/satici-paneli/davet', false, true, 'Satıcı davet et, ilk yıl %2 kazan'],
        ];
        $skip = [];
        foreach (array_unique(array_column($slides, 0)) as $pos) {
            if ((int) $db->value('SELECT COUNT(*) FROM sliders WHERE position = ?', [$pos]) > 0) {
                $skip[$pos] = true;   // yönetim bu yere slider eklemiş: dokunma
            }
        }
        $hasAuto = $schema->hasColumn('sliders', 'mobile_auto');
        $sort = [];
        foreach ($slides as [$pos, $file, $title, $link, $mobile, $text, $sub]) {
            if (isset($skip[$pos])) {
                continue;
            }
            $mid = $store($file, $title);
            if (!$mid) {
                continue;
            }
            $mob = $mobile ? $store("$file-mobil", $title) : 0;
            $sort[$pos] = ($sort[$pos] ?? -1) + 1;
            $db->insert('sliders', ['position' => $pos, 'title' => $title, 'subtitle' => $sub, 'button_text' => '', 'link' => $link,
                'media_id' => $mid, 'mobile_media_id' => $mob, 'theme' => 'dark', 'show_text' => $text ? 1 : 0, 'sort' => $sort[$pos], 'active' => 1,
                'created_at' => $db->now(), 'updated_at' => $db->now()] + ($hasAuto ? ['mobile_auto' => 1] : []));
        }
    },
    'down' => function (Schema $schema) {
    },
];
