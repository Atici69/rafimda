<?php
declare(strict_types=1);

namespace Sp\Modules\Feeds;

use Sp\Modules\Importer\Detector;

/** Kendine özgü satır düzeni olan dosyaları (WooCommerce ve Shopify dışa aktarımı) ortak düzene çevirir; ad/değer çiftlerini okur. */
final class Formats
{
    /**
     * WooCommerce: "variable" satırı ana üründür, "variation" satırları Ebeveyn sütunuyla ona bağlanır.
     * Shopify: aynı Handle'a sahip satırlar tek üründür; ad yalnızca ilk satırda yazar.
     * @param array<string, mixed> $item @return array<string, mixed>
     */
    public static function normalize(array $item): array
    {
        $type = tr_lower(trim((string) ($item['Tür'] ?? $item['Type'] ?? '')));
        if ((isset($item['Ebeveyn']) || isset($item['Parent'])) && in_array($type, ['variable', 'variation', 'simple', 'variable, downloadable', 'simple, virtual'], true)) {
            $item['_woo'] = $type;
            $parent = trim((string) ($item['Ebeveyn'] ?? $item['Parent'] ?? ''));
            $id = trim((string) ($item['Kimlik'] ?? $item['ID'] ?? ''));
            $sku = trim((string) ($item['Stok kodu (SKU)'] ?? $item['SKU'] ?? $item['Stok kodu'] ?? ''));
            $item['_group'] = $type === 'variation' ? $parent : (str_starts_with($type, 'variable') ? ($sku !== '' ? $sku : 'id:' . $id) : '');
            $item['_container'] = str_starts_with($type, 'variable');
            // ürünün birden çok kategorisi virgülle gelir: en ayrıntılı olanı al
            foreach (['Kategoriler', 'Categories'] as $k) {
                if (!empty($item[$k])) {
                    $all = array_map('trim', explode(',', (string) $item[$k]));
                    usort($all, fn($a, $b) => substr_count($b, '>') <=> substr_count($a, '>'));
                    $item[$k] = $all[0];
                }
            }
            unset($item['Tür'], $item['Type']);
        } elseif (isset($item['Handle']) && array_key_exists('Variant SKU', $item)) {
            $item['_shopify'] = true;
            $item['_group'] = trim((string) $item['Handle']);
            foreach ([1, 2, 3] as $i) {
                if (trim((string) ($item["Option$i Value"] ?? '')) !== '' && trim((string) ($item["Option$i Name"] ?? '')) === '') {
                    $item["Option$i Name"] = "#$i";
                }
            }
            // yalnızca ek görsel taşıyan satır
            $item['_image_only'] = trim((string) ($item['Variant Price'] ?? '')) === '' && trim((string) ($item['Title'] ?? '')) === '';
        }
        return $item;
    }

    /**
     * Seçenek adı/değeri çiftleri: "Option1 Name"/"Option1 Value", "Nitelik 1 ismi"/"Nitelik 1 değer(ler)i",
     * Ozellik@Tanim/Ozellik, option/variantName + option/variantValue, option@name + option…
     * @param array<string, mixed> $item @param bool $optionsOnly yalnızca seçenek alanları (ürünün teknik özellikleri seçenek sayılmaz)
     * @return array<string, string>
     */
    public static function pairs(array $item, bool $optionsOnly = false): array
    {
        $out = [];
        $add = function (mixed $names, mixed $vals) use (&$out) {
            $vals = Detector::values($vals);
            foreach (Detector::values($names) as $i => $n) {
                $v = trim($vals[$i] ?? '');
                $n = trim($n);
                if ($n !== '' && $v !== '' && mb_strlen($n) <= 60 && mb_strlen($v) <= 120 && !in_array(tr_lower($v), ['default title', 'n/a', '-'], true)) {
                    $out[$n] ??= $v;
                }
            }
        };
        foreach ($item as $k => $names) {
            $k = (string) $k;
            if ($k === '' || $k[0] === '_' || ($optionsOnly && !preg_match('/(option|secenek|seçenek|varyant|variant|nitelik \d)/iu', $k))) {
                continue;
            }
            if (preg_match('/^((?:option|nitelik|attribute|özellik|seçenek)\s*\d+)\s*(name|ismi|adı?|names?)$/iu', $k, $m)) {
                foreach ([' Value', ' değer(ler)i', ' value(s)', ' Değeri', ' değeri', ' Değer'] as $suffix) {
                    if (isset($item[$m[1] . $suffix])) {
                        $add($names, $item[$m[1] . $suffix]);
                    }
                }
            } elseif (preg_match('~^(.+)@(name|ad|adi|tanim|isim|title|key)$~i', $k, $m) && preg_match('/(option|opt|secenek|varyant|variant|ozellik|attribute|nitelik|property|spec)/i', Detector::norm($m[1]) . $m[1])) {
                $add($names, $item[$m[1]] ?? $item[$m[1] . '@Deger'] ?? $item[$m[1] . '@value'] ?? $item[$m[1] . '@deger'] ?? []);
            } elseif (preg_match('~^(.*/)?(\w*?)(name|adi|ad|isim|ismi|tanim|key)$~i', $k, $m) && preg_match('/(option|secenek|varyant|variant|ozellik|attribute|nitelik|property|spec)/i', $k)) {
                foreach (['value', 'Value', 'deger', 'Deger', 'degeri', 'Degeri', 'val'] as $suffix) {
                    if (isset($item[$m[1] . $m[2] . $suffix])) {
                        $add($names, $item[$m[1] . $m[2] . $suffix]);
                        break;
                    }
                }
            }
        }
        return $out;
    }
}
