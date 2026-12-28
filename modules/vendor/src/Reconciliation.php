<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;
use Sp\Core\Support\Activity;

/**
 * Günlük mutabakat: müşteriden tahsil edilen para ile ödeme kuruluşunun hesaba yatırdığı para (artı kesintisi) karşılaştırılır;
 * aynı gün satıcılara doğan hakediş ve yapılan ödemeler yan yana gösterilir. Yatan tutarlar yönetimden elle (ya da ileride ödeme
 * kuruluşunun raporundan) girilir.
 */
final class Reconciliation
{
    public function __construct(private App $app)
    {
    }

    /** @return string|null hata */
    public function addSettlement(string $day, string $provider, float $amount, float $fee, string $note, int $by): ?string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $day);
        if (!$d || $d->format('Y-m-d') !== $day) {
            return 'Tarihi seçin.';
        }
        if ($d > new \DateTimeImmutable('tomorrow')) {
            return 'İleri tarihli kayıt girilemez.';
        }
        if (abs($amount) < 0.005 && abs($fee) < 0.005) {
            return 'Yatan tutarı ya da kesintiyi girin.';
        }
        $db = $this->app->db();
        $id = $db->insert('vendor_settlements', ['day' => $day, 'provider' => mb_substr(trim($provider) ?: 'Ödeme kuruluşu', 0, 60), 'amount' => round($amount, 2),
            'fee' => round(max(0.0, $fee), 2), 'note' => mb_substr(trim($note), 0, 255), 'created_by' => $by, 'created_at' => $db->now()]);
        Activity::log('vendor.settlement_added', 'vendor_settlement', $id, ['day' => $day, 'amount' => round($amount, 2)]);
        return null;
    }

    public function deleteSettlement(int $id): void
    {
        $this->app->db()->delete('vendor_settlements', ['id' => $id]);
        Activity::log('vendor.settlement_deleted', 'vendor_settlement', $id);
    }

    /**
     * Son $days günün satırları, yeniden eskiye.
     * @return list<array{day: string, collected: float, settled: float, fee: float, diff: float, accrued: float, paid_out: float}>
     */
    public function daily(int $days = 30, ?string $until = null): array
    {
        $db = $this->app->db();
        $end = new \DateTimeImmutable($until ?? 'today');
        $start = $end->modify('-' . max(0, $days - 1) . ' days');
        $from = $start->format('Y-m-d') . ' 00:00:00';
        $to = $end->format('Y-m-d') . ' 23:59:59';
        $rows = [];
        for ($d = $end; $d >= $start; $d = $d->modify('-1 day')) {
            $rows[$d->format('Y-m-d')] = ['day' => $d->format('Y-m-d'), 'collected' => 0.0, 'settled' => 0.0, 'fee' => 0.0, 'diff' => 0.0, 'accrued' => 0.0, 'paid_out' => 0.0];
        }
        $add = function (string $col, iterable $list) use (&$rows) {
            foreach ($list as $x) {
                $k = substr((string) $x['d'], 0, 10);
                if (isset($rows[$k])) {
                    $rows[$k][$col] += (float) $x['s'];
                }
            }
        };
        $add('collected', $db->all("SELECT paid_at AS d, grand_total AS s FROM orders WHERE paid_at BETWEEN ? AND ? AND payment_status IN ('paid','partially_refunded','refunded')", [$from, $to]));
        $add('settled', $db->all('SELECT day AS d, amount AS s FROM vendor_settlements WHERE day BETWEEN ? AND ?', [$start->format('Y-m-d'), $end->format('Y-m-d')]));
        $add('fee', $db->all('SELECT day AS d, fee AS s FROM vendor_settlements WHERE day BETWEEN ? AND ?', [$start->format('Y-m-d'), $end->format('Y-m-d')]));
        $add('accrued', $db->all("SELECT created_at AS d, amount AS s FROM vendor_ledger WHERE created_at BETWEEN ? AND ? AND type != 'payout'", [$from, $to]));
        $add('paid_out', $db->all("SELECT created_at AS d, -amount AS s FROM vendor_ledger WHERE created_at BETWEEN ? AND ? AND type = 'payout'", [$from, $to]));
        foreach ($rows as &$r) {
            foreach (['collected', 'settled', 'fee', 'accrued', 'paid_out'] as $c) {
                $r[$c] = round($r[$c], 2);
            }
            $r['diff'] = round($r['collected'] - $r['settled'] - $r['fee'], 2);
        }
        unset($r);
        return array_values($rows);
    }

    /** @return list<array<string, mixed>> */
    public function recentSettlements(int $limit = 30): array
    {
        return $this->app->db()->all('SELECT * FROM vendor_settlements ORDER BY day DESC, id DESC LIMIT ' . max(1, $limit));
    }
}
