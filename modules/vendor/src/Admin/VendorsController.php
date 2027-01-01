<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Admin;

use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController;
use Sp\Modules\Vendor\Vendors;

/** Yönetim: satıcı listesi, başvuru inceleme, onay, ret, askı, belge indirme, davet raporu. */
final class VendorsController extends AdminController
{
    private function vendors(): Vendors
    {
        return $this->app->container->get('vendors');
    }

    public function index(Request $r): Response
    {
        $where = ['v.is_platform = 0'];
        $vars = [];
        if (($s = $r->str('durum')) !== '' && isset(Vendors::STATUSES[$s])) {
            $where[] = 'v.status = ?';
            $vars[] = $s;
        }
        if (($q = trim($r->str('q'))) !== '') {
            $where[] = '(v.name LIKE ? OR v.legal_name LIKE ? OR v.tax_number = ? OR v.email LIKE ?)';
            array_push($vars, "%$q%", "%$q%", $q, "%$q%");
        }
        $w = implode(' AND ', $where);
        $page = $this->paginate("SELECT COUNT(*) FROM vendors v WHERE $w",
            "SELECT v.*, (SELECT COUNT(*) FROM products p WHERE p.vendor_id = v.id AND p.active = 1) AS product_count,
                (SELECT COUNT(*) FROM vendor_orders vo WHERE vo.vendor_id = v.id AND vo.status = 'delivered') AS delivered_count
             FROM vendors v WHERE $w ORDER BY CASE WHEN v.status = 'pending' THEN 0 ELSE 1 END, v.id DESC", $vars, $r->int('sayfa', 1), 30);
        return $this->page('vendor::admin/vendors', 'Satıcılar', $page + ['counts' => $this->vendors()->counts(), 'filters' => $r->query,
            'platform' => $this->vendors()->platform()]);
    }

    public function show(Request $r): Response
    {
        $v = $this->vendors()->find((int) $r->param('id'));
        if (!$v) {
            return $this->redirect('/yonetim/saticilar', 'Satıcı bulunamadı.', 'error');
        }
        $db = $this->app->db();
        return $this->page('vendor::admin/vendor', $v['name'], [
            'v' => $v,
            'docs' => $db->all('SELECT * FROM vendor_documents WHERE vendor_id = ? ORDER BY id', [$v['id']]),
            'users' => $db->all('SELECT id, email, name, role, active, last_login_at FROM vendor_users WHERE vendor_id = ? ORDER BY id', [$v['id']]),
            'balance' => $this->app->container->get('vendor.ledger')->balance((int) $v['id']),
            'inviter' => $this->vendors()->find((int) $v['invited_by']),
            'ibanRequest' => $this->app->container->get('vendor.security')->pendingIban((int) $v['id']),
            'mainCategory' => (int) $v['main_category_id'] ? ($this->app->container->get('catalog')->categories()[(int) $v['main_category_id']]['name'] ?? '') : '',
            'stats' => ['products' => (int) $db->value('SELECT COUNT(*) FROM products WHERE vendor_id = ? AND active = 1', [$v['id']]),
                'orders' => (int) $db->value('SELECT COUNT(*) FROM vendor_orders WHERE vendor_id = ? AND status != ?', [$v['id'], 'pending']),
                'cancelled' => (int) $db->value("SELECT COUNT(*) FROM vendor_orders WHERE vendor_id = ? AND status = 'cancelled'", [$v['id']])],
            'decisions' => $db->all('SELECT * FROM vendor_decisions WHERE vendor_id = ? ORDER BY id DESC LIMIT 50', [$v['id']]),
            'brands' => $db->all('SELECT ba.*, b.name AS brand_name FROM brand_authorizations ba JOIN brands b ON b.id = ba.brand_id WHERE ba.vendor_id = ? ORDER BY ba.id DESC', [$v['id']]),
            'deletion' => $this->vendors()->deletionPlan((int) $v['id']),
            'storeBlocks' => array_values(array_filter($this->app->container->get('vendor.store_design')->blocks((int) $v['id']), fn($b) => !empty($b['image']))),
            'logoPath' => (int) $v['logo_id'] ? (string) $db->value('SELECT path FROM media WHERE id = ?', [$v['logo_id']]) : '',
        ]);
    }

    /** Yönetimden yeni satıcı formu */
    public function create(Request $r): Response
    {
        return $this->page('vendor::admin/vendor-new', 'Satıcı ekle', ['old' => [], 'errors' => [], 'categories' => $this->rootCategories()]);
    }

    public function store(Request $r): Response
    {
        $in = $r->post;
        $res = $this->vendors()->createByAdmin($in, (int) $this->app->auth()->id());
        if ($res['errors']) {
            unset($in['password']);
            $resp = $this->page('vendor::admin/vendor-new', 'Satıcı ekle', ['old' => $in, 'errors' => $res['errors'], 'categories' => $this->rootCategories()]);
            $resp->status = 422;
            return $resp;
        }
        $msg = 'Satıcı eklendi, mağaza onaylı açıldı.';
        if ($res['password'] !== '') {
            $msg .= ' Giriş şifresi (yalnızca şimdi gösteriliyor, not alın): ' . $res['password'];
        }
        if (!empty($in['send_mail'])) {
            $msg .= ' Satıcıya şifre belirleme bağlantısı e-postayla gitti.';
        }
        return $this->redirect('/yonetim/saticilar/' . $res['id'], $msg);
    }

    /** Satıcıyı sil: işlem kaydı yoksa tamamen silinir, varsa kapatılıp arşivlenir. */
    public function remove(Request $r): Response
    {
        $id = (int) $r->param('id');
        $typed = mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], trim($r->str('confirm'))), 'UTF-8');
        if (!in_array($typed, ['sil', 'sıl'], true)) {
            return $this->redirect("/yonetim/saticilar/$id", 'Onaylamak için kutuya SİL yazın.', 'error');
        }
        $res = $this->vendors()->remove($id, $r->str('reason'), (int) $this->app->auth()->id());
        if ($res['error']) {
            return $this->redirect("/yonetim/saticilar/$id", $res['error'], 'error');
        }
        return $this->redirect('/yonetim/saticilar', 'Satıcı, ürünleri ve kayıtları tamamen silindi. İşlem kaydına yazıldı.');
    }

    /** Satıcının mağaza görselini (logo ya da slayt/afiş) kaldırır; işlem kaydına yazılır. */
    public function removeStoreImage(Request $r): Response
    {
        $id = (int) $r->param('id');
        $what = $r->str('block') !== '' ? (string) (int) $r->str('block') : ($r->str('logo') === '1' ? 'logo' : '');
        if ($what === '' || $what === '0') {
            return $this->redirect("/yonetim/saticilar/$id", 'Kaldırılacak görseli seçin.', 'error');
        }
        $err = $this->app->container->get('vendor.store_design')->removeImage($id, $what, $r->str('reason'), (int) $this->app->auth()->id());
        return $err ? $this->redirect("/yonetim/saticilar/$id", $err, 'error') : $this->redirect("/yonetim/saticilar/$id", 'Görsel mağaza sayfasından kaldırıldı.');
    }

    /** @return array<int, string> */
    private function rootCategories(): array
    {
        $out = [];
        foreach ($this->app->container->get('catalog')->categories() as $id => $c) {
            if (!(int) ($c['parent_id'] ?? 0)) {
                $out[(int) $id] = (string) $c['name'];
            }
        }
        return $out;
    }

    public function ban(Request $r): Response
    {
        $id = (int) $r->param('id');
        if ($r->str('confirm') !== 'KAPAT') {
            return $this->redirect("/yonetim/saticilar/$id", 'Kalıcı kapatmayı onaylamak için kutuya KAPAT yazın.', 'error');
        }
        $err = $this->app->container->get('vendor.compliance')->ban($id, $r->str('reason'), (int) $this->app->auth()->id());
        return $this->redirect("/yonetim/saticilar/$id", $err ?? 'Mağaza kalıcı kapatıldı; ödemeleri bekletiliyor.', $err ? 'error' : 'success');
    }

    public function feature(Request $r): Response
    {
        $id = (int) $r->param('id');
        $on = $r->str('featured') === '1';
        $this->app->db()->update('vendors', ['featured' => $on ? 1 : 0], ['id' => $id]);
        return $this->redirect("/yonetim/saticilar/$id", $on ? 'Mağaza ana sayfada öne çıkanlar arasında.' : 'Mağaza öne çıkanlardan çıkarıldı.');
    }

    /** Güvenilir mağaza: ürünleri onay kuyruğuna düşmeden yayınlanır (kendi mağazalarımız gibi). */
    public function autoApprove(Request $r): Response
    {
        $id = (int) $r->param('id');
        $on = $r->str('auto') === '1';
        $this->app->db()->update('vendors', ['auto_approve' => $on ? 1 : 0], ['id' => $id]);
        Activity::log('vendor.auto_approve', 'vendor', $id, ['on' => $on]);
        return $this->redirect("/yonetim/saticilar/$id", $on ? 'Bu mağazanın ürünleri artık onaysız yayınlanacak.' : 'Bu mağazanın ürünleri yeniden onaydan geçecek.');
    }

    public function payoutHold(Request $r): Response
    {
        $id = (int) $r->param('id');
        $hold = $r->str('hold') === '1';
        $err = $this->app->container->get('vendor.compliance')->setPayoutHold($id, $hold, $r->str('reason'), (int) $this->app->auth()->id());
        return $this->redirect("/yonetim/saticilar/$id", $err ?? ($hold ? 'Ödemeler bekletiliyor.' : 'Ödeme bekletmesi kaldırıldı.'), $err ? 'error' : 'success');
    }

    public function documentExpiry(Request $r): Response
    {
        $id = (int) $r->param('id');
        $doc = (int) $r->param('doc');
        if (!$this->app->db()->value('SELECT id FROM vendor_documents WHERE id = ? AND vendor_id = ?', [$doc, $id])) {
            return $this->redirect("/yonetim/saticilar/$id", 'Belge bulunamadı.', 'error');
        }
        $err = $this->app->container->get('vendor.compliance')->setDocumentExpiry($doc, $r->str('expires_at'));
        return $this->redirect("/yonetim/saticilar/$id", $err ?? 'Belgenin geçerlilik tarihi kaydedildi.', $err ? 'error' : 'success');
    }

    public function approve(Request $r): Response
    {
        $id = (int) $r->param('id');
        $err = $this->vendors()->approve($id, $this->app->auth()->id());
        return $this->redirect("/yonetim/saticilar/$id", $err ?? 'Satıcı onaylandı, mağaza açıldı ve satıcıya e-posta gitti.', $err ? 'error' : 'success');
    }

    public function reject(Request $r): Response
    {
        $id = (int) $r->param('id');
        $err = $this->vendors()->reject($id, $r->str('reason'), $this->app->auth()->id());
        return $this->redirect("/yonetim/saticilar/$id", $err ?? 'Başvuru reddedildi, satıcıya sebebiyle bildirildi.', $err ? 'error' : 'success');
    }

    public function suspend(Request $r): Response
    {
        $id = (int) $r->param('id');
        $err = $this->vendors()->suspend($id, $r->str('reason'), $this->app->auth()->id());
        return $this->redirect("/yonetim/saticilar/$id", $err ?? 'Mağaza askıya alındı, ürünleri vitrinden kalktı.', $err ? 'error' : 'success');
    }

    /** Yalnızca yönetimin değiştirebildiği bilgiler: mağaza adı, ünvan, vergi, IBAN. */
    public function update(Request $r): Response
    {
        $id = (int) $r->param('id');
        $v = $this->vendors()->find($id);
        if (!$v) {
            return $this->redirect('/yonetim/saticilar', 'Satıcı bulunamadı.', 'error');
        }
        $db = $this->app->db();
        $row = ['updated_at' => $db->now()];
        foreach (['name' => 190, 'legal_name' => 255, 'tax_office' => 120, 'iban_holder' => 255, 'email' => 190, 'contact_name' => 160] as $k => $max) {
            if (trim($r->str($k)) !== '') {
                $row[$k] = mb_substr(trim($r->str($k)), 0, $max);
            }
        }
        if (($tax = preg_replace('/\D/', '', $r->str('tax_number')) ?? '') !== '') {
            if (!Vendors::validTaxNumber($tax)) {
                return $this->redirect("/yonetim/saticilar/$id", 'Vergi numarası 10 ya da 11 hane olmalı.', 'error');
            }
            $row['tax_number'] = $tax;
        }
        if (trim($r->str('iban')) !== '') {
            $iban = Vendors::normalizeIban($r->str('iban'));
            if ($iban === null) {
                return $this->redirect("/yonetim/saticilar/$id", 'IBAN geçersiz.', 'error');
            }
            $row['iban'] = $iban;
        }
        if (isset($row['name']) && $row['name'] !== $v['name']) {
            $row['slug'] = $this->vendors()->uniqueSlug(slugify($row['name'], 'magaza'), $id);
        }
        $db->update('vendors', $row, ['id' => $id]);
        Activity::log('vendor.updated', 'vendor', $id, array_intersect_key($row, array_flip(['name', 'iban', 'tax_number'])));
        return $this->redirect("/yonetim/saticilar/$id", 'Satıcı bilgileri kaydedildi.');
    }

    public function document(Request $r): Response
    {
        $doc = $this->app->db()->first('SELECT * FROM vendor_documents WHERE id = ? AND vendor_id = ?', [(int) $r->param('doc'), (int) $r->param('id')]);
        $path = $doc ? $this->vendors()->documentPath($doc) : null;
        if (!$path) {
            throw new HttpException(404);
        }
        Activity::log('vendor.document_viewed', 'vendor', (int) $doc['vendor_id'], ['doc' => (int) $doc['id']]);
        $name = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $doc['original_name']) ?: 'belge';
        return (new Response((string) file_get_contents($path), 200, ['Content-Type' => (string) $doc['mime'],
            'Content-Disposition' => 'inline; filename="' . $name . '"', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']));
    }

    public function decideIban(Request $r): Response
    {
        $req = $this->app->db()->first('SELECT * FROM vendor_change_requests WHERE id = ?', [(int) $r->param('id')]);
        if (!$req) {
            throw new HttpException(404);
        }
        if ($r->str('islem') === 'belge') {
            $path = $req['file_path'] !== '' ? $this->vendors()->privatePath('vendor-docs', (string) $req['file_path']) : null;
            if (!$path) {
                throw new HttpException(404);
            }
            return new Response((string) file_get_contents($path), 200, ['Content-Type' => (string) $req['file_mime'], 'Content-Disposition' => 'inline; filename="iban-belgesi"',
                'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
        }
        $err = $this->app->container->get('vendor.security')->decideIban((int) $req['id'], $r->str('islem') === 'onayla', $r->str('note'), $this->app->auth()->id());
        return $this->redirect('/yonetim/saticilar/' . $req['vendor_id'], $err ?? ($r->str('islem') === 'onayla' ? 'Yeni IBAN kaydedildi.' : 'Talep reddedildi.'), $err ? 'error' : 'success');
    }

    public function invites(Request $r): Response
    {
        $inv = $this->app->container->get('vendor.invites');
        $platform = $this->vendors()->platform();
        return $this->page('vendor::admin/invites', 'Satıcı davetleri', [
            'report' => $inv->report(), 'link' => $inv->link((int) $platform['id']), 'code' => $inv->codeFor((int) $platform['id']),
            'recent' => $this->app->db()->all('SELECT v.id, v.name, v.status, v.created_at, i.name AS inviter FROM vendors v JOIN vendors i ON i.id = v.invited_by ORDER BY v.id DESC LIMIT 50'),
        ]);
    }
}
