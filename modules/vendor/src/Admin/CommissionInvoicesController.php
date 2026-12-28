<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Admin;

use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\System\AdminController;
use Sp\Modules\Vendor\CommissionInvoices;
use Sp\Modules\Vendor\Panel\FinanceController;

/** Yönetim: satıcılara aylık komisyon ve kargo faturaları; faturası eksik satıcı paketleri. */
final class CommissionInvoicesController extends AdminController
{
    private function ci(): CommissionInvoices
    {
        return $this->app->container->get('vendor.commission_invoices');
    }

    public function index(Request $r): Response
    {
        $period = CommissionInvoices::validPeriod($r->str('donem')) ? $r->str('donem') : date('Y-m', strtotime(date('Y-m-01') . ' -1 day'));
        $rows = $this->app->db()->all('SELECT i.*, v.name AS vendor_name, v.legal_name FROM vendor_invoices i JOIN vendors v ON v.id = i.vendor_id WHERE i.period = ? ORDER BY v.name', [$period]);
        return $this->page('vendor::admin/commission-invoices', 'Komisyon faturaları', ['rows' => $rows, 'period' => $period,
            'periods' => array_column($this->app->db()->all('SELECT DISTINCT period FROM vendor_invoices ORDER BY period DESC LIMIT 24'), 'period'),
            'missing' => $this->app->container->get('vendor.finance')->missingInvoices(null, 100),
            'auto' => $this->app->container->has('invoices') && setting('invoice.active') === '1']);
    }

    public function generate(Request $r): Response
    {
        $period = $r->str('period');
        if (!CommissionInvoices::validPeriod($period) || $period >= date('Y-m')) {
            return $this->redirect('/yonetim/komisyon-faturalari', 'Yalnızca biten aylar için fatura hazırlanır.', 'error');
        }
        $n = $this->ci()->generate($period);
        return $this->redirect('/yonetim/komisyon-faturalari?donem=' . $period, $n ? $n . ' satıcı için fatura hazırlandı.' : 'Bu dönem için yeni fatura yok.');
    }

    public function issue(Request $r): Response
    {
        $inv = $this->ci()->find((int) $r->param('id'));
        $err = $this->ci()->issue((int) $r->param('id'));
        return $this->redirect('/yonetim/komisyon-faturalari?donem=' . ($inv['period'] ?? ''), $err ?? 'Fatura kesildi ve satıcıya gönderildi.', $err ? 'error' : 'success');
    }

    public function mark(Request $r): Response
    {
        $inv = $this->ci()->find((int) $r->param('id'));
        $err = $this->ci()->markIssued((int) $r->param('id'), $r->str('invoice_number'), $r->files['pdf'] ?? null);
        return $this->redirect('/yonetim/komisyon-faturalari?donem=' . ($inv['period'] ?? ''), $err ?? 'Fatura kesildi olarak işaretlendi.', $err ? 'error' : 'success');
    }

    public function show(Request $r): Response
    {
        $inv = $this->ci()->find((int) $r->param('id'));
        if (!$inv) {
            throw new HttpException(404);
        }
        return FinanceController::invoiceResponse($this->app, $inv);
    }

    public function statement(Request $r): Response
    {
        $v = $this->app->container->get('vendors')->find((int) $r->param('id'));
        if (!$v) {
            throw new HttpException(404);
        }
        $fin = $this->app->container->get('vendor.finance');
        $st = $fin->statement((int) $v['id'], $r->str('bas'), $r->str('bit'));
        if ($r->str('indir') === '1') {
            $file = $fin->statementSheet($st);
            return new Response($file['body'], 200, ['Content-Type' => $file['type'], 'Cache-Control' => 'private, no-store',
                'Content-Disposition' => 'attachment; filename="ekstre-' . slugify((string) $v['name']) . '-' . $st['from'] . '-' . $st['to'] . '.' . $file['ext'] . '"']);
        }
        return $this->page('vendor::panel/statement', $v['name'] . ' · hesap ekstresi', ['st' => $st, 'base' => '/yonetim/hakedisler/satici/' . $v['id'] . '/ekstre']);
    }
}
