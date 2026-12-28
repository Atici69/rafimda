<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Media\MediaException;

/** Mağaza bilgileri: logo, tanıtım, iletişim, ücretsiz kargo sınırı. Vergi ve IBAN bilgisi Rafımda üzerinden değişir. */
final class StoreSettingsController extends PanelController
{
    public function form(Request $r): Response
    {
        $v = $this->vendor();
        $logo = (int) $v['logo_id'] ? (string) $this->app->db()->value('SELECT path FROM media WHERE id = ?', [$v['logo_id']]) : '';
        return $this->page('vendor::panel/store', 'Mağaza bilgileri', ['v' => $v, 'logo' => $logo]);
    }

    public function save(Request $r): Response
    {
        $in = array_intersect_key($r->post, array_flip(['about', 'phone', 'city', 'district', 'address', 'ship_note', 'return_name', 'return_phone', 'return_city', 'return_district', 'return_address']));
        $in['free_shipping_limit'] = self::decimal($r->input('free_shipping_limit'));
        if ($r->str('ship_days') !== '') {
            $in['ship_days'] = (int) $r->input('ship_days');
        }
        $f = $r->files['logo'] ?? null;
        if (is_array($f) && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $in['logo_id'] = (int) $this->app->container->get('media')->storeUpload($f, 0, (string) $this->vendor()['name'])['id'];
            } catch (MediaException $e) {
                return $this->redirect('/satici-paneli/magaza', 'Logo: ' . $e->getMessage(), 'error');
            }
        }
        $vendors = $this->app->container->get('vendors');
        $vendors->updateStore($this->vendorId(), $in);
        $msg = 'Mağaza bilgileri kaydedildi.';
        $until = $r->input('vacation') ? $r->str('vacation_until') : '';
        $was = (string) ($this->vendor()['vacation_until'] ?? '');
        if ($until !== $was || ($until !== '' && $r->str('vacation_note') !== (string) $this->vendor()['vacation_note'])) {
            if ($err = $vendors->setVacation($this->vendorId(), $until, $r->str('vacation_note'))) {
                return $this->redirect('/satici-paneli/magaza', $err, 'error');
            }
            $msg = $until !== '' ? 'Tatil modu açıldı: ürünleriniz ' . date('d.m.Y', strtotime($until)) . ' gününün sonuna kadar satışta görünmez.' : ($was !== '' ? 'Tatil modu kapandı, ürünleriniz yeniden satışta.' : $msg);
        }
        return $this->redirect('/satici-paneli/magaza', $msg);
    }
}
