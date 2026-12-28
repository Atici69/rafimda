<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Admin;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\System\AdminController;
use Sp\Modules\Vendor\CargoRates;

/** Yönetim: günlük tahsilat ve hakediş mutabakatı, Rafımda kargo anlaşmasının desi tablosu. */
final class ReconciliationController extends AdminController
{
    public function index(Request $r): Response
    {
        $rec = $this->app->container->get('vendor.reconciliation');
        return $this->page('vendor::admin/reconciliation', 'Günlük mutabakat', [
            'rows' => $rec->daily(30), 'settlements' => $rec->recentSettlements(),
        ]);
    }

    public function add(Request $r): Response
    {
        $err = $this->app->container->get('vendor.reconciliation')->addSettlement($r->str('day'), $r->str('provider'),
            (float) (parse_number($r->str('amount')) ?? 0), (float) (parse_number($r->str('fee')) ?? 0), $r->str('note'), $this->app->auth()->id());
        return $this->redirect('/yonetim/mutabakat', $err ?? 'Yatan tutar kaydedildi.', $err ? 'error' : 'success');
    }

    public function delete(Request $r): Response
    {
        $this->app->container->get('vendor.reconciliation')->deleteSettlement((int) $r->param('id'));
        return $this->redirect('/yonetim/mutabakat', 'Kayıt silindi.');
    }

    public function desi(Request $r): Response
    {
        return $this->page('vendor::admin/desi', 'Kargo desi tablosu', ['table' => CargoRates::table(), 'extra' => setting_float('vendor.desi_extra'),
            'flat' => setting_float('vendor.cargo_cost')]);
    }

    public function saveDesi(Request $r): Response
    {
        $max = (array) $r->input('max', []);
        $price = (array) $r->input('price', []);
        $rows = [];
        foreach ($max as $i => $m) {
            $rows[] = ['max' => (string) $m, 'price' => (string) ($price[$i] ?? '')];
        }
        CargoRates::save($rows, (float) (parse_number($r->str('extra')) ?? 0));
        return $this->redirect('/yonetim/desi-tablosu', 'Desi tablosu kaydedildi. Yeni siparişlerde kullanılır.');
    }
}
