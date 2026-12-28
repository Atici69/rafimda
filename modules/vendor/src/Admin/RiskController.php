<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Admin;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\System\AdminController;

/** Yönetim: marka talepleri ve risk uyarıları. */
final class RiskController extends AdminController
{
    public function brands(Request $r): Response
    {
        return $this->page('vendor::admin/brand-requests', 'Marka talepleri', ['rows' => $this->app->container->get('vendor.brands')->pending(),
            'brands' => $this->app->db()->all('SELECT id, name FROM brands WHERE active = 1 ORDER BY name LIMIT 3000')]);
    }

    public function decideBrand(Request $r): Response
    {
        $err = $this->app->container->get('vendor.brands')->decide((int) $r->param('id'), $r->str('islem'), $r->int('target_id'), $r->str('note'), (int) $this->app->auth()->id());
        return $this->redirect('/yonetim/marka-talepleri', $err ?? 'Talep sonuçlandı; satıcıya e-posta gitti.', $err ? 'error' : 'success');
    }

    public function alerts(Request $r): Response
    {
        $status = $r->str('durum') === 'closed' ? 'closed' : 'open';
        $rows = $this->app->db()->all('SELECT a.*, v.name AS vendor_name, p.name AS product_name FROM vendor_alerts a JOIN vendors v ON v.id = a.vendor_id
            LEFT JOIN products p ON p.id = a.product_id WHERE a.status = ? ORDER BY a.id DESC LIMIT 300', [$status]);
        return $this->page('vendor::admin/alerts', 'Risk uyarıları', ['rows' => $rows, 'status' => $status]);
    }

    public function closeAlert(Request $r): Response
    {
        $this->app->container->get('vendor.alerts')->close((int) $r->param('id'), (int) $this->app->auth()->id());
        return $this->redirect('/yonetim/risk-uyarilari', 'Uyarı kapatıldı.');
    }
}
