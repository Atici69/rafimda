<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;

/**
 * Satıcı davet sistemi. Her satıcının ve Rafımda'nın kendi davet kodu ve bağlantısı vardır (/satici-ol?davet=KOD).
 * Bağlantıyla ya da kodla gelen başvuru, daveti kimin yaptığı bilinerek açılır.
 *
 * Ödüller yönetim ayarıdır (0 yazılırsa kapanır):
 *   vendor.invite_discount       davetle gelen satıcının komisyonundan düşülen puan, varsayılan 2 (%10 → %8)
 *   vendor.invite_discount_days  indirimin mağaza onayından sonra kaç gün süreceği, varsayılan 365 (ilk 12 ay)
 *   vendor.invite_share       davet eden satıcıya, davet ettiği satıcının her satışından pay (%), varsayılan 2.
 *                             Rafımda'nın komisyonundan ödenir (davet edilen satıcının hakedişinden düşülmez).
 *   vendor.invite_share_days  payın davet edilen mağazanın onayından sonra kaç gün süreceği, varsayılan 365 (ilk bir sene)
 * Pay, paket teslim edilince aynı bekleme süresiyle yazılır; paket iade edilirse geri alınır.
 * Rafımda'nın kendi kodunda davet edene pay yazılmaz.
 */
final class Invites
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(private App $app)
    {
    }

    public function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while ($this->app->db()->value('SELECT id FROM vendors WHERE invite_code = ?', [$code]));
        return $code;
    }

    public static function normalize(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
    }

    /** Satıcının davet kodu (yoksa oluşturulur). */
    public function codeFor(int $vendorId): string
    {
        $db = $this->app->db();
        $code = (string) $db->value('SELECT invite_code FROM vendors WHERE id = ?', [$vendorId]);
        if ($code === '') {
            $code = $this->newCode();
            $db->update('vendors', ['invite_code' => $code], ['id' => $vendorId]);
        }
        return $code;
    }

    public function link(int $vendorId): string
    {
        return url('/satici-ol?davet=' . $this->codeFor($vendorId));
    }

    /** Geçerli davet eden (onaylı satıcı ya da Rafımda). @return array<string, mixed>|null */
    public function inviterByCode(string $code): ?array
    {
        $code = self::normalize($code);
        if ($code === '') {
            return null;
        }
        $v = $this->app->db()->first('SELECT * FROM vendors WHERE invite_code = ?', [$code]);
        return $v && ($v['is_platform'] || $v['status'] === 'approved') ? $v : null;
    }

    /** Davetle gelen satıcının komisyonundan düşülecek puan (süresi içindeyse), yoksa 0. @param array<string, mixed> $vendor */
    public static function invitedDiscount(array $vendor): float
    {
        if ((int) ($vendor['invited_by'] ?? 0) === 0 || empty($vendor['approved_at'])) {
            return 0.0;
        }
        $raw = setting('vendor.invite_discount', '2');
        $points = parse_number($raw === '' ? '0' : $raw) ?? 0.0;
        $days = (int) (setting('vendor.invite_discount_days', '365') ?: 0);
        if ($points <= 0 || $days <= 0) {
            return 0.0;
        }
        return time() < strtotime((string) $vendor['approved_at']) + $days * 86400 ? min(100.0, $points) : 0.0;
    }

    /**
     * Davet edenin bu satıcının satışlarından alacağı pay (%), süresi içindeyse; değilse null.
     * @param array<string, mixed> $vendor davet edilen satıcı
     */
    public static function inviterShare(array $vendor): ?float
    {
        if ((int) ($vendor['invited_by'] ?? 0) === 0 || empty($vendor['approved_at'])) {
            return null;
        }
        $raw = setting('vendor.invite_share', '2');
        $rate = parse_number($raw === '' ? '0' : $raw);
        $days = (int) (setting('vendor.invite_share_days', '365') ?: 0);
        if ($rate === null || $rate <= 0 || $days <= 0) {
            return null;
        }
        return time() < strtotime((string) $vendor['approved_at']) + $days * 86400 ? min(100.0, $rate) : null;
    }

    /** @return list<array<string, mixed>> davet edenler: kaç başvuru, kaç onaylı mağaza, yazılan ödül */
    public function report(): array
    {
        return $this->app->db()->all("SELECT i.id, i.name, i.is_platform, i.invite_code, COUNT(v.id) AS applied,
                SUM(CASE WHEN v.status = 'approved' THEN 1 ELSE 0 END) AS approved,
                (SELECT COALESCE(SUM(l.amount), 0) FROM vendor_ledger l WHERE l.vendor_id = i.id AND l.type = 'invite_reward') AS rewards
            FROM vendors i JOIN vendors v ON v.invited_by = i.id GROUP BY i.id, i.name, i.is_platform, i.invite_code ORDER BY applied DESC, i.name");
    }
}
