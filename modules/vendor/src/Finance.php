<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;

/** Satıcı finansı: hesap ekstresi, ödeme takvimi, satıcının pakete eklediği müşteri faturası. */
final class Finance
{
    public const DAY_NAMES = [1 => 'Pazartesi', 2 => 'Salı', 3 => 'Çarşamba', 4 => 'Perşembe', 5 => 'Cuma', 6 => 'Cumartesi', 7 => 'Pazar'];

    public function __construct(private App $app)
    {
    }

    /**
     * Tarih aralığının ekstresi: açılış bakiyesi, her hareket ve yürüyen bakiye, kapanış.
     * @return array{from: string, to: string, opening: float, closing: float, rows: list<array<string, mixed>>, totals: array<string, float>}
     */
    public function statement(int $vendorId, string $from, string $to): array
    {
        $from = self::date($from) ?? date('Y-m-01');
        $to = self::date($to) ?? date('Y-m-d');
        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }
        $db = $this->app->db();
        $opening = round((float) $db->value('SELECT COALESCE(SUM(amount), 0) FROM vendor_ledger WHERE vendor_id = ? AND created_at < ?', [$vendorId, $from . ' 00:00:00']), 2);
        $rows = $db->all("SELECT l.*, vo.number FROM vendor_ledger l LEFT JOIN vendor_orders vo ON vo.id = l.vendor_order_id
            WHERE l.vendor_id = ? AND l.created_at >= ? AND l.created_at <= ? ORDER BY l.created_at, l.id", [$vendorId, $from . ' 00:00:00', $to . ' 23:59:59']);
        $bal = $opening;
        $totals = [];
        foreach ($rows as &$r) {
            $bal = round($bal + (float) $r['amount'], 2);
            $r['balance'] = $bal;
            $totals[$r['type']] = round(($totals[$r['type']] ?? 0) + (float) $r['amount'], 2);
        }
        unset($r);
        return ['from' => $from, 'to' => $to, 'opening' => $opening, 'closing' => $bal, 'rows' => $rows, 'totals' => $totals];
    }

    /** Excel'e aktarılacak satırlar. */
    public function statementSheet(array $st): array
    {
        $rows = [['', 'Açılış bakiyesi', '', '', '', $st['opening']]];
        foreach ($st['rows'] as $r) {
            $rows[] = [date('d.m.Y H:i', strtotime((string) $r['created_at'])), Ledger::TYPES[$r['type']] ?? $r['type'], (string) ($r['number'] ?? ''), (string) $r['note'],
                (float) $r['amount'], (float) $r['balance']];
        }
        $rows[] = ['', 'Kapanış bakiyesi', '', '', '', $st['closing']];
        return Sheet::build(['Tarih', 'İşlem', 'Paket', 'Açıklama', 'Tutar (TL)', 'Bakiye (TL)'], $rows, 'Ekstre');
    }

    public static function date(string $s): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) && checkdate((int) substr($s, 5, 2), (int) substr($s, 8, 2), (int) substr($s, 0, 4)) ? $s : null;
    }

    /** @return list<int> ödeme günleri (1 = Pazartesi … 7 = Pazar); ayar: vendor.payout_weekdays, varsayılan Pazartesi ve Perşembe */
    public static function payoutWeekdays(): array
    {
        $days = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) (setting('vendor.payout_weekdays', '1,4') ?: '1,4'))), fn($d) => $d >= 1 && $d <= 7)));
        sort($days);
        return $days ?: [1, 4];
    }

    /** Verilen zamandan sonraki (o gün dahil) ilk ödeme günü. */
    public static function nextPayoutDate(int $ts): string
    {
        $days = self::payoutWeekdays();
        for ($i = 0; $i < 8; $i++) {
            $d = strtotime('+' . $i . ' day', strtotime(date('Y-m-d', $ts)));
            if (in_array((int) date('N', $d), $days, true)) {
                return date('Y-m-d', $d);
            }
        }
        return date('Y-m-d', $ts);
    }

    /**
     * Ödeme takvimi: ödenebilir bakiye bir sonraki ödeme gününde, bekleme süresindeki tutarlar ödenebilir oldukları günden sonraki ilk ödeme gününde.
     * @return list<array{date: string, amount: float}>
     */
    public function calendar(int $vendorId, ?int $now = null): array
    {
        $now ??= time();
        $db = $this->app->db();
        $nowS = date('Y-m-d H:i:s', $now);
        $out = [];
        $available = (float) $db->value('SELECT COALESCE(SUM(amount), 0) FROM vendor_ledger WHERE vendor_id = ? AND available_at <= ?', [$vendorId, $nowS]);
        if ($available > 0.004) {
            $out[self::nextPayoutDate($now)] = $available;
        }
        foreach ($db->all('SELECT available_at, amount FROM vendor_ledger WHERE vendor_id = ? AND available_at > ? ORDER BY available_at', [$vendorId, $nowS]) as $r) {
            $d = self::nextPayoutDate(strtotime((string) $r['available_at']));
            $out[$d] = ($out[$d] ?? 0) + (float) $r['amount'];
        }
        ksort($out);
        $list = [];
        foreach ($out as $d => $a) {
            if (round($a, 2) > 0) {
                $list[] = ['date' => $d, 'amount' => round($a, 2)];
            }
        }
        return array_slice($list, 0, 12);
    }

    /** Satıcının paketine müşteri faturası ekler: PDF dosyası ya da e-arşiv bağlantısı. */
    public function attachInvoice(int $vendorId, int $voId, ?array $file, string $url, string $number): ?string
    {
        $db = $this->app->db();
        $vo = $db->first('SELECT * FROM vendor_orders WHERE id = ? AND vendor_id = ?', [$voId, $vendorId]);
        if (!$vo || in_array($vo['status'], ['pending', 'cancelled'], true)) {
            return 'Paket bulunamadı.';
        }
        $number = mb_substr(trim($number), 0, 40);
        $url = trim($url);
        $hasFile = $file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if (!$hasFile && $url === '') {
            return 'Fatura PDF\'ini yükleyin ya da e-arşiv fatura bağlantısını yazın.';
        }
        $upd = ['invoice_number' => $number, 'invoice_at' => $db->now()];
        if ($hasFile) {
            $head = is_file((string) ($file['tmp_name'] ?? '')) ? (string) file_get_contents((string) $file['tmp_name'], false, null, 0, 5) : '';
            if ($head !== '%PDF-' || (int) ($file['size'] ?? 0) > 5 * 1024 * 1024) {
                return 'Fatura 5 MB\'a kadar PDF olmalı.';
            }
            $stored = $this->app->container->get('vendors')->storePrivate($file, 'vendor-invoices');
            if (!$stored || $stored['mime'] !== 'application/pdf') {
                return 'Fatura kaydedilemedi.';
            }
            $upd['invoice_path'] = $stored['path'];
            $upd['invoice_url'] = '';
        } else {
            if (!preg_match('~^https://[^\s/$.?#].[^\s]*$~i', $url) || mb_strlen($url) > 500) {
                return 'Fatura bağlantısı https:// ile başlamalı.';
            }
            $upd['invoice_url'] = $url;
            $upd['invoice_path'] = '';
        }
        $db->update('vendor_orders', $upd, ['id' => $voId]);
        return null;
    }

    public function invoiceFile(array $vo): ?string
    {
        return $vo['invoice_path'] !== '' ? $this->app->container->get('vendors')->privatePath('vendor-invoices', (string) $vo['invoice_path']) : null;
    }

    /** @return list<array<string, mixed>> faturası eklenmemiş kargoya verilmiş ya da teslim edilmiş paketler */
    public function missingInvoices(?int $vendorId = null, int $limit = 200): array
    {
        $vars = [];
        $where = "vo.status IN ('shipped','delivered') AND vo.invoice_path = '' AND vo.invoice_url = '' AND v.is_platform = 0";
        if ($vendorId) {
            $where .= ' AND vo.vendor_id = ?';
            $vars[] = $vendorId;
        }
        return $this->app->db()->all("SELECT vo.id, vo.number, vo.status, vo.shipped_at, vo.items_total, v.name AS vendor_name FROM vendor_orders vo
            JOIN vendors v ON v.id = vo.vendor_id WHERE $where ORDER BY vo.shipped_at LIMIT " . max(1, $limit), $vars);
    }
}
