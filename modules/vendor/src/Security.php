<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;
use Sp\Core\Support\Activity;

/**
 * Satıcı hesap güvenliği: girişte tek kullanımlık doğrulama kodu (SMS, SMS ayarlı değilse e-posta) ve IBAN değişikliğinin onayla yapılması.
 * SMS gönderimi 'vendor.sms_send' kancasıyla bir SMS firmasına bağlanır (firma belgesine göre); bağlı değilken kod e-postayla gider.
 */
final class Security
{
    public function __construct(private App $app)
    {
    }

    public static function twoFactorOn(): bool
    {
        return setting('vendor.two_factor', '1') === '1';
    }

    /** Kodu üret ve gönder. @param array<string, mixed> $user @return string kanal: sms | email */
    public function sendCode(array $user): string
    {
        $code = (string) random_int(100000, 999999);
        $db = $this->app->db();
        $db->update('vendor_users', ['otp_hash' => hash('sha256', $code . '|' . $user['id']), 'otp_expires_at' => date('Y-m-d H:i:s', time() + 600), 'otp_attempts' => 0], ['id' => $user['id']]);
        $text = setting('site.name', 'Rafımda') . ' satıcı paneli giriş kodunuz: ' . $code . '. Kodu kimseyle paylaşmayın.';
        $phone = trim((string) ($user['phone'] ?? ''));
        if ($phone === '' && ($user['role'] ?? '') === 'owner') {
            $phone = trim((string) ($user['vendor']['phone'] ?? ''));   // mağaza sahibi: başvurudaki telefon
        }
        if ($phone !== '' && $this->app->events()->filter('vendor.sms_send', null, ['phone' => $phone, 'text' => $text]) === true) {
            return 'sms';
        }
        $this->app->container->get('vendor.mail')->send((string) $user['email'], 'Satıcı paneli giriş kodunuz', 'otp', ['code' => $code]);
        return 'email';
    }

    /** @return string|null hata */
    public function verifyCode(int $userId, string $code): ?string
    {
        $db = $this->app->db();
        $u = $db->first('SELECT * FROM vendor_users WHERE id = ? AND active = 1', [$userId]);
        if (!$u || $u['otp_hash'] === '' || !$u['otp_expires_at'] || strtotime((string) $u['otp_expires_at']) < time()) {
            return 'Kodun süresi doldu. Yeniden giriş yapın.';
        }
        if ((int) $u['otp_attempts'] >= 5) {
            $db->update('vendor_users', ['otp_hash' => ''], ['id' => $userId]);
            return 'Çok fazla hatalı deneme. Yeniden giriş yapın.';
        }
        if (!hash_equals((string) $u['otp_hash'], hash('sha256', preg_replace('/\D/', '', $code) . '|' . $userId))) {
            $db->update('vendor_users', ['otp_attempts' => (int) $u['otp_attempts'] + 1], ['id' => $userId]);
            return 'Kod hatalı.';
        }
        $db->update('vendor_users', ['otp_hash' => '', 'otp_expires_at' => null, 'otp_attempts' => 0], ['id' => $userId]);
        return null;
    }

    /* ------------------------------------------------------------ IBAN değişikliği */

    /** @param array<string, mixed>|null $file @return string|null hata */
    public function requestIban(int $vendorId, int $userId, string $iban, string $holder, ?array $file): ?string
    {
        $vendors = $this->app->container->get('vendors');
        $v = $vendors->find($vendorId);
        $norm = Vendors::normalizeIban($iban);
        if (!$v || $norm === null) {
            return 'IBAN geçersiz. TR ile başlayan 26 karakterli IBAN girin.';
        }
        if (trim($holder) === '') {
            return 'Hesap sahibini yazın.';
        }
        if ($norm === $v['iban']) {
            return 'Bu IBAN zaten kayıtlı.';
        }
        $db = $this->app->db();
        if ($db->value("SELECT id FROM vendor_change_requests WHERE vendor_id = ? AND field = 'iban' AND status = 'pending'", [$vendorId])) {
            return 'İncelenen bir IBAN değişikliği talebiniz var.';
        }
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return 'Yeni hesabın firmaya ait olduğunu gösteren belgeyi (hesap cüzdanı ya da banka yazısı) ekleyin.';
        }
        if ($err = $vendors->fileError($file)) {
            return 'Belge: ' . $err;
        }
        $stored = $vendors->storePrivate($file, 'vendor-docs');
        if (!$stored) {
            return 'Belge kaydedilemedi, yeniden deneyin.';
        }
        $id = $db->insert('vendor_change_requests', ['vendor_id' => $vendorId, 'field' => 'iban',
            'new_value' => json_encode(['iban' => $norm, 'iban_holder' => mb_substr(trim($holder), 0, 255)], JSON_UNESCAPED_UNICODE),
            'old_value' => json_encode(['iban' => $v['iban'], 'iban_holder' => $v['iban_holder']], JSON_UNESCAPED_UNICODE),
            'file_path' => $stored['path'], 'file_mime' => $stored['mime'], 'status' => 'pending', 'note' => '', 'requested_by' => $userId, 'decided_by' => 0,
            'created_at' => $db->now(), 'updated_at' => $db->now()]);
        Activity::log('vendor.iban_requested', 'vendor', $vendorId, ['request' => $id]);
        $mail = $this->app->container->get('vendor.mail');
        // kayıtlı adrese uyarı: talebi satıcı yapmadıysa haberi olsun
        $mail->send((string) $v['email'], 'IBAN değişikliği talebi alındı', 'iban-requested', ['v' => $v, 'iban' => $norm]);
        if ($admin = setting('mail.admin_to') ?: setting('site.email')) {
            $mail->send($admin, 'IBAN değişikliği talebi: ' . $v['name'], 'iban-admin', ['v' => $v, 'iban' => $norm]);
        }
        return null;
    }

    public function decideIban(int $requestId, bool $approve, string $note, int $adminId): ?string
    {
        $db = $this->app->db();
        $req = $db->first("SELECT * FROM vendor_change_requests WHERE id = ? AND field = 'iban'", [$requestId]);
        if (!$req || $req['status'] !== 'pending') {
            return 'Talep bulunamadı ya da sonuçlandı.';
        }
        if (!$approve && trim($note) === '') {
            return 'Ret sebebini yazın.';
        }
        $new = json_decode((string) $req['new_value'], true) ?: [];
        $db->transaction(function () use ($db, $req, $new, $approve, $note, $adminId) {
            $db->update('vendor_change_requests', ['status' => $approve ? 'approved' : 'rejected', 'note' => mb_substr(trim($note), 0, 1000), 'decided_by' => $adminId,
                'decided_at' => $db->now(), 'updated_at' => $db->now()], ['id' => $req['id']]);
            if ($approve) {
                $db->update('vendors', ['iban' => (string) $new['iban'], 'iban_holder' => (string) $new['iban_holder'], 'updated_at' => $db->now()], ['id' => $req['vendor_id']]);
            }
        });
        Activity::log($approve ? 'vendor.iban_approved' : 'vendor.iban_rejected', 'vendor', (int) $req['vendor_id'], ['request' => $requestId]);
        $this->app->container->get('vendor.compliance')->record((int) $req['vendor_id'], 'iban', $approve ? 'approved' : 'rejected', $note, 0, 'req:' . $requestId, $adminId);
        $v = $this->app->container->get('vendors')->find((int) $req['vendor_id']);
        $this->app->container->get('vendor.mail')->send((string) $v['email'], $approve ? 'IBAN değişikliğiniz onaylandı' : 'IBAN değişikliği talebiniz onaylanmadı', 'iban-result',
            ['v' => $v, 'approved' => $approve, 'note' => $note, 'iban' => (string) $new['iban']]);
        return null;
    }

    /** @return array<string, mixed>|null */
    public function pendingIban(int $vendorId): ?array
    {
        $r = $this->app->db()->first("SELECT * FROM vendor_change_requests WHERE vendor_id = ? AND field = 'iban' AND status = 'pending' ORDER BY id DESC LIMIT 1", [$vendorId]);
        if ($r) {
            $r['new'] = json_decode((string) $r['new_value'], true) ?: [];
            $r['old'] = json_decode((string) $r['old_value'], true) ?: [];
        }
        return $r;
    }
}
