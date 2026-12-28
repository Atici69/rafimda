<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/** Satıcı cüzdanı: ödenebilir, bekleyen bakiye ve hareketler. */
final class FinanceController extends PanelController
{
    public function index(Request $r): Response
    {
        $vid = $this->vendorId();
        $page = $this->paginate('SELECT COUNT(*) FROM vendor_ledger WHERE vendor_id = ?', 'SELECT * FROM vendor_ledger WHERE vendor_id = ? ORDER BY id DESC', [$vid], $r->int('sayfa', 1), 50);
        return $this->page('vendor::panel/finance', 'Finans', $page + [
            'balance' => $this->app->container->get('vendor.ledger')->balance($vid),
            'payouts' => $this->app->db()->all('SELECT * FROM vendor_payouts WHERE vendor_id = ? ORDER BY id DESC LIMIT 20', [$vid]),
            'holdDays' => \Sp\Modules\Vendor\Ledger::holdDays(),
            'vendor' => $this->auth()->user()['vendor'], 'ibanRequest' => $this->app->container->get('vendor.security')->pendingIban($vid),
            'canChange' => $this->auth()->can('store'),
        ]);
    }
}
