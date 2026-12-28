<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;
use Sp\Core\Support\Activity;

/**
 * Kilitli ürün: Rafımda'nın kaldırdığı (şikâyet, kural ihlali) ürün satıştan çıkar ve satıcı tarafından düzenlenip yeniden onaya gönderilemez.
 * Satıcı gerekçe ve isterse belgeyle kilit açma talebi gönderir; yönetim kabul ederse ürün yeniden yayına girer, reddederse kilit kalır.
 * Her adım satıcı karar kaydına yazılır.
 */
final class ProductLocks
{
    public function __construct(private App $app)
    {
    }

    /** @return string|null hata */
    public function lock(int $productId, string $reason, int $userId = 0, string $ref = ''): ?string
    {
        $reason = mb_substr(trim($reason), 0, 255);
        if ($reason === '') {
            return 'Kilit sebebini yazın; satıcı panelinde görünür.';
        }
        $db = $this->app->db();
        $p = $db->first('SELECT p.id, p.name, p.vendor_id, v.email, v.is_platform FROM products p JOIN vendors v ON v.id = p.vendor_id WHERE p.id = ?', [$productId]);
        if (!$p) {
            return 'Ürün bulunamadı.';
        }
        $db->update('products', ['approval_status' => 'locked', 'reject_reason' => $reason, 'active' => 0, 'updated_at' => $db->now()], ['id' => $productId]);
        // bekleyen talep varsa kapanır; yeni kilit için yeni talep gerekir
        $db->query("UPDATE product_appeals SET status = 'rejected', admin_note = 'Ürün yeniden kilitlendi.', decided_at = ? WHERE product_id = ? AND status = 'pending'", [$db->now(), $productId]);
        $this->app->container->get('catalog')->flush();
        $this->app->events()->dispatch('product.updated', ['id' => $productId]);
        $this->app->container->get('vendor.compliance')->record((int) $p['vendor_id'], 'product', 'locked', $reason, $productId, $ref, $userId);
        Activity::log('vendor.product_locked', 'product', $productId, ['reason' => $reason]);
        if (!$p['is_platform']) {
            $this->app->container->get('vendor.mail')->send((string) $p['email'], 'Ürününüz satıştan kaldırıldı: ' . $p['name'], 'product-locked', ['p' => $p, 'reason' => $reason]);
        }
        return null;
    }

    public function pending(int $productId): ?array
    {
        return $this->app->db()->first("SELECT * FROM product_appeals WHERE product_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1", [$productId]);
    }

    /** @return list<array> ürünün talep geçmişi */
    public function history(int $productId): array
    {
        return $this->app->db()->all('SELECT * FROM product_appeals WHERE product_id = ? ORDER BY id DESC LIMIT 20', [$productId]);
    }

    /** @param array<string, mixed>|null $file @return string|null hata */
    public function appeal(int $productId, int $vendorId, string $message, ?array $file): ?string
    {
        $db = $this->app->db();
        $p = $db->first('SELECT id, name, vendor_id, approval_status, reject_reason FROM products WHERE id = ?', [$productId]);
        if (!$p || (int) $p['vendor_id'] !== $vendorId) {
            return 'Ürün bulunamadı.';
        }
        if ($p['approval_status'] !== 'locked') {
            return 'Bu ürün kilitli değil.';
        }
        if ($this->pending($productId)) {
            return 'Bu ürün için incelenen bir talebiniz var.';
        }
        $message = trim($message);
        if (mb_strlen($message) < 20) {
            return 'Talebinizi birkaç cümleyle açıklayın: neyi düzelttiniz ya da kaldırmanın neden yerinde olmadığını düşünüyorsunuz.';
        }
        $stored = null;
        if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $vendors = $this->app->container->get('vendors');
            if ($err = $vendors->fileError($file)) {
                return $err;
            }
            $stored = $vendors->storePrivate($file, 'appeals');
            if (!$stored) {
                return 'Belge kaydedilemedi.';
            }
        }
        $id = $db->insert('product_appeals', ['product_id' => $productId, 'vendor_id' => $vendorId, 'lock_reason' => (string) $p['reject_reason'],
            'message' => mb_substr($message, 0, 4000), 'file_path' => $stored['path'] ?? '', 'file_mime' => $stored['mime'] ?? '', 'status' => 'pending', 'admin_note' => '',
            'decided_by' => 0, 'decided_at' => null, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $this->app->container->get('vendor.compliance')->record($vendorId, 'product', 'appealed', mb_substr($message, 0, 500), $productId);
        if ($admin = setting('mail.admin_to') ?: setting('site.email')) {
            $this->app->container->get('vendor.mail')->send($admin, 'Kilit açma talebi: ' . $p['name'], 'appeal-admin', ['p' => $p, 'id' => $id, 'message' => $message]);
        }
        return null;
    }

    public function find(int $id): ?array
    {
        return $this->app->db()->first('SELECT a.*, p.name AS product_name, v.name AS vendor_name, v.email AS vendor_email, v.status AS vendor_status
            FROM product_appeals a JOIN products p ON p.id = a.product_id JOIN vendors v ON v.id = a.vendor_id WHERE a.id = ?', [$id]);
    }

    /** Kabul: kilit kalkar, ürün yayına girer (mağaza açıksa, arşivde ya da tatilde değilse). Ret: kilit kalır. */
    public function decide(int $id, bool $accept, string $note, int $userId): ?string
    {
        $a = $this->find($id);
        if (!$a || $a['status'] !== 'pending') {
            return 'Bu talep zaten sonuçlandı.';
        }
        $note = mb_substr(trim($note), 0, 2000);
        if (!$accept && $note === '') {
            return 'Ret gerekçesini yazın; satıcıya gönderilir.';
        }
        $db = $this->app->db();
        $db->update('product_appeals', ['status' => $accept ? 'accepted' : 'rejected', 'admin_note' => $note, 'decided_by' => $userId, 'decided_at' => $db->now(),
            'updated_at' => $db->now()], ['id' => $id]);
        if ($accept) {
            $p = $db->first('SELECT vendor_archived, vacation_hidden FROM products WHERE id = ?', [$a['product_id']]);
            $live = $a['vendor_status'] === 'approved' && !$p['vendor_archived'] && !$p['vacation_hidden'];
            $db->update('products', ['approval_status' => 'approved', 'reject_reason' => '', 'active' => $live ? 1 : 0, 'approved_at' => $db->now(), 'updated_at' => $db->now()],
                ['id' => $a['product_id']]);
            $this->app->container->get('catalog')->flush();
            $this->app->events()->dispatch('product.updated', ['id' => (int) $a['product_id']]);
        }
        $this->app->container->get('vendor.compliance')->record((int) $a['vendor_id'], 'product', $accept ? 'unlocked' : 'appeal_rejected', $note, (int) $a['product_id'], '', $userId);
        Activity::log('vendor.appeal_decided', 'product', (int) $a['product_id'], ['accepted' => $accept]);
        $this->app->container->get('vendor.mail')->send((string) $a['vendor_email'], ($accept ? 'Ürününüz yeniden yayında: ' : 'Kilit açma talebiniz reddedildi: ') . $a['product_name'],
            'appeal-result', ['a' => $this->find($id)]);
        return null;
    }
}
