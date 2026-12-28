<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

final class DashboardController extends PanelController
{
    public function index(Request $r): Response
    {
        $db = $this->app->db();
        $vid = $this->vendorId();
        $counts = [];
        foreach ($db->all('SELECT status, COUNT(*) AS n FROM vendor_orders WHERE vendor_id = ? GROUP BY status', [$vid]) as $row) {
            $counts[$row['status']] = (int) $row['n'];
        }
        return $this->page('vendor::panel/dashboard', 'Özet', [
            'counts' => $counts,
            'products' => ['active' => (int) $db->value('SELECT COUNT(*) FROM products WHERE vendor_id = ? AND active = 1', [$vid]),
                'pending' => (int) $db->value("SELECT COUNT(*) FROM products WHERE vendor_id = ? AND approval_status = 'pending'", [$vid]),
                'rejected' => (int) $db->value("SELECT COUNT(*) FROM products WHERE vendor_id = ? AND approval_status = 'rejected'", [$vid]),
                'out' => (int) $db->value('SELECT COUNT(*) FROM products WHERE vendor_id = ? AND active = 1 AND track_stock = 1 AND stock <= 0', [$vid])],
            'balance' => $this->auth()->can('finance') ? $this->app->container->get('vendor.ledger')->balance($vid) : null,
            'work' => $this->app->container->get('vendor.worklist')->items($vid),
            'late' => (int) $db->value("SELECT COUNT(*) FROM vendor_orders WHERE vendor_id = ? AND status = 'processing' AND ship_by IS NOT NULL AND ship_by < ?", [$vid, $db->now()]),
        ]);
    }

    public function invite(Request $r): Response
    {
        if (($this->vendor()['status'] ?? '') !== 'approved') {
            return $this->redirect('/satici-paneli');
        }
        $inv = $this->app->container->get('vendor.invites');
        $db = $this->app->db();
        return $this->page('vendor::panel/invite', 'Davet et, kazan', [
            'code' => $inv->codeFor($this->vendorId()), 'link' => $inv->link($this->vendorId()),
            'invited' => $db->all('SELECT name, status, created_at, approved_at FROM vendors WHERE invited_by = ? ORDER BY id DESC LIMIT 100', [$this->vendorId()]),
            'earned' => (float) $db->value("SELECT COALESCE(SUM(amount), 0) FROM vendor_ledger WHERE vendor_id = ? AND type = 'invite_reward'", [$this->vendorId()]),
        ]);
    }
}
