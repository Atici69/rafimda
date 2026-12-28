<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Admin;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\System\AdminController;

/** Yönetim: sipariş ekranındaki paketlerin durumu, takip numarası ve kargo bedeli. */
final class SubOrdersController extends AdminController
{
    public function update(Request $r): Response
    {
        $split = $this->app->container->get('vendor.split');
        $vo = $split->find((int) $r->param('id'));
        if (!$vo) {
            return $this->redirect('/yonetim/siparisler', 'Paket bulunamadı.', 'error');
        }
        $extra = ['tracking_number' => $r->str('tracking_number'), 'carrier' => $r->str('carrier'), 'note' => $r->str('note')];
        if ($r->str('cargo_cost') !== '') {
            $extra['cargo_cost'] = (float) (parse_number($r->str('cargo_cost')) ?? 0);
        }
        $status = $r->str('status');
        if ($status === $vo['status'] && isset($extra['cargo_cost'])) {
            // yalnızca kargo bedeli düzeltmesi (teslimden önce)
            if (in_array($vo['status'], ['delivered', 'refunded'], true) || $vo['is_platform']) {
                return $this->redirect('/yonetim/siparisler/' . $vo['order_id'], 'Teslim edilen paketin kargo bedeli değişmez; gerekirse hakediş ekranından düzeltme kaydı ekleyin.', 'error');
            }
            $cost = max(0.0, round($extra['cargo_cost'], 2));
            $db = $this->app->db();
            $db->update('vendor_orders', ['cargo_cost' => $cost, 'net_total' => round((float) $vo['items_total'] + (float) $vo['shipping_total'] - (float) $vo['commission_total'] - $cost, 2),
                'updated_at' => $db->now()], ['id' => $vo['id']]);
            return $this->redirect('/yonetim/siparisler/' . $vo['order_id'], 'Kargo bedeli kaydedildi.');
        }
        $err = $split->setStatus((int) $vo['id'], $status, $extra, $this->app->auth()->id());
        return $this->redirect('/yonetim/siparisler/' . $vo['order_id'], $err ?? 'Paket güncellendi.', $err ? 'error' : 'success');
    }
}
