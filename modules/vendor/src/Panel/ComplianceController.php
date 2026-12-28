<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Vendor\Vendors;

/** Satıcı: belgeler (süresi dolanı yenileme) ve marka yetkileri. */
final class ComplianceController extends PanelController
{
    public function index(Request $r): Response
    {
        $db = $this->app->db();
        return $this->page('vendor::panel/compliance', 'Belgeler ve marka yetkileri', [
            'docs' => $db->all('SELECT id, kind, original_name, expires_at, replaced, created_at FROM vendor_documents WHERE vendor_id = ? ORDER BY replaced, id DESC', [$this->vendorId()]),
            'brands' => $db->all('SELECT ba.*, b.name AS brand_name FROM brand_authorizations ba JOIN brands b ON b.id = ba.brand_id WHERE ba.vendor_id = ? ORDER BY ba.id DESC', [$this->vendorId()]),
            'kinds' => Vendors::DOCUMENTS,
        ]);
    }

    public function renew(Request $r): Response
    {
        $err = $this->app->container->get('vendor.compliance')->renewDocument($this->vendorId(), $r->str('kind'), $r->files['document'] ?? []);
        return $this->redirect('/satici-paneli/belgeler', $err ?? 'Belge yüklendi; Rafımda inceleyip geçerlilik tarihini girecek.', $err ? 'error' : 'success');
    }

    public function brand(Request $r): Response
    {
        $err = $this->app->container->get('vendor.compliance')->requestBrand($this->vendorId(), $r->str('brand'), $r->str('role'), $r->files['document'] ?? [], $r->str('note'), $r->str('expires_at'));
        return $this->redirect('/satici-paneli/belgeler', $err ?? 'Marka yetki başvurunuz alındı; sonuç e-postayla bildirilecek.', $err ? 'error' : 'success');
    }
}
