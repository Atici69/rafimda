<?php
declare(strict_types=1);

namespace Sp\Modules\Catalog;

use Sp\Core\App;

/**
 * Kategori özellikleri. Bir kategoriye tanımlanan özellik bütün alt kategorilerine geçer; alt kategori aynı adlı (aynı kısa adlı)
 * özelliği yeniden tanımlarsa alttaki geçerli olur. Her özellik zorunlu, varyant oluşturan ve filtrede görünen diye işaretlenir.
 * Ürünün özellik değerleri ayrı tabloda tutulur (filtre için) ve ürünün teknik özellikler tablosuna da yazılır (ürün sayfasında görünür).
 */
final class Attributes
{
    public const TYPES = ['select' => 'Listeden tek seçim', 'multiselect' => 'Listeden çoklu seçim', 'text' => 'Serbest metin', 'number' => 'Sayı'];

    /** @var array<int, list<array<string, mixed>>> */
    private array $cache = [];

    public function __construct(private App $app)
    {
    }

    private function catalog(): Catalog
    {
        return $this->app->container->get('catalog');
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private static function hydrate(array $row): array
    {
        $row['options'] = array_values(array_filter(array_map('strval', (array) (json_decode((string) $row['options'], true) ?: [])), fn($v) => $v !== ''));
        foreach (['required', 'variant', 'filterable'] as $k) {
            $row[$k] = (bool) $row[$k];
        }
        return $row;
    }

    /**
     * Kategoride geçerli özellikler (üst kategorilerden gelenler dahil), ana kategoriden alta, sıraya göre.
     * @return list<array<string, mixed>>
     */
    public function forCategory(int $categoryId): array
    {
        if ($categoryId <= 0) {
            return [];
        }
        if (isset($this->cache[$categoryId])) {
            return $this->cache[$categoryId];
        }
        $path = array_map(fn($c) => (int) $c['id'], $this->catalog()->categoryPath($categoryId));
        if (!$path) {
            return $this->cache[$categoryId] = [];
        }
        $rows = $this->app->db()->all('SELECT * FROM category_attributes WHERE category_id IN (' . implode(',', $path) . ') ORDER BY sort, id');
        $depth = array_flip($path);
        usort($rows, fn($a, $b) => [$depth[(int) $a['category_id']], (int) $a['sort'], (int) $a['id']] <=> [$depth[(int) $b['category_id']], (int) $b['sort'], (int) $b['id']]);
        $bySlug = [];
        foreach ($rows as $r) {
            $bySlug[$r['slug']] = self::hydrate($r) + ['inherited' => (int) $r['category_id'] !== $categoryId];   // alt kategorideki tanım üsttekini ezer
        }
        $out = array_values($bySlug);
        usort($out, fn($a, $b) => [(int) $a['sort'], (int) $a['id']] <=> [(int) $b['sort'], (int) $b['id']]);
        return $this->cache[$categoryId] = $out;
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $r = $this->app->db()->first('SELECT * FROM category_attributes WHERE id = ?', [$id]);
        return $r ? self::hydrate($r) : null;
    }

    /** @param array<string, mixed> $in @return int|string kayıt id ya da hata */
    public function save(array $in, int $id = 0): int|string
    {
        $db = $this->app->db();
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 120);
        $catId = (int) ($in['category_id'] ?? 0);
        $type = (string) ($in['type'] ?? 'select');
        if ($name === '') {
            return 'Özellik adı zorunlu.';
        }
        if (!isset($this->catalog()->categories()[$catId])) {
            return 'Kategori seçin.';
        }
        if (!isset(self::TYPES[$type])) {
            return 'Özellik türü geçersiz.';
        }
        // her satır bir değer (virgül değerin içinde olabilir: "1,5 L")
        $raw = is_array($in['options'] ?? null) ? $in['options'] : (preg_split('/\R+/u', (string) ($in['options'] ?? '')) ?: []);
        $options = array_values(array_unique(array_filter(array_map(fn($v) => mb_substr(trim((string) $v), 0, 190), $raw), 'strlen')));
        if (in_array($type, ['select', 'multiselect'], true) && !$options) {
            return 'Listeden seçimli özellikte en az bir değer yazın.';
        }
        $slug = slugify($name, 'ozellik');
        if ($db->value('SELECT id FROM category_attributes WHERE category_id = ? AND slug = ? AND id != ?', [$catId, $slug, $id])) {
            return 'Bu kategoride aynı adlı bir özellik zaten var.';
        }
        $row = ['category_id' => $catId, 'name' => $name, 'slug' => $slug, 'type' => $type, 'options' => json_encode($options, JSON_UNESCAPED_UNICODE),
            'unit' => mb_substr(trim((string) ($in['unit'] ?? '')), 0, 20), 'required' => empty($in['required']) ? 0 : 1, 'variant' => empty($in['variant']) ? 0 : 1,
            'filterable' => empty($in['filterable']) ? 0 : 1, 'sort' => (int) ($in['sort'] ?? 0), 'updated_at' => $db->now()];
        if ($id) {
            $db->update('category_attributes', $row, ['id' => $id]);
        } else {
            $id = $db->insert('category_attributes', $row + ['created_at' => $db->now()]);
        }
        $this->cache = [];
        $this->app->events()->dispatch('category.saved', ['id' => $catId]);
        return $id;
    }

    public function delete(int $id): void
    {
        $this->app->db()->delete('product_attribute_values', ['attribute_id' => $id]);
        $this->app->db()->delete('category_attributes', ['id' => $id]);
        $this->cache = [];
    }

    /** Kategorinin alt kategorisi var mı (ürünler yalnızca en alt kategoriye eklenir). */
    public function isLeaf(int $categoryId): bool
    {
        $c = $this->catalog()->categories()[$categoryId] ?? null;
        return $c !== null && !$c['children'];
    }

    /** @return array<int, list<string>> özellik id => değerler */
    public function valuesFor(int $productId): array
    {
        $out = [];
        foreach ($this->app->db()->all('SELECT attribute_id, value FROM product_attribute_values WHERE product_id = ? ORDER BY id', [$productId]) as $r) {
            $out[(int) $r['attribute_id']][] = (string) $r['value'];
        }
        return $out;
    }

    /**
     * Formdan gelen değerleri denetle. @param array<int|string, mixed> $input özellik id => değer (çoklu seçimde dizi)
     * @param list<array{name: string, values: list<string>}> $options ürünün varyant seçenekleri
     * @return array{0: array<int, list<string>>, 1: list<string>} [temiz değerler, hatalar]
     */
    public function validate(int $categoryId, array $input, array $options = []): array
    {
        $clean = [];
        $errors = [];
        // varyant seçenekleri (Renk: Siyah, Beyaz): aynı adlı varyant özelliğinin değerleri bunlardan gelir
        $byName = [];
        foreach ($options as $o) {
            $byName[mb_strtolower(trim((string) ($o['name'] ?? '')))] = array_values((array) ($o['values'] ?? []));
        }
        foreach ($this->forCategory($categoryId) as $a) {
            $id = (int) $a['id'];
            $raw = $input[$id] ?? $input[(string) $id] ?? null;
            if ($a['variant'] && isset($byName[mb_strtolower($a['name'])])) {
                $raw = $byName[mb_strtolower($a['name'])];
                $a['type'] = $a['type'] === 'select' ? 'multiselect' : $a['type'];
            }
            $vals = array_values(array_filter(array_map(fn($v) => mb_substr(trim((string) $v), 0, 190), is_array($raw) ? $raw : [$raw]), 'strlen'));
            if ($a['type'] !== 'multiselect') {
                $vals = array_slice($vals, 0, 1);
            }
            if (in_array($a['type'], ['select', 'multiselect'], true)) {
                $bad = array_diff($vals, $a['options']);
                if ($bad) {
                    $errors[] = $a['name'] . ': listede olmayan değer (' . implode(', ', $bad) . ').';
                    continue;
                }
            }
            if ($a['type'] === 'number' && $vals) {
                $n = parse_number($vals[0]);
                if ($n === null) {
                    $errors[] = $a['name'] . ' sayı olmalı.';
                    continue;
                }
                $vals = [rtrim(rtrim(number_format($n, 2, ',', ''), '0'), ',')];
            }
            if ($a['required'] && !$vals) {
                $errors[] = $a['name'] . ' zorunlu.';
                continue;
            }
            if ($vals) {
                $clean[$id] = $vals;
            }
        }
        return [$clean, $errors];
    }

    /**
     * Ürünün özellik değerlerini kaydet; ürünün teknik özellikler tablosuna da yazar (aynı adlı satırların yerine).
     * @param array<int, list<string>> $values validate() çıktısı
     */
    public function saveValues(int $productId, int $categoryId, array $values): void
    {
        $db = $this->app->db();
        $attrs = $this->forCategory($categoryId);
        $db->transaction(function () use ($db, $productId, $values, $attrs) {
            $db->delete('product_attribute_values', ['product_id' => $productId]);
            foreach ($values as $aid => $vals) {
                foreach ($vals as $v) {
                    $db->insert('product_attribute_values', ['product_id' => $productId, 'attribute_id' => $aid, 'value' => $v, 'value_slug' => slugify($v, 'deger')]);
                }
            }
            // teknik özellikler tablosu: özellik adları güncellenir, satıcının/yönetimin elle eklediği diğer satırlar kalır
            $names = array_map(fn($a) => mb_strtolower($a['name']), $attrs);
            $specs = json_decode((string) $db->value('SELECT specs FROM products WHERE id = ?', [$productId]), true) ?: [];
            $specs = array_values(array_filter($specs, fn($s) => !in_array(mb_strtolower((string) ($s['k'] ?? '')), $names, true)));
            $pre = [];
            foreach ($attrs as $a) {
                if (!empty($values[(int) $a['id']])) {
                    $pre[] = ['k' => $a['name'], 'v' => implode(', ', $values[(int) $a['id']]) . ($a['unit'] !== '' ? ' ' . $a['unit'] : '')];
                }
            }
            $db->update('products', ['specs' => json_encode(array_merge($pre, $specs), JSON_UNESCAPED_UNICODE), 'updated_at' => $db->now()], ['id' => $productId]);
        });
        $this->app->events()->dispatch('product.updated', ['id' => $productId]);
    }

    /**
     * Liste sayfası filtreleri: kategorinin filtrede görünen özellikleri ve bu kategorideki yayındaki ürünlerde geçen değerler (adetleriyle).
     * @return list<array{attribute: array<string, mixed>, values: list<array{value: string, slug: string, count: int}>}>
     */
    public function facets(int $categoryId): array
    {
        $attrs = array_values(array_filter($this->forCategory($categoryId), fn($a) => $a['filterable']));
        if (!$attrs) {
            return [];
        }
        $ids = $this->catalog()->descendantIds($categoryId) ?: [0];
        $in = implode(',', array_map('intval', $ids));
        $aids = implode(',', array_map(fn($a) => (int) $a['id'], $attrs));
        $rows = $this->app->db()->all("SELECT pav.attribute_id, pav.value, pav.value_slug, COUNT(DISTINCT p.id) AS n
            FROM product_attribute_values pav JOIN products p ON p.id = pav.product_id
            WHERE p.active = 1 AND pav.attribute_id IN ($aids)
              AND (p.category_id IN ($in) OR p.id IN (SELECT product_id FROM product_categories WHERE category_id IN ($in)))
            GROUP BY pav.attribute_id, pav.value, pav.value_slug");
        $by = [];
        foreach ($rows as $r) {
            $by[(int) $r['attribute_id']][] = ['value' => (string) $r['value'], 'slug' => (string) $r['value_slug'], 'count' => (int) $r['n']];
        }
        $out = [];
        foreach ($attrs as $a) {
            $vals = $by[(int) $a['id']] ?? [];
            if (!$vals) {
                continue;
            }
            // listeden seçimli özellikte tanımlı sıra, diğerlerinde alfabetik / sayısal
            $order = array_flip($a['options']);
            usort($vals, fn($x, $y) => isset($order[$x['value']], $order[$y['value']]) ? $order[$x['value']] <=> $order[$y['value']]
                : ($a['type'] === 'number' ? (parse_number($x['value']) ?? 0) <=> (parse_number($y['value']) ?? 0) : strcmp(tr_lower($x['value']), tr_lower($y['value']))));
            $out[] = ['attribute' => $a, 'values' => $vals];
        }
        return $out;
    }

    /**
     * Adres parametresinden (?oz[renk][]=kirmizi) Catalog::query için özellik süzgeci: özellik id => değer kısa adları.
     * Yalnızca bu kategoride geçerli ve filtrede görünen özellikler alınır.
     * @param array<string, mixed> $param @return array<int, list<string>>
     */
    public function filterFromQuery(int $categoryId, array $param): array
    {
        $out = [];
        foreach ($this->forCategory($categoryId) as $a) {
            if (!$a['filterable'] || !isset($param[$a['slug']])) {
                continue;
            }
            $vals = array_values(array_unique(array_filter(array_map(fn($v) => slugify((string) $v, ''), (array) $param[$a['slug']]), 'strlen')));
            if ($vals) {
                $out[(int) $a['id']] = array_slice($vals, 0, 30);
            }
        }
        return $out;
    }
}
