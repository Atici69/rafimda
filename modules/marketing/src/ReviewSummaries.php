<?php
declare(strict_types=1);

namespace Sp\Modules\Marketing;

use Sp\Core\App;

/**
 * Yorum özeti: Google Gemini ile, yalnızca yönetimde anahtar girildiyse ve günde bir kez toplu. En az 3 yazılı yorumu olan ve son özetten
 * sonra yorum sayısı değişen ürünler yazılır. Gemini'ye yalnızca ürün adı ile yorumların puanı ve metni gider; müşteri adı, e-posta ya da
 * sipariş bilgisi gitmez. Sınır aşılırsa (429) o gün durur, ertesi gün devam eder. Anahtar kaldırılınca özetler gösterilmez.
 */
final class ReviewSummaries
{
    public const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';
    public const DEFAULT_MODEL = 'gemini-2.5-flash-lite';
    public const MIN_REVIEWS = 3;

    public function __construct(private App $app)
    {
    }

    public function enabled(): bool
    {
        return $this->key() !== '' && setting('marketing.review_summary', '1') === '1';
    }

    private function key(): string
    {
        return trim((string) setting('marketing.gemini_key', ''));
    }

    /** @return array<string, mixed>|null ürün sayfasında gösterilecek özet (özellik kapalıysa null) */
    public function forProduct(int $productId): ?array
    {
        $db = $this->app->db();
        if (!$this->enabled() || !$db->tableExists('review_summaries')) {
            return null;
        }
        $row = $db->first('SELECT * FROM review_summaries WHERE product_id = ?', [$productId]);
        if (!$row || trim((string) $row['summary']) === '') {
            return null;
        }
        $row['lines'] = array_values(array_filter(array_map(fn($l) => trim(ltrim(trim($l), '-•* ')), explode("\n", (string) $row['summary'])), fn($l) => $l !== ''));
        return $row;
    }

    /** Sırası gelen ürünlerin özetini yazar. @return int yazılan özet sayısı */
    public function generateDue(int $limit = 40): int
    {
        if (!$this->enabled()) {
            return 0;
        }
        $db = $this->app->db();
        $due = $db->all("SELECT r.product_id, COUNT(*) AS n, COALESCE(MAX(s.review_count), -1) AS done FROM product_reviews r
            LEFT JOIN review_summaries s ON s.product_id = r.product_id WHERE r.status = 'approved' AND TRIM(r.body) <> '' GROUP BY r.product_id
            HAVING COUNT(*) >= ? ORDER BY COUNT(*) DESC", [self::MIN_REVIEWS]);
        $written = 0;
        foreach ($due as $d) {
            if ((int) $d['done'] === (int) $d['n']) {
                continue;
            }
            if ($written >= $limit) {
                break;
            }
            $res = $this->summarize((int) $d['product_id']);
            if ($res === null) {
                break;   // sınır aşıldı ya da hata: bugünlük dur
            }
            $now = $db->now();
            if ($db->value('SELECT id FROM review_summaries WHERE product_id = ?', [$d['product_id']])) {
                $db->update('review_summaries', ['summary' => $res, 'review_count' => (int) $d['n'], 'generated_at' => $now], ['product_id' => $d['product_id']]);
            } else {
                $db->insert('review_summaries', ['product_id' => (int) $d['product_id'], 'summary' => $res, 'review_count' => (int) $d['n'], 'helpful_yes' => 0, 'helpful_no' => 0, 'generated_at' => $now]);
            }
            $written++;
        }
        return $written;
    }

    /** @return string|null özet (madde başına bir satır) ya da hata halinde null */
    private function summarize(int $productId): ?string
    {
        $db = $this->app->db();
        $name = (string) $db->value('SELECT name FROM products WHERE id = ?', [$productId]);
        $rows = $db->all("SELECT rating, body FROM product_reviews WHERE product_id = ? AND status = 'approved' AND TRIM(body) <> '' ORDER BY helpful_count DESC, id DESC LIMIT 60", [$productId]);
        $lines = [];
        foreach ($rows as $i => $r) {
            $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $r['body'])));
            // e-posta ve telefona benzeyen parçalar gönderilmez
            $text = (string) preg_replace(['/[^\s@]+@[^\s@]+/u', '/(?:\+?\d[\s-]?){9,}/u'], '[gizlendi]', $text);
            $lines[] = ($i + 1) . '. (' . (int) $r['rating'] . '/5) ' . mb_substr($text, 0, 500);
        }
        $prompt = "Aşağıda bir ürün için müşteri yorumları var. Yalnızca bu yorumlarda yazanlara dayanarak Türkçe, tarafsız, en fazla 3 kısa madde yaz. "
            . "Her madde \"- \" ile başlasın. Yorumlarda olmayan bir bilgi ekleme, kişi adı, iletişim bilgisi ya da satıcı adı yazma, tavsiye verme.\n"
            . "Ürün: " . mb_substr($name, 0, 150) . "\nYorumlar:\n" . implode("\n", $lines);
        $model = preg_replace('/[^a-z0-9.\-]/i', '', (string) setting('marketing.gemini_model', self::DEFAULT_MODEL)) ?: self::DEFAULT_MODEL;
        $res = $this->app->http()->postJson(sprintf(self::ENDPOINT, $model), [
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 400],
        ], ['x-goog-api-key' => $this->key()]);
        if ($res['status'] !== 200) {
            $this->app->logger()->warning('Yorum özeti yazılamadı', ['status' => $res['status'], 'product' => $productId]);
            return null;
        }
        $text = (string) ($res['json']['candidates'][0]['content']['parts'][0]['text'] ?? '');
        $out = [];
        foreach (explode("\n", strip_tags($text)) as $l) {
            $l = trim(ltrim(trim($l), '-•*0123456789.) '));
            if ($l !== '') {
                $out[] = '- ' . mb_substr($l, 0, 240);
            }
        }
        return $out ? implode("\n", array_slice($out, 0, 3)) : null;
    }

    /** "Bu özeti faydalı buldunuz mu?" oyu: ziyaretçi başına bir kez. */
    public function vote(int $productId, string $voter, bool $yes): bool
    {
        $db = $this->app->db();
        if (!$db->value('SELECT id FROM review_summaries WHERE product_id = ?', [$productId]) || $db->value('SELECT id FROM review_summary_votes WHERE product_id = ? AND voter = ?', [$productId, $voter])) {
            return false;
        }
        try {
            $db->insert('review_summary_votes', ['product_id' => $productId, 'voter' => $voter, 'created_at' => $db->now()]);
        } catch (\Throwable) {
            return false;
        }
        $col = $yes ? 'helpful_yes' : 'helpful_no';
        $db->query("UPDATE review_summaries SET $col = $col + 1 WHERE product_id = ?", [$productId]);
        return true;
    }
}
