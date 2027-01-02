<?php
declare(strict_types=1);

namespace Sp\Modules\Catalog;

use Sp\Core\App;

/**
 * Ürünleri kategoriye göre ya da hepsini, fotoğrafları ve ayrıntılarıyla kalıcı siler (Yakup, 2 Ocak 2027).
 *
 * Silinen: ürün, kategori bağları, görseller (başka yerde kullanılmıyorsa dosyalarıyla), seçenek ve varyantlar, özellik değerleri,
 * yorumlar (fotoğraflarıyla), sorular, favoriler, sepetler, listeler, fiyat alarmları, fırsatlar, paket içerikleri, pazaryeri ilanları.
 * Kalan: siparişler ve sipariş kalemleri (satıcı faturası ve hakediş bunlara bağlı), şikâyet ve itiraz kayıtları, ziyaret istatistikleri.
 * Aktarımla gelmiş ürünlerin bağlantısı "blocked" olur: aktarım bu ürünleri bir daha eklemez ("Bir daha getirmesin").
 */
final class ProductPurge
{
    /** ürün kimliğiyle temizlenen tablolar (yoksa atlanır) */
    private const CHILD_TABLES = ['bundle_items', 'cart_items', 'collection_products', 'customer_list_items', 'deals', 'favorites', 'mp_listings',
        'product_alerts', 'product_attribute_values', 'product_export', 'product_fields', 'review_summaries', 'review_summary_votes', 'vendor_alerts'];

    /** @var array<string, bool> */
    private array $exists = [];

    public function __construct(private App $app)
    {
    }

    /**
     * Silinecek ürünlerin koşulu. $categoryIds boşsa bütün ürünler.
     * @param list<int> $categoryIds
     * @return array{0: string, 1: list<int>}
     */
    public function where(array $categoryIds): array
    {
        if (!$categoryIds) {
            return ['1 = 1', []];
        }
        $cat = $this->app->container->get('catalog');
        $ids = [];
        foreach ($categoryIds as $c) {
            foreach ($cat->descendantIds((int) $c) as $d) {
                $ids[(int) $d] = true;
            }
            $ids[(int) $c] = true;
        }
        $in = implode(',', array_map('intval', array_keys($ids)));
        return ["(p.category_id IN ($in) OR p.id IN (SELECT product_id FROM product_categories WHERE category_id IN ($in)))", []];
    }

    /** @param list<int> $categoryIds */
    public function count(array $categoryIds): int
    {
        [$w, $b] = $this->where($categoryIds);
        return (int) $this->app->db()->value("SELECT COUNT(*) FROM products p WHERE $w", $b);
    }

    /**
     * Silinecekler satıcıya göre (önizleme).
     * @param list<int> $categoryIds
     * @return list<array{name: string, n: int}>
     */
    public function byVendor(array $categoryIds): array
    {
        [$w, $b] = $this->where($categoryIds);
        if (!$this->has('vendors')) {   // pazaryeri modülü yoksa ürünlerin satıcı sütunu da yok
            $n = $this->count($categoryIds);
            return $n ? [['name' => 'Rafımda (satıcısız)', 'n' => $n]] : [];
        }
        $rows = $this->app->db()->all("SELECT COALESCE(p.vendor_id, 0) AS vid, COUNT(*) AS n FROM products p WHERE $w GROUP BY COALESCE(p.vendor_id, 0) ORDER BY n DESC", $b);
        $out = [];
        foreach ($rows as $r) {
            $name = (int) $r['vid'] && $this->has('vendors') ? (string) $this->app->db()->value('SELECT name FROM vendors WHERE id = ?', [(int) $r['vid']]) : '';
            $out[] = ['name' => $name !== '' ? $name : 'Rafımda (satıcısız)', 'n' => (int) $r['n']];
        }
        return $out;
    }

    /** @param list<int> $categoryIds @return list<string> */
    public function sample(array $categoryIds, int $n = 5): array
    {
        [$w, $b] = $this->where($categoryIds);
        return array_map('strval', array_column($this->app->db()->all("SELECT p.name FROM products p WHERE $w ORDER BY p.id LIMIT " . max(1, $n), $b), 'name'));
    }

    /**
     * Bir tur siler: en çok $limit ürün ya da $seconds saniye (paylaşımlı sunucuda istek süresi sınırına takılmasın).
     * @param list<int> $categoryIds
     * @return array{deleted: int, remaining: int}
     */
    public function step(array $categoryIds, int $limit = 200, float $seconds = 15.0): array
    {
        [$w, $b] = $this->where($categoryIds);
        $ids = array_map('intval', array_column($this->app->db()->all("SELECT p.id FROM products p WHERE $w ORDER BY p.id LIMIT " . max(1, $limit), $b), 'id'));
        $start = microtime(true);
        $done = 0;
        foreach ($ids as $id) {
            $this->purge($id);
            $done++;
            if (microtime(true) - $start > $seconds) {
                break;
            }
        }
        $this->app->container->get('catalog')->flush();
        return ['deleted' => $done, 'remaining' => $this->count($categoryIds)];
    }

    public function purge(int $id): void
    {
        $db = $this->app->db();
        if (!$db->value('SELECT id FROM products WHERE id = ?', [$id])) {
            return;
        }
        $media = array_map('intval', array_column($db->all('SELECT media_id FROM product_images WHERE product_id = ?', [$id]), 'media_id'));
        $media = array_merge($media, array_map('intval', array_column($db->all('SELECT image_id FROM product_variants WHERE product_id = ? AND image_id > 0', [$id]), 'image_id')));
        $paths = [];
        if ($this->has('product_reviews')) {
            foreach ($db->all('SELECT id, photos FROM product_reviews WHERE product_id = ?', [$id]) as $rv) {
                foreach ((array) json_decode((string) ($rv['photos'] ?? ''), true) as $ph) {
                    $paths[] = (string) $ph;
                }
                foreach (['review_votes', 'review_reports'] as $t) {
                    if ($this->has($t)) {
                        $db->delete($t, ['review_id' => (int) $rv['id']]);
                    }
                }
            }
            $db->delete('product_reviews', ['product_id' => $id]);
        }
        if ($this->has('product_questions')) {
            if ($this->has('question_reports')) {
                $db->query('DELETE FROM question_reports WHERE question_id IN (SELECT id FROM product_questions WHERE product_id = ?)', [$id]);
            }
            $db->delete('product_questions', ['product_id' => $id]);
        }
        foreach (self::CHILD_TABLES as $t) {
            if ($this->has($t)) {
                $db->delete($t, ['product_id' => $id]);
            }
        }
        if ($this->has('import_links')) {
            $db->query('UPDATE import_links SET blocked = 1, product_id = 0, hash = ? WHERE product_id = ?', ['', $id]);
        }
        $this->app->container->get('catalog')->delete($id, true);
        // görsel dosyaları: başka ürün, kategori, slider vb. kullanmıyorsa silinir
        $ms = $this->app->container->get('media');
        foreach (array_unique(array_filter($media)) as $mid) {
            if ((int) $this->app->events()->filter('media.usage', 0, ['id' => $mid]) === 0) {
                $ms->delete($mid);
            }
        }
        foreach (array_unique(array_filter($paths)) as $path) {
            $mid = (int) $db->value('SELECT id FROM media WHERE path = ?', [ltrim(preg_replace('~^https?://[^/]+/~', '', $path) ?? $path, '/')]);
            if ($mid && (int) $this->app->events()->filter('media.usage', 0, ['id' => $mid]) === 0) {
                $ms->delete($mid);
            }
        }
    }

    private function has(string $table): bool
    {
        return $this->exists[$table] ??= $this->app->db()->tableExists($table);
    }
}
