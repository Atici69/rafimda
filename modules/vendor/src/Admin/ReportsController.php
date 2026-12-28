<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Admin;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\System\AdminController;
use Sp\Modules\Vendor\Reports;

/** Yönetim: pazaryeri geliri ve satıcı performans raporu (tarih aralığı, Excel). */
final class ReportsController extends AdminController
{
    public function index(Request $r): Response
    {
        /** @var Reports $rep */
        $rep = $this->app->container->get('vendor.reports');
        $tab = $r->str('rapor') === 'performans' ? 'performans' : 'gelir';
        $data = $tab === 'gelir' ? $rep->marketplace($r->str('bas'), $r->str('bit')) : $rep->performance($r->str('bas'), $r->str('bit'));
        if ($r->str('indir') === '1') {
            $x = $tab === 'gelir' ? $rep->marketplaceSheet($data) : $rep->performanceSheet($data);
            $name = ($tab === 'gelir' ? 'pazaryeri-geliri-' : 'satici-performansi-') . $data['from'] . '_' . $data['to'] . '.' . $x['ext'];
            return new Response($x['body'], 200, ['Content-Type' => $x['type'], 'Content-Disposition' => 'attachment; filename="' . $name . '"', 'Cache-Control' => 'private, no-store']);
        }
        return $this->page('vendor::reports/admin', 'Pazaryeri raporları', ['tab' => $tab, 'data' => $data]);
    }
}
