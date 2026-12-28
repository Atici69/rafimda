<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\Http\Controller;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/** Satıcı başvurusu: /satici-ol (davet bağlantısı: /satici-ol?davet=KOD) */
final class ApplyController extends Controller
{
    public function form(Request $r): Response
    {
        $invites = $this->app->container->get('vendor.invites');
        $code = Invites::normalize($r->str('davet'));
        $inviter = $code !== '' ? $invites->inviterByCode($code) : null;
        return $this->view('vendor::apply', [
            'title' => 'Rafımda\'da satıcı ol', 'canonical' => url('/satici-ol'), 'errors' => [], 'in' => ['invite' => $inviter ? $code : ''],
            'inviter' => $inviter, 'categories' => $this->app->container->get('catalog')->rootCategories(), 'done' => false,
        ]);
    }

    public function submit(Request $r): Response
    {
        $vendors = $this->app->container->get('vendors');
        $in = $r->post;
        $errors = $vendors->validateApplication($in, $r->files);
        if ($errors) {
            unset($in['password'], $in['password_confirm']);
            $inviter = $this->app->container->get('vendor.invites')->inviterByCode((string) ($in['invite'] ?? ''));
            return $this->view('vendor::apply', [
                'title' => 'Rafımda\'da satıcı ol', 'canonical' => url('/satici-ol'), 'errors' => $errors, 'in' => $in, 'inviter' => $inviter,
                'categories' => $this->app->container->get('catalog')->rootCategories(), 'done' => false,
            ], 422);
        }
        $id = $vendors->apply($in, $r->files, $r->ip());
        return $this->view('vendor::apply', ['title' => 'Başvurunuz alındı', 'canonical' => url('/satici-ol'), 'done' => true, 'v' => $vendors->find($id),
            'errors' => [], 'in' => [], 'inviter' => null, 'categories' => []]);
    }
}
