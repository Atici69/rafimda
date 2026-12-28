<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Vendor\VendorAuth;

/** Mağaza personeli (yalnızca mağaza sahibi). */
final class StaffController extends PanelController
{
    public function index(Request $r): Response
    {
        return $this->page('vendor::panel/staff', 'Personel', [
            'users' => $this->app->db()->all('SELECT id, email, name, role, phone, active, last_login_at FROM vendor_users WHERE vendor_id = ? ORDER BY id', [$this->vendorId()]),
            'me' => (int) $this->auth()->user()['id'],
        ]);
    }

    public function add(Request $r): Response
    {
        $err = $this->auth()->addStaff($this->vendorId(), $r->str('email'), $r->str('name'), $r->str('role'), $r->str('password'));
        if (!$err && ($phone = self::phone($r->str('phone'))) !== '') {
            $this->app->db()->update('vendor_users', ['phone' => $phone], ['vendor_id' => $this->vendorId(), 'email' => mb_strtolower(trim($r->str('email')))]);
        }
        return $this->redirect('/satici-paneli/personel', $err ?? 'Personel eklendi. Giriş bilgilerini kendisine iletin.', $err ? 'error' : 'success');
    }

    public function update(Request $r): Response
    {
        $id = (int) $r->param('id');
        $db = $this->app->db();
        $u = $db->first('SELECT * FROM vendor_users WHERE id = ? AND vendor_id = ?', [$id, $this->vendorId()]);
        if (!$u || $u['role'] === 'owner') {
            return $this->redirect('/satici-paneli/personel', 'Mağaza sahibinin hesabı buradan değişmez.', 'error');
        }
        $role = $r->str('role');
        $db->update('vendor_users', ['phone' => self::phone($r->str('phone')), 'role' => isset(VendorAuth::ROLES[$role]) && $role !== 'owner' ? $role : $u['role'], 'active' => $r->input('active') ? 1 : 0,
            'updated_at' => $db->now()], ['id' => $id]);
        return $this->redirect('/satici-paneli/personel', 'Personel güncellendi.');
    }

    /** Giriş kodu için cep telefonu (yalnız rakam, 10-13 hane). */
    private static function phone(string $raw): string
    {
        $d = preg_replace('/\D/', '', $raw) ?? '';
        return strlen($d) >= 10 && strlen($d) <= 13 ? $d : '';
    }
}
