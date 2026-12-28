<?php
declare(strict_types=1);

namespace Sp\Modules\Shop;

/**
 * Banka banka taksit tablosu. Yönetici oranları Ayarlar › Mağaza › Taksit tablosu alanına her satıra bir kart programı olarak yazar:
 *   Bonus: 2=0, 3=1.9, 6=4.5, 9=7.2
 *   World: 3=0, 6=4.4
 * "taksit sayısı = toplam vade farkı yüzdesi". Peşin (tek çekim) her zaman ilk sütundur.
 * Oranlar ödeme kuruluşunun ya da bankanın gerçek oranlarıyla aynı olmalıdır; ödeme sırasında geçerli olan, ödeme sayfasındaki tutardır.
 */
final class Installments
{
    public const COUNTS = [2, 3, 4, 6, 9, 12];

    /** @return list<array{name: string, rates: array<int, float>}> */
    public static function parse(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            if (!str_contains($line, ':')) {
                continue;
            }
            [$name, $rest] = array_map('trim', explode(':', $line, 2));
            $rates = [];
            // "3=1,9" gibi virgüllü ondalıkları da okur: her çift "sayı=oran", sonraki çiftten virgül ya da noktalı virgülle ayrılır
            preg_match_all('/(\d{1,2})\s*=\s*(\d+(?:[.,]\d+)?)(?=\s*(?:[,;]\s*\d{1,2}\s*=|$))/', trim($rest), $all, PREG_SET_ORDER);
            foreach ($all as $m) {
                if (in_array((int) $m[1], self::COUNTS, true)) {
                    $rates[(int) $m[1]] = min(100.0, (float) str_replace(',', '.', $m[2]));
                }
            }
            if ($name !== '' && $rates) {
                ksort($rates);
                $out[] = ['name' => mb_substr(strip_tags($name), 0, 40), 'rates' => $rates];
            }
        }
        return $out;
    }

    /** @return array{counts: list<int>, rows: list<array{name: string, cells: array<int, array{monthly: float, total: float}|null>}>} */
    public static function table(array $programs, float $price): array
    {
        $counts = [];
        foreach ($programs as $p) {
            $counts = array_merge($counts, array_keys($p['rates']));
        }
        $counts = array_values(array_unique($counts));
        sort($counts);
        $rows = [];
        foreach ($programs as $p) {
            $cells = [];
            foreach ($counts as $n) {
                if (!isset($p['rates'][$n])) {
                    $cells[$n] = null;
                    continue;
                }
                $total = round($price * (1 + $p['rates'][$n] / 100), 2);
                $cells[$n] = ['monthly' => round($total / $n, 2), 'total' => $total];
            }
            $rows[] = ['name' => $p['name'], 'cells' => $cells];
        }
        return ['counts' => $counts, 'rows' => $rows, 'price' => $price];
    }
}
