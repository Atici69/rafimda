<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;

/**
 * Satıcıya sor: ürün sorusu ürünün satıcısına düşer, satıcı panelden cevaplar.
 * Cevapta telefon, e-posta ya da bağlantı paylaşılamaz (alışverişin Rafımda dışına taşınmaması için).
 */
final class SellerQuestions
{
    public function __construct(private App $app)
    {
    }

    /** Ürün sorusu gelince: satıcıyı soruya yaz, Rafımda dışı satıcıya e-posta gönder. */
    public function onAsked(int $questionId, int $productId): void
    {
        $db = $this->app->db();
        $vid = (int) $db->value('SELECT vendor_id FROM products WHERE id = ?', [$productId]);
        $db->update('product_questions', ['vendor_id' => $vid], ['id' => $questionId]);
        $v = $vid ? $this->app->container->get('vendors')->find($vid) : null;
        if (!$v || $v['is_platform']) {
            return;
        }
        $q = $db->first('SELECT q.question, p.name FROM product_questions q JOIN products p ON p.id = q.product_id WHERE q.id = ?', [$questionId]);
        $this->app->container->get('vendor.mail')->send((string) $v['email'], 'Yeni ürün sorusu: ' . $q['name'], 'question-new',
            ['product' => $q['name'], 'question' => $q['question']]);
    }

    /** Soru Rafımda'nın kendi ürünü için mi (yönetime e-posta yalnızca o zaman gider)? */
    public function isPlatformProduct(int $productId): bool
    {
        $vid = (int) $this->app->db()->value('SELECT vendor_id FROM products WHERE id = ?', [$productId]);
        return $vid === 0 || $vid === $this->app->container->get('vendors')->platformId();
    }

    /** @return array{rows: list<array<string, mixed>>, waiting: int} */
    public function forVendor(int $vendorId, string $filter = 'new'): array
    {
        $db = $this->app->db();
        $where = $filter === 'answered' ? "q.status = 'answered'" : ($filter === 'all' ? "q.status NOT IN ('hidden', 'reported')" : "q.status = 'new'");
        $rows = $db->all("SELECT q.id, q.question, q.answer, q.status, q.created_at, q.answered_at, p.name AS product_name, p.slug
            FROM product_questions q JOIN products p ON p.id = q.product_id WHERE q.vendor_id = ? AND $where ORDER BY q.created_at DESC LIMIT 200", [$vendorId]);
        return ['rows' => $rows, 'waiting' => (int) $db->value("SELECT COUNT(*) FROM product_questions WHERE vendor_id = ? AND status = 'new'", [$vendorId])];
    }

    public function answer(int $vendorId, int $questionId, string $answer): ?string
    {
        $db = $this->app->db();
        $q = $db->first('SELECT id, vendor_id, status FROM product_questions WHERE id = ?', [$questionId]);
        if (!$q || (int) $q['vendor_id'] !== $vendorId || $q['status'] === 'hidden') {
            return 'Soru bulunamadı.';
        }
        $answer = trim(strip_tags($answer));
        if (mb_strlen($answer) < 2 || mb_strlen($answer) > 2000) {
            return 'Cevap 2 ile 2000 karakter arasında olmalı.';
        }
        if ($why = self::contactInfo($answer)) {
            return $why;
        }
        $this->app->container->get('growth')->answer($questionId, $answer, true, true);
        $db->update('product_questions', ['answered_by' => 'seller'], ['id' => $questionId]);
        return null;
    }

    /** Metinde telefon, e-posta ya da bağlantı varsa sebebini döndürür. */
    public static function contactInfo(string $text): ?string
    {
        if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/iu', $text)) {
            return 'Cevapta e-posta adresi paylaşılamaz.';
        }
        if (preg_match('~(https?://|www\.)|\b[a-z0-9\-]+\.(com|net|org|com\.tr|tr|shop|store|xyz|info)\b~iu', $text)) {
            return 'Cevapta internet adresi paylaşılamaz.';
        }
        $joined = (string) preg_replace('/(?<=\d)[\s.\-()]+(?=\d)/', '', $text);   // "0532 111 22 33" → "05321112233"
        if (preg_match('/(?<!\d)(\+?90|0)?[2-5]\d{9}(?!\d)/', $joined)) {
            return 'Cevapta telefon numarası paylaşılamaz.';
        }
        return null;
    }
}
