<?php
declare(strict_types=1);

namespace Sp\Modules\System;

/**
 * Panel araması için ortak eşleştirme: Türkçe karakter ve büyük/küçük harf duyarsız ("rafi" = "Rafi", "siparis" = "Sipariş", "i" = "ı").
 * Yönetim ve satıcı paneli aynı kuralla arar.
 */
final class PanelSearch
{
    public static function fold(string $s): string
    {
        $s = tr_lower($s);
        return strtr($s, ['ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u', 'â' => 'a', 'î' => 'i', 'û' => 'u', "\u{307}" => '']);
    }

    /** Arama sözcüklerinin hepsi metinde geçiyor mu? @param list<string> $words katlanmış sözcükler */
    public static function matches(string $text, array $words): bool
    {
        $t = self::fold($text);
        foreach ($words as $w) {
            if ($w !== '' && !str_contains($t, $w)) {
                return false;
            }
        }
        return (bool) $words;
    }

    /** @return list<string> */
    public static function words(string $q): array
    {
        return array_values(array_filter(preg_split('/\s+/u', self::fold(trim($q))) ?: [], fn($w) => $w !== ''));
    }

    /** SQL LIKE kalıbı: i ile ı tek karakterlik joker olur ("mioji" kaydedilmiş "MIOJI"yi de bulur, veritabanının harf kuralı ne olursa olsun). */
    public static function like(string $word): string
    {
        $w = str_replace(['%', '_'], ['\\%', '\\_'], tr_lower($word));
        return '%' . str_replace(['i', 'ı'], '_', $w) . '%';
    }

    /** Veritabanı araması için sözcükler (Türkçe harfler korunur). @return list<string> */
    public static function rawWords(string $q): array
    {
        return array_values(array_filter(preg_split('/\s+/u', tr_lower(trim($q))) ?: [], fn($w) => $w !== ''));
    }
}
