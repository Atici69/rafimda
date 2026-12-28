<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;
use Sp\Core\Support\Activity;

/**
 * Pazaryeri uyumu: her kararın silinmeyen kaydı, yasaklı kelimeler, kalıcı kapatma, ödeme bekletme,
 * belge geçerlilik süresi (yaklaşınca hatırlatma, geçince yeni ürün açma kısıtı), korumalı marka ve marka yetki belgesi.
 */
final class Compliance
{
    public const DECISION_LABELS = [
        'vendor:approved' => 'Mağaza onaylandı', 'vendor:rejected' => 'Başvuru reddedildi', 'vendor:suspended' => 'Mağaza askıya alındı', 'vendor:banned' => 'Mağaza kalıcı kapatıldı', 'vendor:warning' => 'Uyarı verildi',
        'product:approved' => 'Ürün onaylandı', 'product:rejected' => 'Ürün reddedildi', 'complaint:decided' => 'Şikâyet sonuçlandı',
        'payout:hold' => 'Ödemeler bekletildi', 'payout:release' => 'Ödeme bekletmesi kaldırıldı', 'document:restricted' => 'Belge süresi doldu, kısıt',
        'document:cleared' => 'Belge kısıtı kalktı', 'brand:approved' => 'Marka yetkisi onaylandı', 'brand:rejected' => 'Marka yetkisi reddedildi', 'iban:approved' => 'IBAN değişikliği onaylandı',
        'iban:rejected' => 'IBAN değişikliği reddedildi', 'product:locked' => 'Ürün kilitlendi (satıştan kaldırıldı)', 'product:appealed' => 'Kilit açma talebi gönderildi',
        'product:unlocked' => 'Kilit kaldırıldı, ürün yeniden yayında', 'product:appeal_rejected' => 'Kilit açma talebi reddedildi',
    ];

    public function __construct(private App $app)
    {
    }

    public function record(int $vendorId, string $kind, string $decision, string $reason = '', int $productId = 0, string $ref = '', ?int $userId = null): void
    {
        $db = $this->app->db();
        $db->insert('vendor_decisions', ['vendor_id' => $vendorId, 'product_id' => $productId, 'kind' => mb_substr($kind, 0, 30), 'decision' => mb_substr($decision, 0, 40),
            'reason' => mb_substr(trim($reason), 0, 4000), 'ref' => mb_substr($ref, 0, 60), 'user_id' => $userId ?? (int) $this->app->auth()->id(),
            'ip' => mb_substr((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45), 'created_at' => $db->now()]);
    }

    public static function label(array $d): string
    {
        return self::DECISION_LABELS[$d['kind'] . ':' . $d['decision']] ?? ($d['kind'] . ' · ' . $d['decision']);
    }

    /* ------------------------------------------------------------ yasaklı kelimeler */

    /** @return list<string> */
    public static function bannedWords(): array
    {
        $raw = (string) setting('vendor.banned_words', '');
        return array_values(array_unique(array_filter(array_map(fn($w) => tr_lower(trim($w)), preg_split('/[\r\n,]+/', $raw) ?: []), fn($w) => mb_strlen($w) >= 2)));
    }

    /** Metinde yasaklı kelime varsa o kelime. */
    public static function bannedHit(string $text): ?string
    {
        $t = ' ' . tr_lower(strip_tags($text)) . ' ';
        foreach (self::bannedWords() as $w) {
            if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($w, '/') . '(?![\p{L}\p{N}])/u', $t)) {
                return $w;
            }
        }
        return null;
    }

    /* ------------------------------------------------------------ kapatma ve ödeme bekletme */

    /** Kalıcı kapatma (sahte belge, sahte ürün…): ürünler kapanır, aynı vergi numarasıyla yeniden başvurulamaz, onayla açılmaz. */
    public function ban(int $vendorId, string $reason, int $userId): ?string
    {
        $vendors = $this->app->container->get('vendors');
        $v = $vendors->find($vendorId);
        if (!$v || $v['is_platform']) {
            return 'Satıcı bulunamadı.';
        }
        if (trim($reason) === '') {
            return 'Kapatma sebebini yazın; satıcıya gönderilir ve kayda geçer.';
        }
        if ($v['status'] === 'banned') {
            return null;
        }
        $db = $this->app->db();
        $db->update('vendors', ['status' => 'banned', 'status_reason' => mb_substr(trim($reason), 0, 2000), 'payout_hold' => 1,
            'payout_hold_reason' => 'Mağaza kalıcı kapatıldı', 'updated_at' => $db->now()], ['id' => $vendorId]);
        $db->query('UPDATE products SET active = 0, vendor_paused = 0, updated_at = ? WHERE vendor_id = ?', [$db->now(), $vendorId]);
        $this->app->container->get('catalog')->flush();
        $this->record($vendorId, 'vendor', 'banned', $reason, 0, '', $userId);
        Activity::log('vendor.banned', 'vendor', $vendorId, ['reason' => $reason]);
        $this->app->container->get('vendor.mail')->send((string) $v['email'], 'Mağazanız kapatıldı', 'banned', ['v' => $vendors->find($vendorId)]);
        return null;
    }

    public function setPayoutHold(int $vendorId, bool $hold, string $reason, int $userId): ?string
    {
        $v = $this->app->container->get('vendors')->find($vendorId);
        if (!$v || $v['is_platform']) {
            return 'Satıcı bulunamadı.';
        }
        if ($hold && trim($reason) === '') {
            return 'Bekletme sebebini yazın.';
        }
        $db = $this->app->db();
        $db->update('vendors', ['payout_hold' => $hold ? 1 : 0, 'payout_hold_reason' => $hold ? mb_substr(trim($reason), 0, 255) : '', 'updated_at' => $db->now()], ['id' => $vendorId]);
        $this->record($vendorId, 'payout', $hold ? 'hold' : 'release', $reason, 0, '', $userId);
        return null;
    }

    /* ------------------------------------------------------------ belgeler */

    public function setDocumentExpiry(int $docId, string $date): ?string
    {
        $db = $this->app->db();
        $doc = $db->first('SELECT * FROM vendor_documents WHERE id = ?', [$docId]);
        if (!$doc) {
            return 'Belge bulunamadı.';
        }
        $date = trim($date);
        if ($date !== '' && !Finance::date($date)) {
            return 'Tarihi YYYY-AA-GG biçiminde girin.';
        }
        $db->update('vendor_documents', ['expires_at' => $date !== '' ? $date : null, 'reminded_at' => null], ['id' => $docId]);
        $this->refreshDocs((int) $doc['vendor_id']);
        return null;
    }

    /** Satıcının yüklediği yeni belge (süresi dolanın yerine); aynı türdeki eski belge "yenilendi" sayılır. */
    public function renewDocument(int $vendorId, string $kind, array $file): ?string
    {
        if (!isset(Vendors::DOCUMENTS[$kind])) {
            return 'Belge türünü seçin.';
        }
        $vendors = $this->app->container->get('vendors');
        if ($err = $vendors->fileError($file)) {
            return $err;
        }
        $db = $this->app->db();
        $db->query('UPDATE vendor_documents SET replaced = 1 WHERE vendor_id = ? AND kind = ?', [$vendorId, $kind]);
        if (!$vendors->storeDocument($vendorId, $kind, $file)) {
            return 'Belge kaydedilemedi.';
        }
        $this->refreshDocs($vendorId);
        if ($to = setting('mail.admin_to') ?: setting('site.email')) {
            $v = $vendors->find($vendorId);
            $this->app->container->get('vendor.mail')->send((string) $to, 'Satıcı yeni belge yükledi: ' . $v['name'], 'document-renewed', ['v' => $v, 'kind' => $kind]);
        }
        return null;
    }

    /** Geçerli (yenilenmemiş) belgelerden süresi geçen var mı; satıcının kısıt işaretini günceller. */
    public function refreshDocs(int $vendorId): bool
    {
        $db = $this->app->db();
        $expired = (bool) $db->value('SELECT id FROM vendor_documents WHERE vendor_id = ? AND replaced = 0 AND expires_at IS NOT NULL AND expires_at < ?', [$vendorId, date('Y-m-d')]);
        $was = (bool) $db->value('SELECT docs_expired FROM vendors WHERE id = ?', [$vendorId]);
        if ($expired !== $was) {
            $db->update('vendors', ['docs_expired' => $expired ? 1 : 0], ['id' => $vendorId]);
            $this->record($vendorId, 'document', $expired ? 'restricted' : 'cleared', $expired ? 'Süresi geçen belge var; yeni ürün açma kapalı.' : '', 0, '', 0);
        }
        return $expired;
    }

    /** Günlük: 30 gün içinde süresi dolacak belgeler için bir kez hatırlatma, süresi geçenler için kısıt. */
    public function scanDocuments(): int
    {
        $db = $this->app->db();
        $soon = date('Y-m-d', time() + 30 * 86400);
        $n = 0;
        foreach ($db->all('SELECT d.*, v.email, v.name FROM vendor_documents d JOIN vendors v ON v.id = d.vendor_id WHERE d.replaced = 0 AND d.expires_at IS NOT NULL
            AND d.expires_at <= ? AND d.reminded_at IS NULL AND v.status = ?', [$soon, 'approved']) as $d) {
            $this->app->container->get('vendor.mail')->send((string) $d['email'], 'Belgenizin süresi doluyor', 'document-expiring', ['d' => $d]);
            $db->update('vendor_documents', ['reminded_at' => $db->now()], ['id' => $d['id']]);
            $n++;
        }
        foreach (array_column($db->all('SELECT DISTINCT vendor_id FROM vendor_documents WHERE expires_at IS NOT NULL'), 'vendor_id') as $vid) {
            $this->refreshDocs((int) $vid);
        }
        return $n;
    }

    /* ------------------------------------------------------------ marka */

    public function brandRestricted(int $brandId): bool
    {
        return $brandId > 0 && (bool) $this->app->db()->value('SELECT restricted FROM brands WHERE id = ?', [$brandId]);
    }

    public function authorized(int $vendorId, int $brandId): bool
    {
        return (bool) $this->app->db()->value("SELECT id FROM brand_authorizations WHERE vendor_id = ? AND brand_id = ? AND status = 'approved'
            AND (expires_at IS NULL OR expires_at >= ?)", [$vendorId, $brandId, date('Y-m-d')]);
    }

    /** @return list<int> satıcılara kapalı kategoriler (alt kategorileriyle birlikte geçerli) */
    public static function bannedCategories(): array
    {
        $list = json_decode(setting('vendor.banned_categories', '[]'), true);
        return is_array($list) ? array_values(array_unique(array_filter(array_map('intval', $list)))) : [];
    }

    /** Kategori ya da üst kategorilerinden biri satıcılara kapalı mı? */
    public function categoryBanned(int $categoryId): bool
    {
        $banned = self::bannedCategories();
        if (!$banned || $categoryId <= 0) {
            return false;
        }
        foreach ($this->app->container->get('catalog')->categoryPath($categoryId) as $c) {
            if (in_array((int) $c['id'], $banned, true)) {
                return true;
            }
        }
        return false;
    }

    /** @return list<int> kapalı kategoriler ve bütün alt kategorileri */
    public function bannedCategoryTree(): array
    {
        $banned = self::bannedCategories();
        if (!$banned) {
            return [];
        }
        $out = [];
        foreach ($this->app->container->get('catalog')->categories() as $id => $c) {
            if ($this->categoryBanned((int) $id)) {
                $out[] = (int) $id;
            }
        }
        return $out;
    }

    /** Ürün kaydında denetim: kapalı kategori, korumalı markada yetki ve yasaklı kelime. Döndürür: hata ya da null. */
    public function checkProduct(int $vendorId, string $name, string $description, int $brandId, int $categoryId = 0): ?string
    {
        if ($categoryId && $vendorId !== (int) $this->app->container->get('vendors')->platformId() && $this->categoryBanned($categoryId)) {
            return 'Bu kategori Rafımda\'da satıcı satışına kapalı; ürünü bu kategoride listeleyemezsiniz.';
        }
        if ($hit = self::bannedHit($name . ' ' . $description)) {
            return '"' . $hit . '" ifadesi Rafımda\'da satışa uygun değil; ürün adından ve açıklamasından çıkarın.';
        }
        if ($brandId && $this->brandRestricted($brandId) && !$this->authorized($vendorId, $brandId)) {
            return 'Bu marka korumalıdır; satmak için Marka yetkileri sayfasından yetki belgesi yükleyin.';
        }
        return null;
    }

    public function requestBrand(int $vendorId, string $brandName, string $role, array $file, string $note, string $expires): ?string
    {
        $brandName = trim(strip_tags($brandName));
        if (mb_strlen($brandName) < 2) {
            return 'Marka adını yazın.';
        }
        if ($expires !== '' && !Finance::date($expires)) {
            return 'Belge geçerlilik tarihini YYYY-AA-GG biçiminde girin.';
        }
        $vendors = $this->app->container->get('vendors');
        if ($err = $vendors->fileError($file)) {
            return $err;
        }
        $db = $this->app->db();
        $slug = slugify($brandName);
        $brandId = (int) $db->value('SELECT id FROM brands WHERE slug = ?', [$slug]);
        if (!$brandId) {
            $brandId = $db->insert('brands', ['name' => mb_substr($brandName, 0, 120), 'slug' => $slug, 'description' => '', 'active' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        }
        if ($db->value("SELECT id FROM brand_authorizations WHERE vendor_id = ? AND brand_id = ? AND status = 'pending'", [$vendorId, $brandId])) {
            return 'Bu marka için incelenen bir başvurunuz var.';
        }
        $stored = $vendors->storePrivate($file, 'brand-docs');
        if (!$stored) {
            return 'Belge kaydedilemedi.';
        }
        $now = $db->now();
        $db->insert('brand_authorizations', ['vendor_id' => $vendorId, 'brand_id' => $brandId, 'role' => $role === 'owner' ? 'owner' : 'authorized', 'status' => 'pending',
            'document_path' => $stored['path'], 'document_mime' => $stored['mime'], 'expires_at' => $expires !== '' ? $expires : null, 'note' => mb_substr(trim(strip_tags($note)), 0, 1000),
            'reason' => '', 'decided_by' => 0, 'created_at' => $now, 'updated_at' => $now]);
        return null;
    }

    public function decideBrand(int $id, bool $approve, string $reason, int $userId, bool $restrictBrand = false): ?string
    {
        $db = $this->app->db();
        $a = $db->first('SELECT ba.*, b.name AS brand_name, v.email, v.name AS vendor_name FROM brand_authorizations ba JOIN brands b ON b.id = ba.brand_id
            JOIN vendors v ON v.id = ba.vendor_id WHERE ba.id = ?', [$id]);
        if (!$a || $a['status'] !== 'pending') {
            return 'Başvuru bulunamadı.';
        }
        if (!$approve && trim($reason) === '') {
            return 'Ret sebebini yazın; satıcıya gönderilir.';
        }
        $db->update('brand_authorizations', ['status' => $approve ? 'approved' : 'rejected', 'reason' => mb_substr(trim($reason), 0, 2000), 'decided_by' => $userId,
            'decided_at' => $db->now(), 'updated_at' => $db->now()], ['id' => $id]);
        if ($approve && $restrictBrand) {
            $db->update('brands', ['restricted' => 1], ['id' => $a['brand_id']]);
        }
        $this->record((int) $a['vendor_id'], 'brand', $approve ? 'approved' : 'rejected', $reason, 0, 'brand:' . $a['brand_id'], $userId);
        $this->app->container->get('vendor.mail')->send((string) $a['email'], 'Marka yetki başvurunuz: ' . $a['brand_name'], 'brand-result',
            ['a' => $a, 'approved' => $approve, 'reason' => $reason]);
        return null;
    }
}
