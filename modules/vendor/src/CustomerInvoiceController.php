<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Storefront\StoreController;

/** Müşteri: sipariş sayfasından satıcının pakete eklediği faturayı indirir (siparişin gizli bağlantısıyla). */
final class CustomerInvoiceController extends StoreController
{
    public function show(Request $r): Response
    {
        $db = $this->app->db();
        $vo = $db->first('SELECT vo.* FROM vendor_orders vo JOIN orders o ON o.id = vo.order_id WHERE o.track_token = ? AND vo.id = ?', [$r->param('token'), (int) $r->param('id')]);
        if (!$vo) {
            throw new HttpException(404);
        }
        if ($vo['invoice_url'] !== '') {
            return Response::redirect((string) $vo['invoice_url']);
        }
        $f = $this->app->container->get('vendor.finance')->invoiceFile($vo);
        if (!$f) {
            throw new HttpException(404);
        }
        return new Response((string) file_get_contents($f), 200, ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="fatura-' . $vo['number'] . '.pdf"', 'Cache-Control' => 'private, no-store']);
    }
}
