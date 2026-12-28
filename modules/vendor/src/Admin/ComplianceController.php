<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Admin;

use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\System\AdminController;
use Sp\Modules\Vendor\Compliance;

/** Yönetim: karar kayıtları (silinmez, dışa aktarılır) ve marka yetkileri. */
final class ComplianceController extends AdminController
{
    private function compliance(): Compliance
    {
        return $this->app->container->get('vendor.compliance');
    }

    public function decisions(Request $r): Response
    {
        $where = ['1 = 1'];
        $vars = [];
        if ($r->int('satici') > 0) {
            $where[] = 'd.vendor_id = ?';
            $vars[] = $r->int('satici');
        }
        if (in_array($r->str('tur'), ['vendor', 'product', 'complaint', 'payout', 'document', 'brand', 'iban'], true)) {
            $where[] = 'd.kind = ?';
            $vars[] = $r->str('tur');
        }
        $w = implode(' AND ', $where);
        $sql = "SELECT d.*, v.name AS vendor_name, u.name AS user_name FROM vendor_decisions d LEFT JOIN vendors v ON v.id = d.vendor_id LEFT JOIN users u ON u.id = d.user_id WHERE $w ORDER BY d.id DESC";
        if ($r->str('indir') === '1') {
            $out = "\xEF\xBB\xBF" . "Tarih;Satıcı;Ürün;Karar;Sebep;Kim;Referans;IP\r\n";
            $cell = fn($x) => '"' . str_replace('"', '""', preg_replace('/^[=+\-@]/', "'$0", (string) $x)) . '"';
            foreach ($this->app->db()->all($sql . ' LIMIT 50000', $vars) as $d) {
                $out .= implode(';', array_map($cell, [$d['created_at'], $d['vendor_name'], $d['product_id'] ?: '', Compliance::label($d), $d['reason'], $d['user_name'] ?: 'Sistem', $d['ref'], $d['ip']])) . "\r\n";
            }
            return new Response($out, 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="karar-kayitlari-' . date('Ymd') . '.csv"', 'Cache-Control' => 'private, no-store']);
        }
        $page = $this->paginate("SELECT COUNT(*) FROM vendor_decisions d WHERE $w", $sql, $vars, $r->int('sayfa', 1), 50);
        return $this->page('vendor::admin/decisions', 'Karar kayıtları', $page + ['filters' => $r->query]);
    }

    public function brands(Request $r): Response
    {
        $db = $this->app->db();
        return $this->page('vendor::admin/brand-authorizations', 'Marka yetkileri', [
            'pending' => $db->all("SELECT ba.*, b.name AS brand_name, b.restricted, v.name AS vendor_name FROM brand_authorizations ba JOIN brands b ON b.id = ba.brand_id JOIN vendors v ON v.id = ba.vendor_id WHERE ba.status = 'pending' ORDER BY ba.id"),
            'recent' => $db->all("SELECT ba.*, b.name AS brand_name, v.name AS vendor_name FROM brand_authorizations ba JOIN brands b ON b.id = ba.brand_id JOIN vendors v ON v.id = ba.vendor_id WHERE ba.status <> 'pending' ORDER BY ba.decided_at DESC LIMIT 50"),
            'restricted' => $db->all('SELECT b.id, b.name, (SELECT COUNT(*) FROM brand_authorizations ba WHERE ba.brand_id = b.id AND ba.status = ?) AS sellers FROM brands b WHERE b.restricted = 1 ORDER BY b.name', ['approved']),
        ]);
    }

    public function decideBrand(Request $r): Response
    {
        $err = $this->compliance()->decideBrand((int) $r->param('id'), $r->str('decision') === 'approve', $r->str('reason'), (int) $this->app->auth()->id(), $r->str('restrict') === '1');
        return $this->redirect('/yonetim/marka-yetkileri', $err ?? 'Karar kaydedildi ve satıcıya bildirildi.', $err ? 'error' : 'success');
    }

    public function restrictBrand(Request $r): Response
    {
        $db = $this->app->db();
        $name = trim($r->str('brand'));
        $id = $r->int('brand_id') ?: (int) $db->value('SELECT id FROM brands WHERE slug = ?', [slugify($name)]);
        if (!$id) {
            return $this->redirect('/yonetim/marka-yetkileri', 'Marka bulunamadı.', 'error');
        }
        $on = $r->str('restricted') === '1';
        $db->update('brands', ['restricted' => $on ? 1 : 0, 'updated_at' => $db->now()], ['id' => $id]);
        \Sp\Core\Support\Activity::log($on ? 'brand.restricted' : 'brand.unrestricted', 'brand', $id);
        return $this->redirect('/yonetim/marka-yetkileri', $on ? 'Marka korumaya alındı; yalnızca yetkili satıcılar yeni ürün ekleyebilir.' : 'Marka koruması kaldırıldı.');
    }

    public function brandDocument(Request $r): Response
    {
        $a = $this->app->db()->first('SELECT * FROM brand_authorizations WHERE id = ?', [(int) $r->param('id')]);
        $path = $a ? $this->app->container->get('vendors')->privatePath('brand-docs', (string) $a['document_path']) : null;
        if (!$path) {
            throw new HttpException(404);
        }
        return new Response((string) file_get_contents($path), 200, ['Content-Type' => (string) $a['document_mime'], 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
