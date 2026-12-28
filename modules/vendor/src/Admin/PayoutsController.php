<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Admin;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\System\AdminController;
use Sp\Modules\Vendor\Ledger;

/** Yönetim: ödenebilir hakedişler, ödeme kaydı, satıcı defteri, tahsilat ve hakediş mutabakatı. */
final class PayoutsController extends AdminController
{
    private function ledger(): Ledger
    {
        return $this->app->container->get('vendor.ledger');
    }

    public function index(Request $r): Response
    {
        return $this->page('vendor::admin/payouts', 'Hakediş ve ödemeler', [
            'payable' => $this->ledger()->payable(), 'summary' => $this->summary(),
            'recent' => $this->app->db()->all('SELECT po.*, v.name AS vendor_name FROM vendor_payouts po JOIN vendors v ON v.id = po.vendor_id ORDER BY po.id DESC LIMIT 20'),
        ]);
    }

    /**
     * Mutabakat: müşteriden tahsil edilen tutar, satıcılara borç, ödenen, Rafımda'nın komisyon geliri.
     * @return array<string, float>
     */
    private function summary(): array
    {
        $db = $this->app->db();
        $platform = $this->app->container->get('vendors')->platformId();
        $collected = (float) $db->value("SELECT COALESCE(SUM(grand_total), 0) FROM orders WHERE payment_status IN ('paid','partially_refunded')");
        $refunded = (float) $db->value("SELECT COALESCE(SUM(grand_total), 0) FROM orders WHERE payment_status = 'refunded'");
        $sum = fn(string $where, array $vars = []) => (float) $db->value('SELECT COALESCE(SUM(amount), 0) FROM vendor_ledger WHERE ' . $where, $vars);
        $commission = -$sum("type IN ('commission','commission_reversal')");
        $invite = $sum("type = 'invite_reward'");
        return [
            'collected' => round($collected, 2), 'refunded' => round($refunded, 2),
            'open_vendor' => round((float) $db->value("SELECT COALESCE(SUM(net_total), 0) FROM vendor_orders WHERE vendor_id != ? AND status IN ('processing','shipped')", [$platform]), 2),
            'owed' => round($sum('1 = 1'), 2),   // satıcılara borç: defter bakiyesi (ödemeler düşülmüş)
            'paid' => round(-$sum("type = 'payout'"), 2),
            'commission' => round($commission, 2), 'invite' => round($invite, 2), 'net_commission' => round($commission - $invite, 2),
            'platform_sales' => round((float) $db->value("SELECT COALESCE(SUM(items_total + shipping_total), 0) FROM vendor_orders WHERE vendor_id = ? AND status = 'delivered'", [$platform]), 2),
        ];
    }

    /** Bankaya toplu ödeme talimatı hazırlamak için ödenebilir liste (CSV). */
    public function export(Request $r): Response
    {
        $out = "\xEF\xBB\xBF" . "Satıcı;Ünvan;Hesap sahibi;IBAN;Tutar\n";
        foreach ($this->ledger()->payable() as $v) {
            $out .= implode(';', array_map(fn($x) => '"' . str_replace('"', '""', (string) $x) . '"',
                [$v['name'], $v['legal_name'], $v['iban_holder'], $v['iban'], number_format((float) $v['available'], 2, ',', '')])) . "\n";
        }
        return new Response($out, 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="hakedisler-' . date('Ymd') . '.csv"']);
    }

    public function vendor(Request $r): Response
    {
        $v = $this->app->container->get('vendors')->find((int) $r->param('id'));
        if (!$v) {
            return $this->redirect('/yonetim/hakedisler', 'Satıcı bulunamadı.', 'error');
        }
        $page = $this->paginate('SELECT COUNT(*) FROM vendor_ledger WHERE vendor_id = ?', 'SELECT * FROM vendor_ledger WHERE vendor_id = ? ORDER BY id DESC', [$v['id']], $r->int('sayfa', 1), 50);
        return $this->page('vendor::admin/payout-vendor', $v['name'] . ' · hakediş', $page + ['v' => $v, 'balance' => $this->ledger()->balance((int) $v['id'])]);
    }

    public function pay(Request $r): Response
    {
        $id = (int) $r->param('id');
        $err = $this->ledger()->payout($id, (float) (parse_number($r->str('amount')) ?? 0), $r->str('reference'), $this->app->auth()->id(), $r->str('note'));
        return $this->redirect("/yonetim/hakedisler/satici/$id", $err ?? 'Ödeme kaydedildi, satıcıya e-posta gitti.', $err ? 'error' : 'success');
    }

    public function adjust(Request $r): Response
    {
        $id = (int) $r->param('id');
        $err = $this->ledger()->adjust($id, (float) (parse_number($r->str('amount')) ?? 0), $r->str('note'), $this->app->auth()->id());
        return $this->redirect("/yonetim/hakedisler/satici/$id", $err ?? 'Düzeltme kaydı eklendi.', $err ? 'error' : 'success');
    }
}
