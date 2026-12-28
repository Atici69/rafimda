<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;

/** Mağaza takibi: üye müşteri mağazayı takip eder; takipçi sayısı mağaza sayfasında ve satıcı panelinde görünür. */
final class Followers
{
    public function __construct(private App $app)
    {
    }

    public function follows(int $vendorId, int $customerId): bool
    {
        return $customerId > 0 && (bool) $this->app->db()->value('SELECT id FROM vendor_followers WHERE vendor_id = ? AND customer_id = ?', [$vendorId, $customerId]);
    }

    /** Takip ediyorsa bırakır, etmiyorsa takip eder. Döndürür: şimdi takip ediyor mu. */
    public function toggle(int $vendorId, int $customerId): bool
    {
        $db = $this->app->db();
        if ($this->follows($vendorId, $customerId)) {
            $db->query('DELETE FROM vendor_followers WHERE vendor_id = ? AND customer_id = ?', [$vendorId, $customerId]);
            $now = false;
        } else {
            try {
                $db->insert('vendor_followers', ['vendor_id' => $vendorId, 'customer_id' => $customerId, 'created_at' => $db->now()]);
            } catch (\Throwable) {
                // aynı anda iki istek: benzersiz dizin ikinci kaydı engeller
            }
            $now = true;
        }
        $db->update('vendors', ['follower_count' => (int) $db->value('SELECT COUNT(*) FROM vendor_followers WHERE vendor_id = ?', [$vendorId])], ['id' => $vendorId]);
        return $now;
    }

    /** @return list<array<string, mixed>> müşterinin takip ettiği görünür mağazalar */
    public function forCustomer(int $customerId): array
    {
        return $this->app->db()->all("SELECT v.id, v.name, v.slug, v.score, v.follower_count FROM vendor_followers f JOIN vendors v ON v.id = f.vendor_id
            WHERE f.customer_id = ? AND v.status = 'approved' ORDER BY f.id DESC", [$customerId]);
    }
}
