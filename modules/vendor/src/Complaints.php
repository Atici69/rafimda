<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;
use Sp\Core\Support\Activity;

/**
 * Şikâyet ve hak ihlali bildirimleri. Ürün sayfasından herkes bildirebilir; yönetim inceler, satıcıya iletir (yanıt süresiyle),
 * satıcı panelden itiraz/yanıt yazar, yönetim karar verir (gerekirse ürünü yayından kaldırır). Bildirene her adımda e-posta gider.
 */
final class Complaints
{
    public const REASONS = [
        'counterfeit' => 'Sahte ya da taklit ürün',
        'ip' => 'Marka, telif ya da patent hakkı ihlali',
        'misleading' => 'Yanıltıcı açıklama ya da görsel',
        'prohibited' => 'Satışı yasak ya da tehlikeli ürün',
        'price' => 'Fiyat ya da kampanya sorunu',
        'other' => 'Diğer',
    ];
    public const STATUSES = ['open' => 'Yeni', 'forwarded' => 'Satıcıdan yanıt bekleniyor', 'answered' => 'Satıcı yanıtladı', 'resolved' => 'Haklı bulundu', 'rejected' => 'Yerinde bulunmadı'];

    public function __construct(private App $app)
    {
    }

    public static function responseDays(): int
    {
        return max(1, (int) (setting('vendor.complaint_days', '3') ?: 3));
    }

    /** @param array<string, mixed> $in @param array<string, mixed>|null $file @return int|string kayıt id ya da hata */
    public function create(int $productId, array $in, ?array $file, int $customerId, string $ip): int|string
    {
        $db = $this->app->db();
        $p = $db->first('SELECT id, vendor_id, name FROM products WHERE id = ?', [$productId]);
        if (!$p) {
            return 'Ürün bulunamadı.';
        }
        $reason = (string) ($in['reason'] ?? '');
        $email = mb_strtolower(trim((string) ($in['email'] ?? '')));
        $detail = trim((string) ($in['detail'] ?? ''));
        if (!isset(self::REASONS[$reason])) {
            return 'Şikâyet konusunu seçin.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'Sonucu bildirebilmemiz için geçerli bir e-posta yazın.';
        }
        if (mb_strlen($detail) < 10) {
            return 'Lütfen şikâyetinizi birkaç cümleyle açıklayın.';
        }
        $stored = null;
        if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $vendors = $this->app->container->get('vendors');
            if ($err = $vendors->fileError($file)) {
                return 'Ek dosya: ' . $err;
            }
            $stored = $vendors->storePrivate($file, 'complaints');
        }
        $id = $db->insert('complaints', [
            'number' => 'TMP' . bin2hex(random_bytes(5)), 'product_id' => $productId, 'vendor_id' => (int) $p['vendor_id'], 'customer_id' => $customerId,
            'name' => mb_substr(trim((string) ($in['name'] ?? '')), 0, 160), 'email' => $email, 'reason' => $reason, 'detail' => mb_substr($detail, 0, 4000),
            'file_path' => $stored['path'] ?? '', 'file_mime' => $stored['mime'] ?? '', 'status' => 'open', 'seller_response' => '', 'admin_note' => '',
            'product_removed' => 0, 'ip' => mb_substr($ip, 0, 45), 'created_at' => $db->now(), 'updated_at' => $db->now(),
        ]);
        $number = 'SK' . (10000 + $id);
        $db->update('complaints', ['number' => $number], ['id' => $id]);
        $mail = $this->app->container->get('vendor.mail');
        $c = $this->find($id);
        $mail->send($email, 'Şikâyetiniz alındı: ' . $number, 'complaint-received', ['c' => $c]);
        if ($admin = setting('mail.admin_to') ?: setting('site.email')) {
            $mail->send($admin, 'Yeni şikâyet: ' . $number . ' · ' . self::REASONS[$reason], 'complaint-admin', ['c' => $c]);
        }
        return $id;
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $c = $this->app->db()->first('SELECT c.*, p.name AS product_name, p.slug AS product_slug, p.active AS product_active, v.name AS vendor_name, v.email AS vendor_email, v.is_platform
            FROM complaints c LEFT JOIN products p ON p.id = c.product_id LEFT JOIN vendors v ON v.id = c.vendor_id WHERE c.id = ?', [$id]);
        if ($c) {
            $c['reason_label'] = self::REASONS[$c['reason']] ?? $c['reason'];
            $c['status_label'] = self::STATUSES[$c['status']] ?? $c['status'];
            $c['overdue'] = $c['status'] === 'forwarded' && $c['seller_due_at'] && strtotime((string) $c['seller_due_at']) < time();
        }
        return $c;
    }

    /** Satıcıya ilet: satıcı {gün} iş günü içinde yanıt verir. Rafımda'nın kendi ürününde iletme yok. */
    public function forward(int $id, int $userId, string $note = ''): ?string
    {
        $c = $this->find($id);
        if (!$c || $c['status'] !== 'open') {
            return 'Yalnızca yeni şikâyetler satıcıya iletilir.';
        }
        if ($c['is_platform']) {
            return 'Bu ürün Rafımda\'nın kendi mağazasında; doğrudan karar verin.';
        }
        $db = $this->app->db();
        $due = date('Y-m-d H:i:s', Delivery::addBusinessDays(time(), self::responseDays()));
        $db->update('complaints', ['status' => 'forwarded', 'seller_due_at' => $due, 'updated_at' => $db->now()], ['id' => $id]);
        Activity::log('complaint.forwarded', 'complaint', $id);
        $this->app->container->get('vendor.mail')->send((string) $c['vendor_email'], 'Ürününüz hakkında şikâyet: ' . $c['number'], 'complaint-seller',
            ['c' => $this->find($id), 'note' => $note]);
        return null;
    }

    public function respond(int $id, int $vendorId, string $text): ?string
    {
        $c = $this->find($id);
        if (!$c || (int) $c['vendor_id'] !== $vendorId || $c['status'] !== 'forwarded') {
            return 'Bu şikâyete şu an yanıt verilemez.';
        }
        if (mb_strlen(trim($text)) < 10) {
            return 'Yanıtınızı birkaç cümleyle yazın; belgeniz varsa açıklayın.';
        }
        $db = $this->app->db();
        $db->update('complaints', ['status' => 'answered', 'seller_response' => mb_substr(trim($text), 0, 4000), 'answered_at' => $db->now(), 'updated_at' => $db->now()], ['id' => $id]);
        if ($admin = setting('mail.admin_to') ?: setting('site.email')) {
            $this->app->container->get('vendor.mail')->send($admin, 'Satıcı şikâyeti yanıtladı: ' . $c['number'], 'complaint-admin', ['c' => $this->find($id)]);
        }
        return null;
    }

    /** Karar: haklı (isterse ürün yayından kalkar) ya da yerinde değil. Bildirene sonuç e-postası gider. */
    public function decide(int $id, bool $upheld, string $note, bool $removeProduct, int $userId): ?string
    {
        $c = $this->find($id);
        if (!$c || in_array($c['status'], ['resolved', 'rejected'], true)) {
            return 'Bu şikâyet zaten sonuçlandı.';
        }
        if (trim($note) === '') {
            return 'Karar açıklamasını yazın; şikâyet edene gönderilir.';
        }
        $db = $this->app->db();
        $remove = $upheld && $removeProduct && (int) $c['product_id'] > 0;
        $db->update('complaints', ['status' => $upheld ? 'resolved' : 'rejected', 'admin_note' => mb_substr(trim($note), 0, 4000), 'product_removed' => $remove ? 1 : 0,
            'updated_at' => $db->now()], ['id' => $id]);
        if ($remove) {
            $db->update('products', ['active' => 0, 'approval_status' => 'rejected', 'reject_reason' => mb_substr('Şikâyet ' . $c['number'] . ': ' . trim($note), 0, 255), 'updated_at' => $db->now()],
                ['id' => $c['product_id']]);
            $this->app->container->get('catalog')->flush();
            $this->app->events()->dispatch('product.updated', ['id' => (int) $c['product_id']]);
        }
        Activity::log('complaint.decided', 'complaint', $id, ['upheld' => $upheld, 'removed' => $remove]);
        if ((int) $c['vendor_id']) {
            $this->app->container->get('vendor.compliance')->record((int) $c['vendor_id'], 'complaint', 'decided', ($upheld ? 'Haklı bulundu' : 'Haksız bulundu') . ($remove ? ', ürün kaldırıldı' : '') . '. ' . trim($note),
                (int) $c['product_id'], (string) $c['number'], $userId);
        }
        $c = $this->find($id);
        $mail = $this->app->container->get('vendor.mail');
        $mail->send((string) $c['email'], 'Şikâyetiniz sonuçlandı: ' . $c['number'], 'complaint-result', ['c' => $c]);
        if (!$c['is_platform'] && in_array($c['status'], ['resolved'], true)) {
            $mail->send((string) $c['vendor_email'], 'Şikâyet sonucu: ' . $c['number'], 'complaint-result', ['c' => $c, 'seller' => true]);
        }
        return null;
    }

    /** @return array<string, int> */
    public function counts(?int $vendorId = null): array
    {
        $out = array_fill_keys(array_keys(self::STATUSES), 0);
        $rows = $vendorId === null ? $this->app->db()->all('SELECT status, COUNT(*) AS n FROM complaints GROUP BY status')
            : $this->app->db()->all("SELECT status, COUNT(*) AS n FROM complaints WHERE vendor_id = ? AND status != 'open' GROUP BY status", [$vendorId]);
        foreach ($rows as $r) {
            $out[$r['status']] = (int) $r['n'];
        }
        return $out;
    }
}
