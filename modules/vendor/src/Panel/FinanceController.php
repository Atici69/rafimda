<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Vendor\CommissionInvoices;
use Sp\Modules\Vendor\Finance;
use Sp\Modules\Vendor\Ledger;

/** Satıcı cüzdanı: bakiye, ödeme takvimi, hareketler, hesap ekstresi ve Rafımda'nın komisyon faturaları. */
final class FinanceController extends PanelController
{
    public function index(Request $r): Response
    {
        $vid = $this->vendorId();
        $page = $this->paginate('SELECT COUNT(*) FROM vendor_ledger WHERE vendor_id = ?', 'SELECT * FROM vendor_ledger WHERE vendor_id = ? ORDER BY id DESC', [$vid], $r->int('sayfa', 1), 50);
        return $this->page('vendor::panel/finance', 'Finans', $page + [
            'balance' => $this->app->container->get('vendor.ledger')->balance($vid),
            'payouts' => $this->app->db()->all('SELECT * FROM vendor_payouts WHERE vendor_id = ? ORDER BY id DESC LIMIT 20', [$vid]),
            'holdDays' => Ledger::holdDays(),
            'calendar' => $this->app->container->get('vendor.finance')->calendar($vid),
            'vendor' => $this->auth()->user()['vendor'], 'ibanRequest' => $this->app->container->get('vendor.security')->pendingIban($vid),
            'canChange' => $this->auth()->can('store'),
        ]);
    }

    public function statement(Request $r): Response
    {
        $fin = $this->app->container->get('vendor.finance');
        $st = $fin->statement($this->vendorId(), $r->str('bas'), $r->str('bit'));
        if ($r->str('indir') === '1') {
            $file = $fin->statementSheet($st);
            return new Response($file['body'], 200, ['Content-Type' => $file['type'], 'Cache-Control' => 'private, no-store',
                'Content-Disposition' => 'attachment; filename="ekstre-' . $st['from'] . '-' . $st['to'] . '.' . $file['ext'] . '"']);
        }
        return $this->page('vendor::panel/statement', 'Hesap ekstresi', ['st' => $st, 'base' => '/satici-paneli/finans/ekstre']);
    }

    public function invoices(Request $r): Response
    {
        $rows = $this->app->db()->all('SELECT * FROM vendor_invoices WHERE vendor_id = ? ORDER BY period DESC LIMIT 60', [$this->vendorId()]);
        return $this->page('vendor::panel/invoices', 'Faturalarım', ['rows' => $rows]);
    }

    public function invoice(Request $r): Response
    {
        $ci = $this->app->container->get('vendor.commission_invoices');
        $inv = $ci->find((int) $r->param('id'));
        if (!$inv || (int) $inv['vendor_id'] !== $this->vendorId()) {
            throw new HttpException(404);
        }
        return self::invoiceResponse($this->app, $inv);
    }

    /** Fatura PDF'i, entegratör bağlantısı ya da (kesilmemişse) fatura dökümü. */
    public static function invoiceResponse(\Sp\Core\App $app, array $inv): Response
    {
        $ci = $app->container->get('vendor.commission_invoices');
        if ($f = $ci->pdfFile($inv)) {
            return new Response((string) file_get_contents($f), 200, ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff',
                'Content-Disposition' => 'inline; filename="' . $inv['number'] . '.pdf"', 'Cache-Control' => 'private, no-store']);
        }
        if ($inv['pdf_url'] !== '') {
            return Response::redirect((string) $inv['pdf_url']);
        }
        $html = $app->view()->render('vendor::admin/commission-invoice-print', ['inv' => $inv, 'data' => $ci->data($inv), 'label' => CommissionInvoices::periodLabel((string) $inv['period'])]);
        return new Response($html, 200, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }
}
