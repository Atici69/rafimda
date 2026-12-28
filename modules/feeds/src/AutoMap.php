<?php
declare(strict_types=1);

namespace Sp\Modules\Feeds;

use Sp\Modules\Importer\Detector;

/**
 * Satıcı dosyasındaki alanları kendiliğinden tanır. Alan adı (Türkçe/İngilizce, yaygın site yazılımları ve pazaryeri Excel'leri)
 * ile örnek değer birlikte değerlendirilir. Hedefler sırayla doldurulur; önce ayırt edici olanlar (barkod, indirimli fiyat) alınır ki
 * "Piyasa satış fiyatı" yanlışlıkla satış fiyatı sayılmasın.
 */
final class AutoMap
{
    public const TARGETS = [
        'name' => 'Ürün adı', 'barcode' => 'Barkod', 'sku' => 'Stok kodu', 'price' => 'Satış fiyatı', 'sale_price' => 'İndirimli fiyat', 'compare_price' => 'Piyasa / liste fiyatı',
        'stock' => 'Stok', 'category' => 'Kategori', 'brand' => 'Marka', 'images' => 'Görseller', 'description' => 'Açıklama', 'short_description' => 'Kısa açıklama',
        'vat' => 'KDV oranı', 'currency' => 'Para birimi', 'group' => 'Varyant grubu (ana ürün / model kodu)', 'options' => 'Varyant seçenekleri (renk, beden…)',
        'external_id' => 'Ürün no', 'desi' => 'Desi', 'weight' => 'Ağırlık', 'model' => 'Model',
    ];
    public const MULTI = ['category', 'images', 'options'];

    /** hedef => [tam ad kalıbı, içinde geçen kalıp, dışlanan kalıp] (Detector::norm ile sadeleştirilmiş ada uygulanır) */
    private const RULES = [
        'barcode' => ['barkod|barkodno|barcode|gtin|gtin1[234]|ean|ean13|upc', 'barkod|barcode|gtin|ean13', ''],
        'group' => ['itemgroupid|groupid|parentid|parentsku|anaurunkodu|anaurunno|varyantgrubu|varyantgrupid|varyantgrupkodu|variantgroup|grupkodu|productgroupid|productmainid|mainproductcode|modelkodu|ebeveyn|parent|handle|urungrupkodu|urungrupid',
            'varyantgrup|variantgroup|anaurunkod|modelkodu', ''],
        'sale_price' => ['indirimlifiyat|indirimlifiyati|indirimlisatisfiyati|discountedprice|specialprice|saleprice|kampanyafiyati|kampanyalifiyat|pricespecial|salesprice', 'indirimli|discounted|saleprice|kampanyafiyat', ''],
        'compare_price' => ['piyasafiyati|piyasasatisfiyati|listefiyati|listprice|marketprice|psf|eskifiyat|oldprice|regularprice|originalprice|msrp|compareatprice|variantcompareatprice|ustucizilifiyat|pricelist',
            'piyasa|listefiyat|listprice|marketprice|compareatprice|ustucizili|eskifiyat', ''],
        'price' => ['fiyat|fiyati|price|satisfiyati|satisfiyat|sellingprice|price1|fiyat1|perakendefiyat|perakendefiyati|normalfiyat|normalfiyati|sonfiyat|variantprice|kdvdahilfiyat|kdvharicfiyat|webfiyati|birimfiyat|tutar',
            'satisfiyat|satilacakfiyat|sellingprice|fiyat|price', 'alis|bayi|toptan|maliyet|cost|purchase|dealer|buying|tarih|date|shipping|kargo|currency|doviz|birimi$'],
        'stock' => ['stok|stock|stokadedi|stokmiktari|stokadet|stockamount|stockquantity|quantity|qty|miktar|adet|bakiye|variantinventoryqty|inventory|availability|mevcut|envanter',
            'stokaded|stokmiktar|stockquantity|stockamount|inventoryqty|stokadet', 'kod|code|durum|status|birim|unit|no$|id$'],
        'vat' => ['kdv|kdvorani|kdvoran|vat|vatrate|tax|taxrate|vergi|vergiorani|kdvyuzde', 'kdvoran|vatrate|taxrate|vergioran', 'dahil|included|tutar'],
        'currency' => ['currency|currencycode|currencyabbr|parabirimi|doviz|dovizcinsi|dovizbirimi|pricecurrency|parabirimikodu|kur', 'parabirimi|currency|doviz', ''],
        'brand' => ['marka|markaadi|markaismi|brand|brandname|manufacturer|uretici|vendor', 'markaad|brandname', 'id$|kod'],
        'name' => ['urunadi|urunismi|urunad|isim|ad|adi|baslik|name|title|productname|label|urunbasligi|producttitle|stokadi', 'urunadi|urunismi|productname|urunbaslik', 'kategori|category|marka|brand|seo|varyant|variant|option|secenek|ozellik'],
        'short_description' => ['kisaaciklama|onyazi|onaciklama|shortdescription|summary|ozet|spot|shortdesc|altbaslik', 'kisaaciklama|shortdesc|onyazi', ''],
        'description' => ['aciklama|urunaciklamasi|urunaciklama|detay|detayaciklama|uzunaciklama|description|desc|details|detail|longdescription|icerik|content|body|bodyhtml',
            'aciklama|description|detay', 'seo|meta|kisa|short|kargo|garanti'],
        'images' => ['gorsel|gorseller|resim|resimler|image|images|imageurl|imagelink|additionalimagelink|picture|pictures|foto|fotograf|img|imgitem|imagesrc|photo|resimurl|buyukresim|mainimage',
            'gorsel|resim|image|picture|foto|img', 'alt|adet|count|position|sira|id$'],
        'category' => ['kategori|kategoriadi|kategoriismi|kategoriler|kategoriagaci|kategoritree|kategoriyolu|category|categoryname|categorypath|categorytree|categories|producttype|googleproductcategory|anakategori|altkategori|maincategory|subcategory|topcategory|type|tur',
            'kategori|category|producttype', 'id$|kod|code|seo|url|link'],
        'sku' => ['stokkodu|stokkod|sku|stokkodusku|variantsku|stockcode|urunkodu|productcode|saticistokkodu|kod|code|wscode|mpn|stokno|stockno|ureticikodu|merchantsku|referans',
            'stokkodu|stockcode|urunkodu|variantsku|productcode', ''],
        'external_id' => ['id|urunid|urunkartiid|urunno|productid|itemid|kimlik|uid|recordid|productno|varyasyonid|variantid|entityid', '', ''],
        'desi' => ['desi|hacimselagirlik|volumetricweight|kargodesi', 'desi', ''],
        'weight' => ['agirlik|kg|weight|shippingweight|kiloagirlik|kargoagirligi', 'agirlik|weight', 'birim|unit'],
        'model' => ['model|modelno|modeladi', '', ''],
    ];

    /** Tek başına seçenek sayılan alanlar => görünen ad */
    private const OPTIONS = [
        'renk' => 'Renk', 'renkadi' => 'Renk', 'urunrengi' => 'Renk', 'webcolor' => 'Renk', 'color' => 'Renk', 'colour' => 'Renk', 'colorname' => 'Renk',
        'beden' => 'Beden', 'urunbedeni' => 'Beden', 'size' => 'Beden', 'bedenadi' => 'Beden', 'numara' => 'Numara', 'ayakkabinumarasi' => 'Numara',
        'boyut' => 'Boyut', 'ebat' => 'Boyut', 'boyutebat' => 'Boyut', 'olcu' => 'Boyut', 'varyant' => 'Seçenek', 'secenek' => 'Seçenek', 'variant' => 'Seçenek',
        'type1' => 'Seçenek 1', 'type2' => 'Seçenek 2', 'type3' => 'Seçenek 3', 'secenek1' => 'Seçenek 1', 'secenek2' => 'Seçenek 2', 'varyant1' => 'Seçenek 1', 'varyant2' => 'Seçenek 2',
        'hafiza' => 'Hafıza', 'dahilihafiza' => 'Hafıza', 'kapasite' => 'Kapasite', 'paketadedi' => 'Paket',
    ];

    public static function optionLabel(string $key): string
    {
        return self::OPTIONS[Detector::norm($key)] ?? mb_convert_case((string) preg_replace('~^.*[/@]~', '', $key), MB_CASE_TITLE, 'UTF-8');
    }

    /**
     * @param list<array<string, mixed>> $samples düz ürünler
     * @param string $skipPrefix varyant düğümünün yolu (içindeki alanlar ana ürüne eşlenmez)
     * @return array<string, string|list<string>>
     */
    public static function detect(array $samples, string $skipPrefix = ''): array
    {
        $keys = [];
        foreach ($samples as $s) {
            foreach ($s as $k => $v) {
                $k = (string) $k;
                if ($k === '' || $k[0] === '_' || ($skipPrefix !== '' && ($k === $skipPrefix || str_starts_with($k, $skipPrefix . '/') || str_starts_with($k, $skipPrefix . '@')))) {
                    continue;
                }
                $keys[$k] ??= [];
                foreach (Detector::values($v) as $x) {
                    if (count($keys[$k]) < 8 && trim($x) !== '') {
                        $keys[$k][] = trim($x);
                    }
                }
            }
        }
        $map = [];
        $used = [];
        foreach (self::RULES as $target => [$exact, $part, $not]) {
            $scores = [];
            foreach ($keys as $k => $vals) {
                $k = (string) $k;
                if (isset($used[$k])) {
                    continue;
                }
                $n = (string) preg_replace('/(tl|try)$/', '', Detector::norm(str_contains($k, '/') && !str_contains($k, ' ') ? $k : str_replace('/', ' ', $k)));
                $plain = (string) preg_replace('/\d+$/', '', (string) preg_replace('/(kdvdahil|kdvharic)$/', '', $n));   // "Görsel 3", "Fiyat (KDV dahil)"
                if ($not !== '' && preg_match("~($not)~", $n)) {
                    continue;
                }
                $score = preg_match("~^($exact)$~", $n) ? 100 : (preg_match("~^($exact)$~", $plain) ? 95 : ($part !== '' && preg_match("~($part)~", $n) ? 60 : 0));
                if ($score === 0) {
                    continue;
                }
                $score += self::fits($target, $vals) - 6 * substr_count($k, '/') - (str_contains($k, '@') ? 3 : 0);
                if ($score >= 40) {
                    $scores[$k] = $score;
                }
            }
            if (!$scores) {
                continue;
            }
            arsort($scores);
            if (in_array($target, self::MULTI, true)) {
                $list = array_map('strval', array_keys($scores));
                sort($list, SORT_NATURAL);
                if ($target === 'category') {
                    $list = self::categoryFields($list, $keys);
                }
                $map[$target] = $list;
                foreach (array_keys($scores) as $k) {
                    $used[$k] = true;
                }
            } else {
                $map[$target] = (string) array_key_first($scores);
                $used[$map[$target]] = true;
            }
        }
        // tek fiyat alanı "indirimli" ya da "piyasa" adıyla geldiyse satış fiyatı odur
        if (!isset($map['price'])) {
            foreach (['sale_price', 'compare_price'] as $t) {
                if (isset($map[$t])) {
                    $map['price'] = $map[$t];
                    unset($map[$t]);
                    break;
                }
            }
        }
        $opts = [];
        foreach ($keys as $k => $vals) {
            if (!isset($used[$k]) && $vals && isset(self::OPTIONS[Detector::norm(str_replace(['/', ' '], '', str_contains((string) $k, ' ') ? (string) $k : (string) preg_replace('~^.*/~', '', (string) $k)))])) {
                $opts[] = (string) $k;
            }
        }
        if ($opts) {
            $map['options'] = $opts;
        }
        return $map;
    }

    /** Değer bu hedefe uyuyor mu? Uymuyorsa puan eşiğin altına düşer. @param list<string> $vals */
    private static function fits(string $target, array $vals): int
    {
        if (!$vals) {
            return -20;
        }
        $v = $vals[0];
        $num = Detector::number($v);
        return match ($target) {
            'price', 'sale_price', 'compare_price' => $num !== null && !preg_match('/[a-zçğıöşü]{4,}/iu', $v) ? 10 : -100,
            'stock' => preg_match('/^-?\d+([.,]\d+)?(\s*(adet|ad))?$/iu', $v) ? 20 : (preg_match('/^(in ?stock|out of stock|in_stock|out_of_stock|var|yok|stokta.*|mevcut|tükendi|true|false|evet|hayır)$/iu', $v) ? 10 : -100),
            'vat' => $num !== null && $num >= 0 && $num <= 30 ? 10 : -100,
            'images' => preg_match('~^(https?:)?//~i', $v) ? 10 : -100,
            'barcode' => preg_match('/^[0-9A-Za-z.\-]{6,40}$/', $v) ? 10 : -30,
            'currency' => preg_match('/^(TRY|TL|USD|EUR|GBP|YTL|\$|€|£|₺|DOLAR|EURO)$/iu', $v) ? 10 : -100,
            'name' => preg_match('/\p{L}{2,}/u', $v) && !preg_match('~^https?://~', $v) ? 10 : -100,
            'desi', 'weight' => $num !== null ? 5 : -100,
            'category' => preg_match('/\p{L}{2,}/u', $v) ? 5 : -100,
            default => 5,
        };
    }

    /** Hem tam yol ("A > B > C") hem ayrı ayrı kategori alanları varsa tam yolu kullan. @param list<string> $list @return list<string> */
    private static function categoryFields(array $list, array $keys): array
    {
        foreach ($list as $k) {
            foreach ($keys[$k] as $v) {
                if (preg_match('~\s*(>|»|/)\s*~u', $v)) {
                    return [$k];
                }
            }
        }
        // google_product_category gibi yabancı ağaçlar, sitenin kendi kategorisi varken kullanılmaz
        $own = array_values(array_filter($list, fn($k) => !str_contains(Detector::norm($k), 'google')));
        $rank = fn(string $k) => match (true) {
            (bool) preg_match('/^(ana|main|top)/', Detector::norm($k)) => 0,
            (bool) preg_match('/^(alt|sub)/', Detector::norm($k)) => 2,
            default => 1,
        };
        $list = $own ?: $list;
        usort($list, fn($a, $b) => [$rank($a), $a] <=> [$rank($b), $b]);
        return $list;
    }
}
