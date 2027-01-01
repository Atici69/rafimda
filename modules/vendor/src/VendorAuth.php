<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;

/**
 * Satıcı paneli girişi. Yönetim paneli kullanıcılarından tamamen ayrıdır (vendor_users tablosu, ayrı oturum anahtarı).
 *
 * Roller:
 *   owner    mağaza sahibi: her şey + personel
 *   manager  yönetici: ürün, sipariş, finans, mağaza ayarları
 *   catalog  ürün sorumlusu: ürünler
 *   orders   sipariş/kargo sorumlusu: siparişler
 *   finance  muhasebe: finans ve hakediş
 */
final class VendorAuth
{
    public const ROLES = ['owner' => 'Mağaza sahibi', 'manager' => 'Yönetici', 'catalog' => 'Ürün sorumlusu', 'orders' => 'Sipariş ve kargo', 'finance' => 'Muhasebe'];
    public const PERMS = [
        'owner' => ['products', 'orders', 'finance', 'store', 'staff'],
        'manager' => ['products', 'orders', 'finance', 'store'],
        'catalog' => ['products'],
        'orders' => ['orders'],
        'finance' => ['finance'],
    ];
    private const SESSION_KEY = 'vendor.uid';
    public const PENDING_KEY = 'vendor.pending';

    /** @var array<string, mixed>|null|false */
    private array|null|false $user = false;

    public function __construct(private App $app)
    {
    }

    /** Şifreyi doğrular, oturum açmaz. @return array<string, mixed>|null */
    public function check(string $email, string $password): ?array
    {
        $db = $this->app->db();
        $u = $db->first('SELECT * FROM vendor_users WHERE email = ? AND active = 1', [mb_strtolower(trim($email))]);
        $hash = $u['password'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
        if (!password_verify($password, (string) $hash) || !$u) {
            return null;
        }
        $v = $this->app->container->get('vendors')->find((int) $u['vendor_id']);
        if (!$v || $v['is_platform']) {
            return null;
        }
        if (password_needs_rehash((string) $u['password'], PASSWORD_DEFAULT)) {
            $db->update('vendor_users', ['password' => password_hash($password, PASSWORD_DEFAULT)], ['id' => $u['id']]);
        }
        $u['vendor'] = $v;
        return $u;
    }

    /** @param array<string, mixed> $u */
    public function start(array $u): void
    {
        $db = $this->app->db();
        $this->app->session()->forget(self::PENDING_KEY);
        $this->app->session()->regenerate();
        $this->app->session()->set(self::SESSION_KEY, (int) $u['id']);
        $db->update('vendor_users', ['last_login_at' => $db->now()], ['id' => $u['id']]);
        $this->user = false;
    }

    /** Doğrulama kodu bekleyen giriş (10 dakika). */
    public function setPending(int $userId): void
    {
        $this->app->session()->regenerate();
        $this->app->session()->set(self::PENDING_KEY, ['id' => $userId, 'at' => time()]);
    }

    public function pendingId(): int
    {
        $p = $this->app->session()->get(self::PENDING_KEY);
        return is_array($p) && (int) ($p['at'] ?? 0) > time() - 600 ? (int) ($p['id'] ?? 0) : 0;
    }

    /** @return array<string, mixed>|null */
    public function attempt(string $email, string $password): ?array
    {
        $u = $this->check($email, $password);
        if ($u) {
            $this->start($u);
        }
        return $u;
    }

    /** Her istekte giriş bilgisi yeniden okunur (ör. mağaza bu arada onaylanmış ya da askıya alınmış olabilir). */
    public function forget(): void
    {
        $this->user = false;
    }

    public function logout(): void
    {
        $this->app->session()->forget(self::SESSION_KEY);
        $this->app->session()->regenerate();
        $this->user = null;
    }

    /** @return array<string, mixed>|null giriş yapan satıcı kullanıcısı (vendor alanında satıcı kaydıyla) */
    public function user(): ?array
    {
        if ($this->user === false) {
            $id = (int) $this->app->session()->get(self::SESSION_KEY, 0);
            $u = $id ? $this->app->db()->first('SELECT * FROM vendor_users WHERE id = ? AND active = 1', [$id]) : null;
            if ($u) {
                $u['vendor'] = $this->app->container->get('vendors')->find((int) $u['vendor_id']);
                if (!$u['vendor'] || $u['vendor']['is_platform']) {
                    $u = null;
                }
            }
            $this->user = $u;
        }
        return $this->user;
    }

    public function vendorId(): int
    {
        return (int) ($this->user()['vendor_id'] ?? 0);
    }

    public function can(string $perm): bool
    {
        $u = $this->user();
        return $u !== null && in_array($perm, self::PERMS[$u['role']] ?? [], true);
    }

    /** Şifre sıfırlama bağlantısı için tek kullanımlık anahtar (1 saat geçerli). Kullanıcı yoksa null. */
    public function createResetToken(string $email, int $ttl = 3600): ?string
    {
        $db = $this->app->db();
        $u = $db->first('SELECT * FROM vendor_users WHERE email = ? AND active = 1', [mb_strtolower(trim($email))]);
        if (!$u) {
            return null;
        }
        $token = bin2hex(random_bytes(24));
        $db->update('vendor_users', ['reset_token_hash' => hash('sha256', $token), 'reset_expires_at' => date('Y-m-d H:i:s', time() + max(300, $ttl))], ['id' => $u['id']]);
        return $token;
    }

    /** @return array<string, mixed>|null */
    public function findByResetToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
            return null;
        }
        $u = $this->app->db()->first('SELECT * FROM vendor_users WHERE reset_token_hash = ? AND active = 1', [hash('sha256', $token)]);
        return $u && $u['reset_expires_at'] && strtotime((string) $u['reset_expires_at']) > time() ? $u : null;
    }

    public function resetPassword(string $token, string $password): ?string
    {
        $u = $this->findByResetToken($token);
        if (!$u) {
            return 'Bağlantının süresi dolmuş. Yeniden şifre sıfırlama isteyin.';
        }
        if (mb_strlen($password) < 10) {
            return 'Şifre en az 10 karakter olmalı.';
        }
        $this->app->db()->update('vendor_users', ['password' => password_hash($password, PASSWORD_DEFAULT), 'reset_token_hash' => '', 'reset_expires_at' => null,
            'updated_at' => $this->app->db()->now()], ['id' => $u['id']]);
        return null;
    }

    /** Mağazaya personel ekle (yalnızca mağaza sahibi). */
    public function addStaff(int $vendorId, string $email, string $name, string $role, string $password): ?string
    {
        $email = mb_strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'Geçerli bir e-posta girin.';
        }
        if (!isset(self::ROLES[$role]) || $role === 'owner') {
            return 'Rol seçin.';
        }
        if (mb_strlen($password) < 10) {
            return 'Şifre en az 10 karakter olmalı.';
        }
        $db = $this->app->db();
        if ($db->value('SELECT id FROM vendor_users WHERE email = ?', [$email])) {
            return 'Bu e-posta zaten kullanılıyor.';
        }
        $db->insert('vendor_users', ['vendor_id' => $vendorId, 'email' => $email, 'password' => password_hash($password, PASSWORD_DEFAULT),
            'name' => mb_substr(trim($name), 0, 120) ?: $email, 'role' => $role, 'active' => 1, 'reset_token_hash' => '',
            'created_at' => $db->now(), 'updated_at' => $db->now()]);
        return null;
    }
}
