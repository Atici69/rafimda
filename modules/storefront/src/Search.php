<?php
declare(strict_types=1);

namespace Sp\Modules\Storefront;

use Sp\Core\App;

/**
 * Arama yardımcıları: Türkçe karakter ve yazım hatası toleransı ("kulaklik" → "kulaklık", "telfon" → "telefon"),
 * arama terimi kaydı ve popüler aramalar. Terim kaydı kişisel veri tutmaz: kim aradı bilinmez, e-posta ya da
 * telefon numarasına benzeyen aramalar hiç kaydedilmez.
 */
final class Search
{
    public function __construct(private App $app)
    {
    }

    /** Küçük harf ve Türkçe karakterler sadeleştirilmiş hali: "Kulaklık Çelik" → "kulaklik celik". */
    public static function fold(string $s): string
    {
        return strtr(tr_lower(trim($s)), ['ı' => 'i', 'ş' => 's', 'ğ' => 'g', 'ü' => 'u', 'ö' => 'o', 'ç' => 'c', 'â' => 'a', 'î' => 'i', 'û' => 'u']);
    }

    /**
     * Vitrindeki ürün, marka ve kategori adlarındaki kelimeler: sadeleştirilmiş kelime => [kelime => geçme sayısı].
     * @return array<string, array<string, int>>
     */
    public function vocabulary(): array
    {
        return $this->app->cache()->remember('catalog.search_vocab', 3600, function (): array {
            $db = $this->app->db();
            [$where, $params] = $this->app->events()->filter('catalog.query_conditions', [['p.active = 1'], []], ['active' => true]);
            $names = array_column($db->all('SELECT p.name FROM products p WHERE ' . implode(' AND ', $where) . ' ORDER BY p.sold_count DESC, p.id DESC LIMIT 5000', $params), 'name');
            $names = array_merge($names, array_column($db->all('SELECT name FROM brands WHERE active = 1'), 'name'),
                array_column($db->all('SELECT name FROM categories WHERE active = 1'), 'name'));
            $vocab = [];
            foreach ($names as $n) {
                foreach (preg_split('/[^\pL\pN]+/u', tr_lower((string) $n)) ?: [] as $w) {
                    if (mb_strlen($w) >= 3 && !ctype_digit($w)) {
                        $f = self::fold($w);
                        $vocab[$f][$w] = ($vocab[$f][$w] ?? 0) + 1;
                    }
                }
            }
            return $vocab;
        });
    }

    /** Düzeltilmiş arama (değişiklik yoksa ya da benzer kelime bulunmazsa null). */
    public function correct(string $q): ?string
    {
        $terms = array_values(array_filter(preg_split('/\s+/u', tr_lower(trim($q))) ?: []));
        if (!$terms || count($terms) > 6) {
            return null;
        }
        $vocab = $this->vocabulary();
        $changed = false;
        $out = [];
        foreach ($terms as $t) {
            $f = self::fold($t);
            $len = mb_strlen($f);
            if ($len < 4 || isset($vocab[$f][$t])) {
                $out[] = $t;
                continue;
            }
            $best = null;
            $bestKey = null;
            if (isset($vocab[$f])) {
                $best = $vocab[$f];   // yalnızca Türkçe karakter farkı
            } else {
                $max = $len <= 5 ? 1 : 2;
                $bestScore = null;
                foreach ($vocab as $key => $words) {
                    if (abs(strlen($key) - strlen($f)) > $max || $key[0] !== $f[0] && $max === 1) {
                        continue;
                    }
                    $d = self::distance($f, (string) $key);
                    if ($d > $max) {
                        continue;
                    }
                    $score = [$d, -array_sum($words)];
                    if ($bestScore === null || $score < $bestScore) {
                        [$bestScore, $bestKey] = [$score, $key];
                    }
                }
                $best = $bestKey !== null ? $vocab[$bestKey] : null;
            }
            if ($best === null) {
                $out[] = $t;
                continue;
            }
            arsort($best);
            $word = (string) array_key_first($best);
            $out[] = $word;
            $changed = $changed || $word !== $t;
        }
        return $changed ? implode(' ', $out) : null;
    }

    /** Harf ekleme, silme, değiştirme ve yan yana iki harfin yer değiştirmesi bir adım sayılır. */
    public static function distance(string $a, string $b): int
    {
        $la = strlen($a);
        $lb = strlen($b);
        $d = [];
        for ($i = 0; $i <= $la; $i++) {
            $d[$i][0] = $i;
        }
        for ($j = 0; $j <= $lb; $j++) {
            $d[0][$j] = $j;
        }
        for ($i = 1; $i <= $la; $i++) {
            for ($j = 1; $j <= $lb; $j++) {
                $cost = $a[$i - 1] === $b[$j - 1] ? 0 : 1;
                $d[$i][$j] = min($d[$i - 1][$j] + 1, $d[$i][$j - 1] + 1, $d[$i - 1][$j - 1] + $cost);
                if ($i > 1 && $j > 1 && $a[$i - 1] === $b[$j - 2] && $a[$i - 2] === $b[$j - 1]) {
                    $d[$i][$j] = min($d[$i][$j], $d[$i - 2][$j - 2] + 1);
                }
            }
        }
        return $d[$la][$lb];
    }

    /** Kaydedilecek terim; kişisel veriye benzeyenler için null. */
    public static function normalize(string $q): ?string
    {
        $t = trim((string) preg_replace('/\s+/u', ' ', tr_lower($q)));
        if (mb_strlen($t) < 2 || mb_strlen($t) > 100 || str_contains($t, '@') || preg_match_all('/\d/', $t) >= 7) {
            return null;
        }
        return $t;
    }

    public function log(string $q, int $results): void
    {
        $t = self::normalize($q);
        $db = $this->app->db();
        if ($t === null || !$db->tableExists('search_terms')) {
            return;
        }
        $id = (int) $db->value('SELECT id FROM search_terms WHERE term = ?', [$t]);
        if ($id) {
            $db->query('UPDATE search_terms SET hits = hits + 1, results = ?, last_at = ? WHERE id = ?', [$results, $db->now(), $id]);
        } else {
            $db->insert('search_terms', ['term' => $t, 'hits' => 1, 'results' => $results, 'hidden' => 0, 'first_at' => $db->now(), 'last_at' => $db->now()]);
        }
    }

    /** Son 30 günde en az iki kez aranan, sonucu olan ve gizlenmemiş terimler. @return list<string> */
    public function popular(int $limit = 8): array
    {
        $db = $this->app->db();
        if (!$db->tableExists('search_terms')) {
            return [];
        }
        return array_column($db->all('SELECT term FROM search_terms WHERE hidden = 0 AND results > 0 AND hits >= 2 AND last_at >= ? ORDER BY hits DESC, term LIMIT ' . max(1, $limit),
            [date('Y-m-d H:i:s', time() - 30 * 86400)]), 'term');
    }
}
