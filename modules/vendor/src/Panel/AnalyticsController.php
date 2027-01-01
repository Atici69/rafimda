<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/** Satıcı: kendi ürünlerinin ziyaretçi analizi (yalnızca toplu sayılar). */
final class AnalyticsController extends PanelController
{
    public function index(Request $r): Response
    {
        $data = $this->app->container->get('vendor.analytics')->report($this->vendorId(), $r->str('bas'), $r->str('bit'));
        return $this->page('vendor::panel/analytics', 'Ürün analizi', ['d' => $data]);
    }
}
