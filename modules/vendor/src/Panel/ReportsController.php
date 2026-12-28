<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/** Satıcı: satış raporu (gün, ürün, kategori, marka) ve kendi performansı; Excel. */
final class ReportsController extends PanelController
{
    public function index(Request $r): Response
    {
        $rep = $this->app->container->get('vendor.reports');
        $data = $rep->seller($this->vendorId(), $r->str('bas'), $r->str('bit'));
        if ($r->str('indir') === '1') {
            $x = $rep->sellerSheet($data);
            return new Response($x['body'], 200, ['Content-Type' => $x['type'], 'Content-Disposition' => 'attachment; filename="satis-raporu-' . $data['from'] . '_' . $data['to'] . '.' . $x['ext'] . '"', 'Cache-Control' => 'private, no-store']);
        }
        return $this->page('vendor::reports/seller', 'Satış raporu', ['data' => $data]);
    }
}
