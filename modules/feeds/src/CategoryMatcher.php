<?php
declare(strict_types=1);

namespace Sp\Modules\Feeds;

use Sp\Core\App;

/**
 * Satıcının kategori adını Rafımda'nın en alt kategorilerinden biriyle eşleştirir. Sıra:
 *   1. bu satıcının daha önce elle seçtiği eşleşme, 2. en az iki farklı satıcının aynı seçtiği eşleşme,
 *   3. ad benzerliği (Türkçe ekler atılır; üst kategori ve kadın/erkek/çocuk ayrımı gözetilir).
 * 4 seviyeli ağaçta satıcı çoğu zaman üçüncü seviyeyi yazar ("Elbise"): bu düzey de eşleşir, alt tür ("Abiye Elbise") ürün adından bulunur (refine).
 * Emin değilse seçmez, öneri verir: yanlış kategoriye düşen ürün, eşleşmeyi bekleyen üründen kötüdür.
 */
final class CategoryMatcher
{
    private const GENDER = ['kadin' => 'kadin', 'bayan' => 'kadin', 'erkek' => 'erkek', 'bay' => 'erkek', 'cocuk' => 'cocuk', 'kiz' => 'cocuk', 'bebek' => 'cocuk'];
    private const SAME = ['tshirt' => 'tisort', 'jean' => 'kot', 'laptop' => 'dizustu', 'notebook' => 'dizustu', 'tv' => 'televizyon', 'sweat' => 'sweatshirt', 'sneakers' => 'sneaker',
        'powerbank' => 'power', 'kulaklig' => 'kulaklik', 'parfum' => 'parfum'];
    private const STOP = ['ve', 'ile', 'diger', 'urun', 'unisex', 'tum', 'genel', 'icin', 'the', 'and'];

    /** @var array<int, array{id: int, label: string, name: list<string>, path: list<string>, gender: list<string>, leaf: bool, up: list<int>}>|null */
    private ?array $leaves = null;

    public function __construct(private App $app)
    {
    }

    public static function key(array $path): string
    {
        return mb_substr(implode('>', array_map(fn($p) => slugify((string) $p, '-'), $path)), 0, 190);
    }

    /** @return list<string> */
    public static function tokens(string $s): array
    {
        $out = [];
        $slug = str_replace(['t-shirt', 'power-bank'], ['tshirt', 'powerbank'], slugify($s, ''));
        foreach (explode('-', $slug) as $t) {
            if ($t === '' || in_array($t, self::STOP, true)) {
                continue;
            }
            $t = self::SAME[$t] ?? $t;
            if (isset(self::GENDER[$t]) || strlen($t) <= 3) {
                $out[] = $t;
                continue;
            }
            $t = (string) preg_replace('/(lar|ler)(i|in|inin)?$/', '', $t);
            if (strlen($t) > 4) {
                $t = (string) preg_replace('/(?<=[aeiou])s[iu]$/', '', $t);
            }
            if (strlen($t) > 4) {
                $t = (string) preg_replace('/[iu]$/', '', $t);
            }
            if (strlen($t) > 4) {
                $t = (string) preg_replace('/g$/', 'k', $t);
            }
            $out[] = self::SAME[$t] ?? $t;
        }
        return array_values(array_unique($out));
    }

    /** @param list<string> $tokens @return array{0: list<string>, 1: list<string>} [cinsiyetsiz sözcükler, cinsiyetler] */
    private static function split(array $tokens): array
    {
        $words = $genders = [];
        foreach ($tokens as $t) {
            isset(self::GENDER[$t]) ? $genders[] = self::GENDER[$t] : $words[] = $t;
        }
        return [$words, array_values(array_unique($genders))];
    }

    private function leaves(): array
    {
        if ($this->leaves !== null) {
            return $this->leaves;
        }
        $catalog = $this->app->container->get('catalog');
        $this->leaves = [];
        foreach ($catalog->categories() as $c) {
            if (!$c['active']) {
                continue;
            }
            $chain = $catalog->categoryPath((int) $c['id']);
            if ($c['children'] && count($chain) < 3) {
                continue;     // "Kadın > Giyim" ürün için fazla genel
            }
            $names = array_map(fn($x) => (string) $x['name'], $chain);
            [$path, $gender] = self::split(self::tokens(implode(' ', array_slice($names, 0, -1))));
            [$name, $g2] = self::split(self::tokens((string) end($names)));
            $this->leaves[(int) $c['id']] = ['id' => (int) $c['id'], 'label' => implode(' > ', $names), 'name' => $name ?: self::tokens((string) end($names)),
                'path' => $path, 'gender' => array_values(array_unique(array_merge($gender, $g2))),
                'leaf' => !$c['children'], 'up' => array_map(fn($x) => (int) $x['id'], array_slice($chain, 0, -1))];
        }
        return $this->leaves;
    }

    /**
     * Adı ya da yolunun sonu bu olan kategori: "Elbise" ya da "Kadın > Giyim > Elbise".
     * Birden çok uyarsa en alttaki (ürün konabilen) seçilir, o da birden çoksa ilki. 0: yok
     */
    /** @var array<string, int> */
    private array $byNameCache = [];

    public function byName(string $name): int
    {
        return $this->byNameCache[$name] ??= $this->findByName($name);
    }

    private function findByName(string $name): int
    {
        $want = array_map(fn($x) => mb_strtolower(trim($x)), explode('>', $name));
        $found = 0;
        foreach ($this->leaves() as $id => $l) {
            $parts = array_map(fn($x) => mb_strtolower(trim($x)), explode(' > ', $l['label']));
            if (array_slice($parts, -count($want)) === $want && ($found === 0 || ($l['leaf'] && !$this->leaves()[$found]['leaf']))) {
                $found = $id;
            }
        }
        return $found;
    }

    public function isLeaf(int $id): bool
    {
        return !empty($this->leaves()[$id]['leaf']);
    }

    /** @return array<int, string> seçilebilen kategoriler (en alt düzey ve onun bir üstü): id => tam yol */
    public function labels(): array
    {
        return array_column($this->leaves(), 'label', 'id');
    }

    public function usable(int $id): bool
    {
        return isset($this->leaves()[$id]);
    }

    /**
     * Eşleşen kategorinin alt türleri varsa ürün adına uyanı seçer: "Elbise" + "Uzun Abiye Elbise" → "Abiye Elbise".
     * Tek bir alt tür uymuyorsa ürün eşleşen kategoride kalır; yanlış türe konmaz.
     */
    public function refine(int $id, string $name): int
    {
        $node = $this->leaves()[$id] ?? null;
        if (!$node || $node['leaf']) {
            return $id;
        }
        $words = self::tokens($name);
        $best = [];
        foreach ($this->leaves() as $lid => $l) {
            if (!$l['leaf'] || !in_array($id, $l['up'], true)) {
                continue;
            }
            $extra = array_diff($l['name'], $node['name']);       // alt türü ayırt eden sözcükler
            if ($extra && !array_diff($extra, $words)) {
                $best[$lid] = count($extra);
            }
        }
        arsort($best);
        $ids = array_keys($best);
        return $ids && (count($ids) === 1 || $best[$ids[0]] > $best[$ids[1]]) ? $ids[0] : $id;
    }

    /**
     * @param list<string> $path kaynak kategori yolu @param list<string> $names bu kategorideki birkaç ürün adı (kadın/erkek ayrımı için)
     * @return array{id: int, how: string, suggest: list<int>} id 0: emin değil. how: memory | auto
     */
    public function match(array $path, int $vendorId, array $names = []): array
    {
        $key = self::key($path);
        $db = $this->app->db();
        $own = (int) $db->value('SELECT category_id FROM feed_category_memory WHERE path_key = ? AND vendor_id = ?', [$key, $vendorId]);
        if ($own && $this->usable($own)) {
            return ['id' => $own, 'how' => 'memory', 'suggest' => []];
        }
        $agreed = $db->all('SELECT category_id, COUNT(*) AS n FROM feed_category_memory WHERE path_key = ? GROUP BY category_id ORDER BY n DESC', [$key]);
        if ($agreed && (int) $agreed[0]['n'] >= 2 && (int) $agreed[0]['n'] > (int) ($agreed[1]['n'] ?? 0) && $this->usable((int) $agreed[0]['category_id'])) {
            return ['id' => (int) $agreed[0]['category_id'], 'how' => 'memory', 'suggest' => []];
        }
        [$last, $gLast] = self::split(self::tokens((string) end($path)));
        [$above, $gAbove] = self::split(self::tokens(implode(' ', array_slice($path, 0, -1))));
        $gender = $gLast ?: $gAbove;
        if (!$gender && $names) {
            // ürün adlarının hepsi aynı cinsiyeti söylüyorsa onu kullan
            $sets = array_map(fn($n) => self::split(self::tokens((string) $n))[1], $names);
            $common = array_values(array_intersect(...array_merge($sets, [$sets[0]])));
            $gender = count($common) === 1 ? $common : [];
        }
        if (!$last) {
            return ['id' => 0, 'how' => '', 'suggest' => []];
        }
        $scores = [];
        foreach ($this->leaves() as $id => $l) {
            $hit = count(array_intersect($l['name'], $last));
            if (!$hit) {
                continue;
            }
            $f = 2 * $hit / (count($l['name']) + count($last));
            $ctx = $above ? count(array_intersect($above, array_merge($l['path'], $l['name']))) / count($above) : 0.0;
            $g = 0.0;
            if ($gender) {
                $g = array_intersect($gender, $l['gender']) ? 0.15 : ($l['gender'] ? -0.5 : 0.0);
            }
            $scores[$id] = 0.7 * $f + 0.25 * $ctx + $g + ($f > 0.999 ? 0.05 : 0)
                + ($above && !array_diff($above, $l['path']) && !array_diff($l['path'], $above) ? 0.1 : 0);      // üst kategoriler de birebir aynı
        }
        if (!$scores) {
            return ['id' => 0, 'how' => '', 'suggest' => []];
        }
        arsort($scores);
        $ids = array_keys($scores);
        $exact = count(array_diff($last, $this->leaves()[$ids[0]]['name'])) === 0 && count(array_diff($this->leaves()[$ids[0]]['name'], $last)) === 0;
        // "Kazak/Hırka" gibi iki ayrı kategoriyi birleştiren adlarda hangisi olduğu bilinemez
        $before = count($path) > 1 ? self::split(self::tokens((string) $path[count($path) - 2]))[0] : [];
        $before = array_diff($before, $this->leaves()[$ids[0]]['path']) ? $before : [];      // "Elbise > Abiye Elbise" zaten kendi üst kategorisi
        foreach ($before ? $this->leaves() : [] as $l) {
            if (!array_diff($l['name'], $before) && !array_diff($before, $l['name'])) {
                $exact = false;
                break;
            }
        }
        $clear = count($ids) === 1 || $scores[$ids[0]] - $scores[$ids[1]] >= 0.08;
        return ['id' => $exact && $clear && $scores[$ids[0]] >= 0.7 ? $ids[0] : 0, 'how' => 'auto', 'suggest' => array_slice(array_values(array_filter($ids, fn($i) => $scores[$i] > 0.2)), 0, 3)];
    }

    /** Dosyada kategori yoksa ürün adından bulur: kategori adının bütün sözcükleri üründe geçmeli ve tek bir aday kalmalı. */
    public function fromName(string $name): int
    {
        [$words, $gender] = self::split(self::tokens($name));
        $best = [];
        foreach ($this->leaves() as $id => $l) {
            if (!$l['name'] || array_diff($l['name'], $words) || ($l['gender'] && !array_intersect($l['gender'], $gender))) {
                continue;
            }
            $best[$id] = count($l['name']) * 2 + ($l['gender'] ? 1 : 0) + count(array_intersect($l['path'], $words)) * 0.5;
        }
        arsort($best);
        $ids = array_keys($best);
        return $ids && (count($ids) === 1 || $best[$ids[0]] > $best[$ids[1]]) ? $this->refine($ids[0], $name) : 0;
    }

    public function remember(array $path, int $vendorId, int $categoryId): void
    {
        $db = $this->app->db();
        $key = self::key($path);
        $row = ['category_id' => $categoryId, 'updated_at' => $db->now()];
        if (!$db->update('feed_category_memory', $row, ['path_key' => $key, 'vendor_id' => $vendorId])
            && !$db->value('SELECT id FROM feed_category_memory WHERE path_key = ? AND vendor_id = ?', [$key, $vendorId])) {
            $db->insert('feed_category_memory', $row + ['path_key' => $key, 'vendor_id' => $vendorId]);
        }
    }
}
