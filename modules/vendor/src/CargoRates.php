<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

/**
 * Rafımda'nın kargo anlaşmasına göre desi tablosu: paketin desisine göre satıcının bakiyesinden düşülecek kargo bedeli.
 * Tablo ayarı (vendor.desi_table) JSON: [{"max": 1, "price": 49.9}, {"max": 3, "price": 59.9}, ...] (max: o desiye kadar).
 * Son satırı aşan her desi için vendor.desi_extra eklenir. Tablo boşsa paket başına sabit bedel (vendor.cargo_cost) kullanılır.
 */
final class CargoRates
{
    /** @return list<array{max: float, price: float}> */
    public static function table(): array
    {
        $rows = json_decode(setting('vendor.desi_table'), true);
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $r) {
            $max = (float) ($r['max'] ?? 0);
            $price = (float) ($r['price'] ?? 0);
            if ($max > 0 && $price >= 0) {
                $out[] = ['max' => round($max, 2), 'price' => round($price, 2)];
            }
        }
        usort($out, fn($a, $b) => $a['max'] <=> $b['max']);
        return $out;
    }

    /** @param list<array{max: float|string, price: float|string}> $rows */
    public static function save(array $rows, float $extra): void
    {
        $clean = [];
        foreach ($rows as $r) {
            $max = parse_number((string) ($r['max'] ?? ''));
            $price = parse_number((string) ($r['price'] ?? ''));
            if ($max !== null && $max > 0 && $price !== null && $price >= 0) {
                $clean[] = ['max' => round($max, 2), 'price' => round($price, 2)];
            }
        }
        usort($clean, fn($a, $b) => $a['max'] <=> $b['max']);
        app()->settings()->set('vendor.desi_table', (string) json_encode($clean));
        app()->settings()->set('vendor.desi_extra', (string) max(0.0, round($extra, 2)));
    }

    /** Paketin kargo bedeli (desi en az 1 sayılır). */
    public static function cost(float $desi): float
    {
        $table = self::table();
        if (!$table) {
            return max(0.0, setting_float('vendor.cargo_cost'));
        }
        $desi = max(1.0, $desi);
        foreach ($table as $r) {
            if ($desi <= $r['max'] + 0.0001) {
                return $r['price'];
            }
        }
        $last = end($table);
        return round($last['price'] + ceil($desi - $last['max']) * max(0.0, setting_float('vendor.desi_extra')), 2);
    }
}
