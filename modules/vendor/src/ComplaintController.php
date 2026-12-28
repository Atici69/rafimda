<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\Http\Controller;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/** Vitrin: ürün sayfasından şikâyet / hak ihlali bildirimi. */
final class ComplaintController extends Controller
{
    public function submit(Request $r): Response
    {
        $pid = (int) $r->param('id');
        $slug = (string) $this->app->db()->value('SELECT slug FROM products WHERE id = ?', [$pid]);
        if ($r->str('website') !== '') {   // bot tuzağı
            return Response::redirect(url('/urun/' . $slug));
        }
        $customer = $this->app->container->has('customers') ? $this->app->container->get('customers')->current() : null;
        $res = $this->app->container->get('vendor.complaints')->create($pid, $r->post, $r->files['file'] ?? null, (int) ($customer['id'] ?? 0), $r->ip());
        if (is_string($res)) {
            $this->app->session()->flash($res, 'error');
            return Response::redirect(url('/urun/' . $slug . '#sikayet'));
        }
        $this->app->session()->flash('Şikâyetiniz alındı. İnceleyip sonucu e-postayla bildireceğiz.');
        return Response::redirect(url('/urun/' . $slug));
    }
}
