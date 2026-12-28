<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

/**
 * Kargoya veriliş süresi ve tahmini teslim tarihi. Süreler iş günüdür (cumartesi ve pazar sayılmaz; resmî tatiller henüz sayılmıyor).
 * Kargoya veriliş: ürünün süresi, yoksa satıcının varsayılanı (varsayılan 2 iş günü). Saat 15.00'ten sonra verilen sipariş ertesi iş günü sayılır.
 * Teslim: kargoya verilişten sonra kargo süresi (ayar: vendor.transit_min / vendor.transit_max, varsayılan 1-3 iş günü).
 */
final class Delivery
{
    public const MONTHS = [1 => 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];

    public static function addBusinessDays(int $ts, int $days): int
    {
        $d = (new \DateTimeImmutable('@' . $ts))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
        while ((int) $d->format('N') >= 6) {   // hafta sonu başlangıcı: pazartesiye
            $d = $d->modify('+1 day');
        }
        while ($days > 0) {
            $d = $d->modify('+1 day');
            if ((int) $d->format('N') < 6) {
                $days--;
            }
        }
        return $d->getTimestamp();
    }

    /** @param array<string, mixed> $product @param array<string, mixed>|null $vendor */
    public static function shipDays(array $product, ?array $vendor): int
    {
        $d = (int) ($product['ship_days'] ?? 0);
        if ($d <= 0) {
            $d = (int) ($vendor['ship_days'] ?? 2);
        }
        return max(1, min(30, $d ?: 2));
    }

    /** Siparişin başlangıç anı: 15.00'ten sonraysa ertesi gün sayılır. */
    /** Bu saatten sonra verilen sipariş ertesi günden sayılır (Ayarlar › Pazaryeri, varsayılan 15). */
    public static function cutoffHour(): int
    {
        return max(0, min(23, (int) (setting('vendor.cutoff_hour', '15') ?: 15)));
    }

    private static function start(int $now): int
    {
        return (int) date('G', $now) >= self::cutoffHour() ? $now + 86400 : $now;
    }

    /** Bugünkü son sipariş saati (iş günü ve saat geçmediyse), yoksa null. */
    public static function orderDeadline(?int $now = null): ?int
    {
        $now ??= time();
        if ((int) date('N', $now) >= 6) {
            return null;
        }
        $deadline = (int) strtotime(date('Y-m-d', $now) . ' ' . self::cutoffHour() . ':00:00');
        return $deadline > $now ? $deadline : null;
    }

    /** @return array{ship: int, from: int, to: int} zaman damgaları */
    public static function estimate(int $shipDays, ?int $now = null): array
    {
        $start = self::start($now ?? time());
        $ship = self::addBusinessDays($start, max(1, $shipDays));
        $min = max(0, (int) (setting('vendor.transit_min', '1') ?: 1));
        $max = max($min, (int) (setting('vendor.transit_max', '3') ?: 3));
        return ['ship' => $ship, 'from' => self::addBusinessDays($ship, $min), 'to' => self::addBusinessDays($ship, $max)];
    }

    /** Paketin son kargoya veriliş tarihi (ödeme anından). */
    public static function shipBy(int $shipDays, int $paidAt): int
    {
        return self::addBusinessDays(self::start($paidAt), $shipDays);
    }

    public static function day(int $ts): string
    {
        return (int) date('j', $ts) . ' ' . self::MONTHS[(int) date('n', $ts)];
    }

    /** "2 Ocak – 5 Ocak" ya da aynı aysa "2-5 Ocak" */
    public static function range(int $from, int $to): string
    {
        if (date('Y-m-d', $from) === date('Y-m-d', $to)) {
            return self::day($from);
        }
        return date('n', $from) === date('n', $to) ? (int) date('j', $from) . '-' . self::day($to) : self::day($from) . ' – ' . self::day($to);
    }
}
