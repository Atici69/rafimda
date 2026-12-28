<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;

/**
 * Rafımda'nın satıcıya aylık komisyon ve kargo faturası. Her ayın ilk günü bir önceki ayın hakediş defterinden
 * satıcı başına bir taslak oluşur: komisyon (iadede geri verilen komisyon düşülür) ve Rafımda anlaşmalı kargo bedeli.
 * Defterdeki tutarlar KDV dahil kabul edilir; faturada KDV ayrıştırılır (%20). E-fatura entegratörü açıksa fatura
 * entegratörden kesilir, değilse taslak "Komisyon faturaları" ekranında muhasebeye bekler ve elle kesildi işaretlenir.
 */
final class CommissionInvoices
{
    public const VAT = 20;
    public const STATUSES = ['draft' => 'Kesilecek', 'issued' => 'Kesildi', 'failed' => 'Kesilemedi'];

    public function __construct(private App $app)
    {
    }

    /** @return array{commission: float, cargo: float} dönem toplamları (pozitif: satıcının Rafımda'ya borcu) */
    public function totals(int $vendorId, string $period): array
    {
        [$from, $to] = self::range($period);
        $r = $this->app->db()->first("SELECT
                COALESCE(SUM(CASE WHEN type IN ('commission','commission_reversal') THEN amount ELSE 0 END), 0) AS c,
                COALESCE(SUM(CASE WHEN type = 'cargo' THEN amount ELSE 0 END), 0) AS k
            FROM vendor_ledger WHERE vendor_id = ? AND created_at >= ? AND created_at <= ?", [$vendorId, $from, $to]);
        return ['commission' => round(-(float) $r['c'], 2), 'cargo' => round(-(float) $r['k'], 2)];
    }

    /** @return array{0: string, 1: string} */
    public static function range(string $period): array
    {
        $start = strtotime($period . '-01 00:00:00');
        return [date('Y-m-d H:i:s', $start), date('Y-m-t 23:59:59', $start)];
    }

    public static function validPeriod(string $p): bool
    {
        return (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $p);
    }

    /** Dönemin taslaklarını oluşturur (var olan dokunulmaz). Döndürür: yeni taslak sayısı. */
    public function generate(string $period): int
    {
        if (!self::validPeriod($period) || $period >= date('Y-m')) {
            return 0;   // yalnızca kapanmış aylar
        }
        [$from, $to] = self::range($period);
        $db = $this->app->db();
        $n = 0;
        foreach ($db->all("SELECT DISTINCT l.vendor_id FROM vendor_ledger l JOIN vendors v ON v.id = l.vendor_id WHERE v.is_platform = 0
            AND l.type IN ('commission','commission_reversal','cargo') AND l.created_at >= ? AND l.created_at <= ?", [$from, $to]) as $row) {
            $vid = (int) $row['vendor_id'];
            if ($db->value('SELECT id FROM vendor_invoices WHERE vendor_id = ? AND period = ?', [$vid, $period])) {
                continue;
            }
            $t = $this->totals($vid, $period);
            $gross = round($t['commission'] + $t['cargo'], 2);
            if ($gross <= 0) {
                continue;
            }
            $net = round($gross / (1 + self::VAT / 100), 2);
            $now = $db->now();
            try {
                $id = $db->insert('vendor_invoices', ['vendor_id' => $vid, 'period' => $period, 'number' => 'RFK-' . bin2hex(random_bytes(6)),
                    'commission_total' => $t['commission'], 'cargo_total' => $t['cargo'], 'net_total' => $net, 'vat_total' => round($gross - $net, 2), 'grand_total' => $gross,
                    'status' => 'draft', 'provider' => '', 'invoice_number' => '', 'uuid' => '', 'pdf_path' => '', 'pdf_url' => '', 'error' => '', 'created_at' => $now, 'updated_at' => $now]);
            } catch (\Throwable) {
                continue;   // aynı anda iki çalıştırma: benzersiz dizin ikinciyi engeller
            }
            $db->update('vendor_invoices', ['number' => sprintf('RFK-%s-%05d', str_replace('-', '', $period), $id)], ['id' => $id]);
            $n++;
            if (setting('invoice.active') === '1' && setting('vendor.commission_invoice_auto', '1') === '1') {
                $this->issue($id);
            }
        }
        return $n;
    }

    public function find(int $id): ?array
    {
        return $this->app->db()->first('SELECT i.*, v.name AS vendor_name, v.legal_name, v.tax_office, v.tax_number, v.email, v.phone, v.address, v.district, v.city
            FROM vendor_invoices i JOIN vendors v ON v.id = i.vendor_id WHERE i.id = ?', [$id]);
    }

    /** Entegratöre gönderilecek, siparişten bağımsız fatura verisi (sipariş faturasıyla aynı biçim). */
    public function data(array $inv): array
    {
        $lines = [];
        $label = self::periodLabel((string) $inv['period']);
        foreach ([['Pazaryeri hizmet bedeli (komisyon) ' . $label, 'KOMISYON', (float) $inv['commission_total']], ['Kargo hizmet bedeli ' . $label, 'KARGO', (float) $inv['cargo_total']]] as [$name, $code, $total]) {
            if ($total > 0) {
                $net = round($total / (1 + self::VAT / 100), 2);
                $lines[] = ['name' => $name, 'code' => $code, 'qty' => 1, 'unit_net' => $net, 'net' => $net, 'vat_rate' => self::VAT, 'vat' => round($total - $net, 2), 'total' => round($total, 2)];
            }
        }
        $net = round(array_sum(array_column($lines, 'net')), 2);
        $vat = round(array_sum(array_column($lines, 'vat')), 2);
        return [
            'order_number' => (string) $inv['number'], 'order_id' => 0, 'date' => date('Y-m-d'), 'currency' => 'TRY', 'kind' => 'e-fatura-adayi',
            'buyer' => ['type' => 'corporate', 'name' => (string) $inv['legal_name'], 'tax_number' => (string) $inv['tax_number'], 'tax_office' => (string) $inv['tax_office'],
                'email' => (string) $inv['email'], 'phone' => (string) $inv['phone'], 'address' => (string) $inv['address'], 'district' => (string) $inv['district'],
                'city' => (string) $inv['city'], 'postcode' => '', 'country' => 'Türkiye'],
            'lines' => $lines, 'vat' => [['rate' => self::VAT, 'base' => $net, 'vat' => $vat]],
            'net_total' => $net, 'vat_total' => $vat, 'grand_total' => round($net + $vat, 2),
            'payment' => ['method' => 'mahsup', 'date' => '', 'ref' => (string) $inv['number']],
            'note' => $label . ' dönemi pazaryeri hizmet bedeli; tutar satıcı hakedişinden mahsup edilmiştir.',
        ];
    }

    /** E-fatura entegratöründen keser. */
    public function issue(int $id): ?string
    {
        $inv = $this->find($id);
        if (!$inv || $inv['status'] === 'issued') {
            return 'Fatura bulunamadı ya da zaten kesildi.';
        }
        if (!$this->app->container->has('invoices') || setting('invoice.active') !== '1' || !($p = $this->app->container->get('invoices')->current())) {
            return 'E-fatura entegratörü açık değil. Faturayı muhasebe programınızdan kesip "Kesildi" olarak işaretleyin.';
        }
        $invoices = $this->app->container->get('invoices');
        $db = $this->app->db();
        try {
            $r = $p->issue($this->app, $this->data($inv), $invoices->config($p->code()));
        } catch (\Throwable $e) {
            $r = ['ok' => false, 'message' => $e->getMessage()];
        }
        if (empty($r['ok'])) {
            $msg = mb_substr((string) ($r['message'] ?? 'Entegratör faturayı kesmedi.'), 0, 1000);
            $db->update('vendor_invoices', ['status' => 'failed', 'provider' => $p->code(), 'error' => $msg, 'updated_at' => $db->now()], ['id' => $id]);
            return $msg;
        }
        $path = '';
        if (!empty($r['pdf']) && str_starts_with((string) $r['pdf'], '%PDF')) {
            $path = 'komisyon-' . $inv['number'] . '-' . bin2hex(random_bytes(4)) . '.pdf';
            file_put_contents($invoices->dir() . '/' . $path, (string) $r['pdf']);
        }
        $db->update('vendor_invoices', ['status' => 'issued', 'provider' => $p->code(), 'invoice_number' => mb_substr((string) ($r['number'] ?? ''), 0, 40),
            'uuid' => mb_substr((string) ($r['uuid'] ?? ''), 0, 64), 'pdf_path' => $path,
            'pdf_url' => str_starts_with((string) ($r['pdf_url'] ?? ''), 'https://') ? mb_substr((string) $r['pdf_url'], 0, 500) : '', 'error' => '',
            'issued_at' => $db->now(), 'updated_at' => $db->now()], ['id' => $id]);
        $this->notify($id);
        return null;
    }

    /** Muhasebe programından kesilen faturayı işaretler; PDF isteğe bağlı. */
    public function markIssued(int $id, string $number, ?array $file): ?string
    {
        $inv = $this->find($id);
        if (!$inv) {
            return 'Fatura bulunamadı.';
        }
        $number = mb_substr(trim($number), 0, 40);
        if ($number === '') {
            return 'Fatura numarasını yazın.';
        }
        $db = $this->app->db();
        $upd = ['status' => 'issued', 'provider' => 'manual', 'invoice_number' => $number, 'error' => '', 'issued_at' => $db->now(), 'updated_at' => $db->now()];
        if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $tmp = (string) $file['tmp_name'];
            if ((string) file_get_contents($tmp, false, null, 0, 5) !== '%PDF-' || (int) $file['size'] > 5 * 1024 * 1024) {
                return 'Yalnızca 5 MB\'a kadar PDF yüklenebilir.';
            }
            $dir = $this->dir();
            $name = 'komisyon-' . $inv['number'] . '-' . bin2hex(random_bytes(4)) . '.pdf';
            if (!(is_uploaded_file($tmp) ? move_uploaded_file($tmp, $dir . '/' . $name) : copy($tmp, $dir . '/' . $name))) {
                return 'Dosya kaydedilemedi.';
            }
            $upd['pdf_path'] = $name;
        }
        $db->update('vendor_invoices', $upd, ['id' => $id]);
        $this->notify($id);
        return null;
    }

    public function dir(): string
    {
        if ($this->app->container->has('invoices')) {
            return $this->app->container->get('invoices')->dir();
        }
        $d = $this->app->path('storage/invoices');
        if (!is_dir($d)) {
            mkdir($d, 0775, true);
            file_put_contents("$d/.htaccess", "Require all denied\n");
        }
        return $d;
    }

    public function pdfFile(array $inv): ?string
    {
        if ($inv['pdf_path'] === '') {
            return null;
        }
        $f = $this->dir() . '/' . basename((string) $inv['pdf_path']);
        return is_file($f) ? $f : null;
    }

    private function notify(int $id): void
    {
        $inv = $this->find($id);
        if ($inv) {
            $this->app->container->get('vendor.mail')->send((string) $inv['email'], 'Komisyon faturanız: ' . self::periodLabel((string) $inv['period']), 'commission-invoice', ['inv' => $inv]);
        }
    }

    public static function periodLabel(string $period): string
    {
        $months = [1 => 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
        return self::validPeriod($period) ? $months[(int) substr($period, 5, 2)] . ' ' . substr($period, 0, 4) : $period;
    }

    /** Zamanlayıcı: ayın ilk günlerinde önceki ayın taslakları. */
    public function monthly(): int
    {
        return $this->generate(date('Y-m', strtotime(date('Y-m-01') . ' -1 day')));
    }
}
