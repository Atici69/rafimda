<?php
declare(strict_types=1);

namespace Sp\Modules\Marketing;

use Sp\Core\App;

final class Reviews
{
    public const REPORT_REASONS = ['offensive' => 'Hakaret veya uygunsuz dil', 'personal' => 'Kişisel bilgi içeriyor', 'unrelated' => 'Ürünle ilgisi yok',
        'fake' => 'Yanıltıcı veya sahte', 'ad' => 'Reklam veya başka siteye yönlendirme'];
    /** Bu kadar bildirimde yorum yayından kalkar, yönetim yeniden inceler. */
    public const REPORT_LIMIT = 3;

    public function __construct(private App $app)
    {
    }

    /** @return list<array<string, mixed>> */
    public function approved(int $productId, int $limit = 50): array
    {
        return $this->app->db()->all("SELECT * FROM product_reviews WHERE product_id = ? AND status = 'approved' ORDER BY verified DESC, id DESC LIMIT " . (int) $limit, [$productId]);
    }

    /** @return string|null hata */
    public function add(int $productId, ?array $customer, array $d, string $ip = '', array $photos = []): ?string
    {
        $rating = (int) ($d['rating'] ?? 0);
        $body = trim(strip_tags((string) ($d['body'] ?? '')));
        $name = trim(strip_tags((string) ($d['name'] ?? ($customer['name'] ?? ''))));
        if ($rating < 1 || $rating > 5) {
            return 'Lütfen 1 ile 5 arasında puan verin.';
        }
        if (mb_strlen($body) < 10) {
            return 'Yorumunuz en az 10 karakter olmalı.';
        }
        if (!$customer && setting('marketing.reviews_guest', '0') !== '1') {
            return 'Yorum yazmak için giriş yapın.';
        }
        $db = $this->app->db();
        if ($customer && $db->value('SELECT id FROM product_reviews WHERE product_id = ? AND customer_id = ?', [$productId, (int) $customer['id']])) {
            return 'Bu ürüne daha önce yorum yazdınız.';
        }
        $verified = $customer ? (bool) $db->value("SELECT oi.id FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE oi.product_id = ? AND o.customer_id = ?
            AND o.payment_status = 'paid' AND o.status NOT IN ('cancelled', 'refunded') LIMIT 1", [$productId, (int) $customer['id']]) : false;
        if (!$verified && setting('marketing.reviews_verified_only', '1') === '1') {
            return 'Bu ürünü değerlendirebilmek için satın almış ve ödemesini yapmış olmanız gerekir.';
        }
        $stored = [];
        $files = array_values(array_filter($photos, fn($f) => is_array($f) && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE));
        if (count($files) > 3) {
            return 'En çok 3 fotoğraf ekleyebilirsiniz.';
        }
        foreach ($files as $f) {
            if ((int) ($f['size'] ?? 0) > 5 * 1024 * 1024) {
                return 'Her fotoğraf en çok 5 MB olabilir.';
            }
            try {
                $m = $this->app->container->get('media')->storeUpload($f, 0, 'Müşteri fotoğrafı');
                $stored[] = (string) $m['path'];
            } catch (\Throwable $e) {
                return 'Fotoğraf yüklenemedi: ' . $e->getMessage();
            }
        }
        // fotoğraflı yorum her zaman onaydan geçer
        $auto = setting('marketing.reviews_auto_approve', '0') === '1' && $verified && !$stored;
        $now = $db->now();
        $db->insert('product_reviews', ['product_id' => $productId, 'customer_id' => (int) ($customer['id'] ?? 0), 'name' => mb_substr($name !== '' ? $name : 'Müşteri', 0, 120),
            'rating' => $rating, 'title' => mb_substr(trim(strip_tags((string) ($d['title'] ?? ''))), 0, 150), 'body' => mb_substr($body, 0, 3000),
            'status' => $auto ? 'approved' : 'pending', 'verified' => $verified ? 1 : 0, 'reply' => '', 'ip' => mb_substr($ip, 0, 45),
            'photos' => json_encode($stored), 'reports' => 0, 'created_at' => $now, 'updated_at' => $now]);
        if ($auto) {
            $this->refresh($productId);
        }
        return null;
    }

    public function setStatus(int $id, string $status, string $reply = ''): void
    {
        $db = $this->app->db();
        $r = $db->first('SELECT * FROM product_reviews WHERE id = ?', [$id]);
        if (!$r || !in_array($status, ['approved', 'rejected', 'pending'], true)) {
            return;
        }
        $db->update('product_reviews', ['status' => $status, 'reply' => mb_substr(trim($reply), 0, 2000), 'updated_at' => $db->now()], ['id' => $id]);
        $this->refresh((int) $r['product_id']);
    }

    /** Ürünün yıldız ortalaması ve yorum sayısı */
    public function refresh(int $productId): void
    {
        $db = $this->app->db();
        $row = $db->first("SELECT COUNT(*) AS n, COALESCE(AVG(rating), 0) AS avg FROM product_reviews WHERE product_id = ? AND status = 'approved'", [$productId]);
        $db->query('UPDATE products SET review_count = ?, rating = ? WHERE id = ?', [(int) $row['n'], round((float) $row['avg'], 2), $productId]);
        $this->app->container->get('catalog')->flush();
    }

    /** @return array<int, int> yıldız → yayındaki yorum adedi (5'ten 1'e) */
    public function distribution(int $productId): array
    {
        $out = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        foreach ($this->app->db()->all("SELECT rating, COUNT(*) AS n FROM product_reviews WHERE product_id = ? AND status = 'approved' GROUP BY rating", [$productId]) as $r) {
            if (isset($out[(int) $r['rating']])) {
                $out[(int) $r['rating']] = (int) $r['n'];
            }
        }
        return $out;
    }

    /** Yorumu bildir: aynı kişi bir kez; sınıra ulaşınca yorum yayından kalkar ve yönetim yeniden inceler. */
    public function report(int $reviewId, string $reporter, string $reason): ?string
    {
        if (!isset(self::REPORT_REASONS[$reason])) {
            return 'Bildirme sebebini seçin.';
        }
        $db = $this->app->db();
        $rv = $db->first("SELECT id, product_id FROM product_reviews WHERE id = ? AND status = 'approved'", [$reviewId]);
        if (!$rv) {
            return 'Yorum bulunamadı.';
        }
        try {
            $db->insert('review_reports', ['review_id' => $reviewId, 'reporter' => mb_substr($reporter, 0, 64), 'reason' => $reason, 'created_at' => $db->now()]);
        } catch (\Throwable) {
            return null;   // aynı kişinin ikinci bildirimi sayılmaz
        }
        $n = (int) $db->value('SELECT COUNT(*) FROM review_reports WHERE review_id = ?', [$reviewId]);
        $db->update('product_reviews', ['reports' => $n, 'updated_at' => $db->now()], ['id' => $reviewId]);
        if ($n >= self::REPORT_LIMIT) {
            $db->update('product_reviews', ['status' => 'pending'], ['id' => $reviewId]);
            $this->refresh((int) $rv['product_id']);
        }
        return null;
    }

    /** @return list<string> yorumun fotoğraf yolları */
    public static function photos(array $rv): array
    {
        $list = json_decode((string) ($rv['photos'] ?? ''), true);
        return is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
    }
}
