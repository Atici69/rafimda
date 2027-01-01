<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;
use Sp\Core\Support\Activity;

/**
 * Mağaza tasarımı. Satıcı mağaza sayfasının üst bant rengini ve ana sayfasını düzenler:
 * slide (kayan görsel), products (ürün sırası), banner (tek görsel), text (yazı). Bağlantılar yalnız Rafımda içine gider.
 * Satıcı hiçbir şey eklemediyse varsayılan bölümler (çok satanlar, fırsat ürünleri, yeni gelenler) gösterilir.
 */
final class StoreDesign
{
    public const TYPES = ['slide' => 'Kayan görsel (slider)', 'products' => 'Ürün sırası', 'banner' => 'Afiş görseli', 'text' => 'Yazı'];
    public const SOURCES = ['bestseller' => 'Çok satanlar', 'new' => 'Yeni gelenler', 'discounted' => 'Fırsat ürünleri (indirimli)', 'top_rated' => 'En beğenilenler',
        'selected' => 'Seçtiğim ürünler (ürün numaraları)', 'category' => 'Bir kategorideki ürünlerim'];
    public const MAX_SLIDES = 5;
    public const MAX_BLOCKS = 10;
    public const DEFAULT_COLOR = '#0b1f3a';

    public function __construct(private App $app)
    {
    }

    /** @return list<array<string, mixed>> */
    public function blocks(int $vendorId, bool $activeOnly = false): array
    {
        $db = $this->app->db();
        if (!$db->tableExists('vendor_store_blocks')) {
            return [];
        }
        return $db->all('SELECT b.*, m.path AS image FROM vendor_store_blocks b LEFT JOIN media m ON m.id = b.media_id WHERE b.vendor_id = ?'
            . ($activeOnly ? ' AND b.active = 1' : '') . ' ORDER BY b.sort, b.id', [$vendorId]);
    }

    /** Bant rengi ve üstündeki yazı rengi (koyu renkte beyaz, açık renkte lacivert yazı). @return array{bg: string, fg: string} */
    public static function colors(array $v): array
    {
        $bg = preg_match('/^#[0-9a-f]{6}$/i', (string) ($v['store_color'] ?? '')) ? strtolower((string) $v['store_color']) : self::DEFAULT_COLOR;
        [$r, $g, $b] = [hexdec(substr($bg, 1, 2)), hexdec(substr($bg, 3, 2)), hexdec(substr($bg, 5, 2))];
        $lum = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
        return ['bg' => $bg, 'fg' => $lum > 0.6 ? '#0b1f3a' : '#ffffff'];
    }

    /**
     * Mağaza ana sayfası: slaytlar ve sıralı bölümler (ürünsüz ürün sırası gösterilmez).
     * @return array{slides: list<array<string, mixed>>, sections: list<array<string, mixed>>}
     */
    public function home(array $v): array
    {
        $vid = (int) $v['id'];
        $blocks = $this->blocks($vid, true);
        $custom = array_values(array_filter($blocks, fn($b) => $b['type'] !== 'slide'));
        if (!$custom) {
            $custom = [['type' => 'products', 'title' => 'Çok satanlar', 'source' => 'bestseller', 'value' => ''],
                ['type' => 'products', 'title' => 'Fırsat ürünleri', 'source' => 'discounted', 'value' => ''],
                ['type' => 'products', 'title' => 'Yeni gelenler', 'source' => 'new', 'value' => '']];
        }
        $sections = [];
        foreach ($custom as $b) {
            if ($b['type'] === 'products') {
                $rows = $this->rows($vid, (string) $b['source'], (string) $b['value'], 12);
                if (!$rows) {
                    continue;
                }
                $b['rows'] = $rows;
                $b['more'] = url('/magaza/' . $v['slug'] . match ((string) $b['source']) {
                    'discounted' => '?sekme=firsat', 'new' => '?sekme=urunler&sirala=yeni', 'bestseller' => '?sekme=urunler&sirala=cok-satan', default => '?sekme=urunler' });
            } elseif ($b['type'] === 'banner' && empty($b['image'])) {
                continue;
            } elseif ($b['type'] === 'text' && trim((string) $b['value']) === '') {
                continue;
            }
            $sections[] = $b;
        }
        return ['slides' => array_values(array_filter($blocks, fn($b) => $b['type'] === 'slide' && !empty($b['image']))), 'sections' => $sections];
    }

    /** @return list<array<string, mixed>> yalnız bu satıcının, stokta, yayında ürünleri */
    public function rows(int $vendorId, string $source, string $value, int $limit): array
    {
        $f = ['vendor' => $vendorId, 'in_stock' => true, 'sort' => 'onerilen'];
        switch ($source) {
            case 'bestseller':
                $f['sort'] = 'cok-satan';
                break;
            case 'new':
                $f['sort'] = 'yeni';
                break;
            case 'discounted':
                $f['discounted'] = true;
                break;
            case 'top_rated':
                $f['rating_min'] = 4;
                $f['sort'] = 'puan';
                break;
            case 'selected':
                $ids = array_values(array_filter(array_map('intval', explode(',', $value))));
                if (!$ids) {
                    return [];
                }
                $f['ids'] = $ids;
                $rows = $this->app->container->get('catalog')->query($f, 1, $limit)['rows'];
                $order = array_flip($ids);
                usort($rows, fn($a, $b) => ($order[(int) $a['id']] ?? 0) <=> ($order[(int) $b['id']] ?? 0));
                return $rows;
            case 'category':
                if ((int) $value <= 0) {
                    return [];
                }
                $f['category'] = (int) $value;
                break;
        }
        return $this->app->container->get('catalog')->query($f, 1, $limit)['rows'];
    }

    /**
     * Satıcının kaydettiği tasarım. $files: 'new_image' ve 'image_{id}' yüklemeleri.
     * @param array<int|string, mixed> $blocks @param array<string, mixed> $new @param array<string, mixed> $files
     * @return list<string> hatalar
     */
    public function save(int $vendorId, string $color, array $blocks, array $new, array $files, int $userId): array
    {
        $db = $this->app->db();
        $errors = [];
        $color = trim($color);
        if ($color !== '' && !preg_match('/^#[0-9a-f]{6}$/i', $color)) {
            $errors[] = 'Renk #RRGGBB biçiminde olmalı.';
        } else {
            $db->update('vendors', ['store_color' => strtolower($color)], ['id' => $vendorId]);
        }
        $now = $db->now();
        $existing = [];
        foreach ($db->all('SELECT * FROM vendor_store_blocks WHERE vendor_id = ?', [$vendorId]) as $b) {
            $existing[(int) $b['id']] = $b;
        }
        foreach ($blocks as $id => $row) {
            $id = (int) $id;
            if (!is_array($row) || !isset($existing[$id])) {
                continue;   // başka satıcının bölümü ya da silinmiş bölüm
            }
            if (!empty($row['delete'])) {
                $db->delete('vendor_store_blocks', ['id' => $id]);
                unset($existing[$id]);
                continue;
            }
            $clean = $this->clean($vendorId, $row + ['type' => $existing[$id]['type']], $errors);
            if ($clean === null) {
                continue;
            }
            if ($media = $this->upload($files['image_' . $id] ?? null, $errors)) {
                $clean['media_id'] = $media;
            }
            $db->update('vendor_store_blocks', $clean + ['updated_at' => $now], ['id' => $id]);
        }
        if (($new['type'] ?? '') === 'text' && trim((string) ($new['text'] ?? '')) !== '') {
            $new['value'] = (string) $new['text'];
        }
        if (isset($new['type']) && $new['type'] !== '' && (trim((string) ($new['title'] ?? '')) !== '' || trim((string) ($new['value'] ?? '')) !== '' || $this->hasFile($files['new_image'] ?? null))) {
            $type = (string) $new['type'];
            $count = fn(bool $slides) => count(array_filter($existing, fn($b) => ($b['type'] === 'slide') === $slides));
            if (!isset(self::TYPES[$type])) {
                $errors[] = 'Bölüm türü geçersiz.';
            } elseif ($type === 'slide' && $count(true) >= self::MAX_SLIDES) {
                $errors[] = 'En fazla ' . self::MAX_SLIDES . ' kayan görsel eklenebilir.';
            } elseif ($type !== 'slide' && $count(false) >= self::MAX_BLOCKS) {
                $errors[] = 'En fazla ' . self::MAX_BLOCKS . ' bölüm eklenebilir.';
            } elseif (($clean = $this->clean($vendorId, $new, $errors)) !== null) {
                $media = $this->upload($files['new_image'] ?? null, $errors);
                if (in_array($type, ['slide', 'banner'], true) && !$media) {
                    $errors[] = 'Görselli bölüm için bir görsel seçin (en az 1200 × 400 piksel önerilir).';
                } else {
                    $db->insert('vendor_store_blocks', $clean + ['vendor_id' => $vendorId, 'type' => $type, 'media_id' => $media, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        }
        Activity::log('vendor.store_design', 'vendor', $vendorId, ['by_vendor_user' => $userId]);
        return array_values(array_unique($errors));
    }

    /** Yönetim satıcının mağaza görselini kaldırır (logo ya da bölüm). */
    public function removeImage(int $vendorId, string $what, string $reason, int $userId): ?string
    {
        $db = $this->app->db();
        if ($what === 'logo') {
            $db->update('vendors', ['logo_id' => 0], ['id' => $vendorId]);
        } else {
            $id = (int) $what;
            $b = $db->first('SELECT * FROM vendor_store_blocks WHERE id = ? AND vendor_id = ?', [$id, $vendorId]);
            if (!$b) {
                return 'Görsel bulunamadı.';
            }
            $db->delete('vendor_store_blocks', ['id' => $id]);
        }
        Activity::log('vendor.store_image_removed', 'vendor', $vendorId, ['what' => $what, 'reason' => mb_substr(trim($reason), 0, 500), 'by' => $userId]);
        return null;
    }

    /** @param list<string> $errors @return array<string, mixed>|null */
    private function clean(int $vendorId, array $in, array &$errors): ?array
    {
        $type = (string) ($in['type'] ?? '');
        $title = mb_substr(trim((string) ($in['title'] ?? '')), 0, 80);
        $source = (string) ($in['source'] ?? '');
        $value = trim((string) ($in['value'] ?? ''));
        $link = trim((string) ($in['link'] ?? ''));
        if ($link !== '') {
            $host = (string) parse_url(url('/'), PHP_URL_HOST);
            if (preg_match('#^https?://#i', $link) && strcasecmp((string) parse_url($link, PHP_URL_HOST), $host) === 0) {
                $link = (string) (parse_url($link, PHP_URL_PATH) ?: '/') . (($qs = parse_url($link, PHP_URL_QUERY)) ? '?' . $qs : '');
            }
            if (!str_starts_with($link, '/') || str_starts_with($link, '//') || preg_match('/[\s<>"\\\\]/', $link)) {
                $errors[] = '"' . ($title ?: 'Bölüm') . '": bağlantı yalnızca Rafımda içindeki bir sayfaya gidebilir (ör. /magaza/… ya da /urun/…).';
                return null;
            }
            $link = mb_substr($link, 0, 255);
        }
        if ($type === 'products') {
            if (!isset(self::SOURCES[$source])) {
                $errors[] = '"' . ($title ?: 'Ürün sırası') . '": hangi ürünlerin gösterileceğini seçin.';
                return null;
            }
            if ($source === 'selected') {
                $ids = array_values(array_unique(array_filter(array_map('intval', preg_split('/[\s,;]+/', $value) ?: []))));
                $own = $ids ? array_map('intval', array_column($this->app->db()->all('SELECT id FROM products WHERE vendor_id = ? AND id IN (' . implode(',', $ids) . ')', [$vendorId]), 'id')) : [];
                $value = implode(',', array_values(array_filter($ids, fn($i) => in_array($i, $own, true))));
                if ($value === '') {
                    $errors[] = '"' . ($title ?: 'Ürün sırası') . '": kendi ürünlerinizin numaralarını yazın.';
                    return null;
                }
            } elseif ($source === 'category') {
                $value = (string) (int) $value;
            } else {
                $value = '';
            }
            if ($title === '') {
                $title = self::SOURCES[$source];
            }
        } elseif ($type === 'text') {
            $value = mb_substr($value, 0, 500);
            $source = '';
        } else {
            $value = '';
            $source = '';
        }
        return ['title' => $title, 'source' => $source, 'value' => $value, 'link' => $link, 'sort' => (int) ($in['sort'] ?? 0), 'active' => !empty($in['active']) ? 1 : 0];
    }

    private function hasFile(mixed $f): bool
    {
        return is_array($f) && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    }

    /** @param list<string> $errors */
    private function upload(mixed $f, array &$errors): int
    {
        if (!$this->hasFile($f)) {
            return 0;
        }
        try {
            return (int) $this->app->container->get('media')->storeUpload($f, 0, 'Mağaza görseli')['id'];
        } catch (\Sp\Modules\Media\MediaException $e) {
            $errors[] = 'Görsel: ' . $e->getMessage();
            return 0;
        }
    }
}
