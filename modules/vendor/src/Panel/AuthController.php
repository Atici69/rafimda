<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Controller;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Vendor\Security;

/** Satıcı paneli girişi, çıkış ve şifre yenileme. */
final class AuthController extends Controller
{
    private function render(string $mode, array $data = [], int $status = 200): Response
    {
        $this->app->view()->resetSections();
        return Response::html($this->app->view()->render('vendor::panel/login', $data + ['mode' => $mode, 'flash' => $this->app->session()->takeFlash(), 'back' => '']), $status);
    }

    public function loginForm(Request $r): Response
    {
        if ($this->app->container->get('vendor.auth')->user()) {
            return $this->redirect('/satici-paneli');
        }
        return $this->render('login', ['back' => $r->str('donus')]);
    }

    public function login(Request $r): Response
    {
        $auth = $this->app->container->get('vendor.auth');
        $u = $auth->check($r->str('email'), $r->str('password'));
        if (!$u) {
            $this->app->session()->flash('E-posta ya da şifre hatalı.', 'error');
            return $this->redirect('/satici-paneli/giris');
        }
        $back = $r->str('donus');
        $back = str_starts_with($back, '/satici-paneli') && !str_contains($back, '//') ? $back : '/satici-paneli';
        if (Security::twoFactorOn()) {
            $auth->setPending((int) $u['id']);
            $this->app->session()->set('vendor.pending_back', $back);
            $channel = $this->app->container->get('vendor.security')->sendCode($u);
            $this->app->session()->flash($channel === 'sms' ? 'Telefonunuza 6 haneli bir giriş kodu gönderdik.' : 'E-posta adresinize 6 haneli bir giriş kodu gönderdik.', 'success');
            return $this->redirect('/satici-paneli/dogrulama');
        }
        $auth->start($u);
        return Response::redirect(url($back));
    }

    public function codeForm(Request $r): Response
    {
        if (!$this->app->container->get('vendor.auth')->pendingId()) {
            return $this->redirect('/satici-paneli/giris', 'Giriş süresi doldu, yeniden giriş yapın.', 'error');
        }
        return $this->render('otp');
    }

    public function code(Request $r): Response
    {
        $auth = $this->app->container->get('vendor.auth');
        $id = $auth->pendingId();
        if (!$id) {
            return $this->redirect('/satici-paneli/giris', 'Giriş süresi doldu, yeniden giriş yapın.', 'error');
        }
        $err = $this->app->container->get('vendor.security')->verifyCode($id, $r->str('code'));
        if ($err) {
            $this->app->session()->flash($err, 'error');
            return $this->redirect(str_contains($err, 'Yeniden giriş') ? '/satici-paneli/giris' : '/satici-paneli/dogrulama');
        }
        $u = $this->app->db()->first('SELECT * FROM vendor_users WHERE id = ? AND active = 1', [$id]);
        if (!$u) {
            return $this->redirect('/satici-paneli/giris');
        }
        $back = (string) $this->app->session()->get('vendor.pending_back', '/satici-paneli');
        $this->app->session()->forget('vendor.pending_back');
        $auth->start($u);
        return Response::redirect(url($back));
    }

    public function logout(Request $r): Response
    {
        $this->app->container->get('vendor.auth')->logout();
        return $this->redirect('/satici-paneli/giris', 'Çıkış yaptınız.');
    }

    public function forgotForm(Request $r): Response
    {
        return $this->render('forgot');
    }

    public function forgot(Request $r): Response
    {
        $token = $this->app->container->get('vendor.auth')->createResetToken($r->str('email'));
        if ($token) {
            $this->app->container->get('vendor.mail')->send(mb_strtolower(trim($r->str('email'))), 'Satıcı paneli şifre yenileme', 'reset',
                ['link' => url('/satici-paneli/sifre-yenile/' . $token)]);
        }
        // hesap olsa da olmasa da aynı yanıt (e-posta adresi yoklanamasın)
        return $this->redirect('/satici-paneli/giris', 'Bu e-postayla bir satıcı hesabı varsa şifre yenileme bağlantısı gönderildi.');
    }

    public function resetForm(Request $r): Response
    {
        if (!$this->app->container->get('vendor.auth')->findByResetToken($r->param('token'))) {
            return $this->redirect('/satici-paneli/sifremi-unuttum', 'Bağlantının süresi dolmuş. Yeniden isteyin.', 'error');
        }
        return $this->render('reset', ['token' => $r->param('token')]);
    }

    public function reset(Request $r): Response
    {
        if ($r->str('password') !== $r->str('password_confirm')) {
            $this->app->session()->flash('Şifreler aynı değil.', 'error');
            return $this->redirect('/satici-paneli/sifre-yenile/' . $r->param('token'));
        }
        $err = $this->app->container->get('vendor.auth')->resetPassword($r->param('token'), $r->str('password'));
        if ($err) {
            $this->app->session()->flash($err, 'error');
            return $this->redirect('/satici-paneli/sifre-yenile/' . $r->param('token'));
        }
        return $this->redirect('/satici-paneli/giris', 'Şifreniz yenilendi, giriş yapabilirsiniz.');
    }
}
