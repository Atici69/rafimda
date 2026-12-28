<?php
declare(strict_types=1);

namespace Sp\Modules\Crm\Sms;

use Sp\Core\App;

/**
 * SMS gönderimi: Netgsm, İleti Merkezi, Mutlucell, JetSMS ve Verimor. Birden fazla firma açıksa sırayla denenir; ilki gönderemezse
 * (bakiye, başlık, bağlantı hatası) sıradakine geçilir. Her deneme sms_log tablosuna yazılır (numaranın yalnızca son dört hanesi).
 *
 * Ayarlar: sms.{firma}.username | sms.{firma}.password (şifreli) | sms.{firma}.sender | sms.{firma}.active, sms.order (virgüllü sıra).
 * Bilgilendirme iletileri (giriş kodu, sipariş bilgisi) İYS'ye takılmaz; kampanya iletileri ticari olarak işaretlenir.
 */
final class Sms
{
    public const PROVIDERS = ['netgsm' => 'Netgsm', 'iletimerkezi' => 'İleti Merkezi', 'mutlucell' => 'Mutlucell', 'jetsms' => 'JetSMS', 'verimor' => 'Verimor'];

    /** Firmaya göre giriş alanlarının adları. */
    public const FIELDS = [
        'netgsm' => ['username' => 'Abone numarası (850…)', 'password' => 'API alt kullanıcı şifresi', 'sender' => 'Gönderici başlığı'],
        'iletimerkezi' => ['username' => 'API anahtarı (key)', 'password' => 'API hash', 'sender' => 'Gönderici başlığı'],
        'mutlucell' => ['username' => 'Kullanıcı adı', 'password' => 'Şifre', 'sender' => 'Gönderici başlığı'],
        'jetsms' => ['username' => 'Kullanıcı adı', 'password' => 'Şifre', 'sender' => 'Gönderici başlığı (outbox)'],
        'verimor' => ['username' => 'Kullanıcı adı (908…)', 'password' => 'API şifresi', 'sender' => 'Gönderici başlığı'],
    ];

    public function __construct(private App $app)
    {
    }

    /** @return array{username: string, password: string, sender: string, active: bool} */
    public function credentials(string $p): array
    {
        return ['username' => setting("sms.$p.username"), 'password' => $this->app->settings()->secret("sms.$p.password"), 'sender' => setting("sms.$p.sender"),
            'active' => setting("sms.$p.active") === '1'];
    }

    public function configured(string $p): bool
    {
        $c = $this->credentials($p);
        return $c['username'] !== '' && $c['password'] !== '' && $c['sender'] !== '';
    }

    /** @return list<string> sıraya göre bütün firmalar */
    public function order(): array
    {
        $order = array_values(array_intersect(array_map('trim', explode(',', setting('sms.order'))), array_keys(self::PROVIDERS)));
        return array_values(array_unique(array_merge($order, array_keys(self::PROVIDERS))));
    }

    /** @return list<string> gönderimde denenecek firmalar (açık ve bilgileri tam), sırayla */
    public function active(): array
    {
        return array_values(array_filter($this->order(), fn($p) => $this->credentials($p)['active'] && $this->configured($p)));
    }

    public function ready(): bool
    {
        return (bool) $this->active();
    }

    /** Türkiye cep numarası: 905XXXXXXXXX biçimine. Geçersizse boş. */
    public static function normalize(string $phone): string
    {
        $d = preg_replace('/\D/', '', $phone) ?? '';
        if (str_starts_with($d, '0090')) {
            $d = substr($d, 2);
        }
        if (strlen($d) === 11 && $d[0] === '0') {
            $d = '9' . $d;
        } elseif (strlen($d) === 10 && $d[0] === '5') {
            $d = '90' . $d;
        }
        return preg_match('/^905\d{9}$/', $d) ? $d : '';
    }

    /**
     * Sıradaki açık firmalarla gönder (biri başarılı olunca durur).
     * @return array{ok: bool, provider: string, error: string}
     */
    public function send(string $phone, string $text, bool $commercial = false, string $kind = 'info'): array
    {
        $to = self::normalize($phone);
        if ($to === '') {
            return ['ok' => false, 'provider' => '', 'error' => 'Telefon numarası geçersiz.'];
        }
        $last = 'Açık SMS firması yok.';
        foreach ($this->active() as $p) {
            $r = $this->sendWith($p, $to, $text, $commercial, $kind);
            if ($r['ok']) {
                return $r;
            }
            $last = $r['error'];
        }
        return ['ok' => false, 'provider' => '', 'error' => $last];
    }

    /** @return array{ok: bool, provider: string, error: string} */
    public function sendWith(string $p, string $phone, string $text, bool $commercial = false, string $kind = 'info'): array
    {
        $to = self::normalize($phone);
        $c = $this->credentials($p);
        if ($to === '' || !$this->configured($p)) {
            return ['ok' => false, 'provider' => $p, 'error' => $to === '' ? 'Telefon numarası geçersiz.' : self::PROVIDERS[$p] . ' bilgileri eksik.'];
        }
        try {
            [$ok, $info] = (new Gateway($this->app->container->get('http')))->send($p, $c, $to, $text, $commercial);
        } catch (\Throwable $e) {
            [$ok, $info] = [false, 'Bağlantı hatası'];
        }
        $db = $this->app->db();
        $db->insert('sms_log', ['provider' => $p, 'phone' => '****' . substr($to, -4), 'kind' => mb_substr($kind, 0, 20), 'ok' => $ok ? 1 : 0,
            'response' => mb_substr($info, 0, 255), 'created_at' => $db->now()]);
        return ['ok' => $ok, 'provider' => $p, 'error' => $ok ? '' : self::PROVIDERS[$p] . ': ' . $info];
    }
}
