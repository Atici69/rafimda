<?php
declare(strict_types=1);

namespace Sp\Modules\Storefront;

use Sp\Core\App;
use Sp\Modules\Catalog\Catalog;

/**
 * Rafi alışveriş asistanı. Müşterinin cümlesinden bütçeyi ("5000 TL altı", "3000-6000 arası", "2000 TL üstü"), sıralamayı ("en ucuz",
 * "en çok satan", "en iyi") ve ürün türünü çıkarır, vitrinle aynı kurallarla (onaylı, stokta) gerçek katalogda arar. Yanıt yalnızca
 * bulunan ürünlerden kurulur; katalogda olmayan bir şey söylenmez. Dış bir yapay zekâ hizmeti kullanılmaz, müşterinin yazdığı kaydedilmez
 * (arama kayıtlarına normal arama gibi geçer).
 */
final class Rafi
{
    private const STOP = ['bana', 'bir', 'bi', 'öner', 'önerir', 'önerin', 'önerisi', 'misin', 'misiniz', 'mısın', 'istiyorum', 'arıyorum', 'lazım', 'için', 'icin', 'ile',
        've', 'veya', 'ya', 'da', 'de', 'en', 'iyi', 'ucuz', 'uygun', 'fiyatlı', 'pahalı', 'çok', 'satan', 'satılan', 'popüler', 'kaliteli', 'tl', 'lira', '₺', 'altı', 'altında',
        'üstü', 'üstünde', 'üzeri', 'arası', 'arasında', 'kadar', 'max', 'maksimum', 'en fazla', 'en az', 'olan', 'olsun', 'hangisi', 'ne', 'var', 'mı', 'mi', 'mu', 'mü',
        'lütfen', 'merhaba', 'selam', 'tavsiye', 'eder', 'edersin', 'bul', 'göster', 'model', 'modeli', 'ürün', 'ürünü'];

    /** Hazır soru türleri (yönetimde seçilir). value: budget için en fazla TL, category için kategori no, search için aranacak kelime */
    public const CHIP_KINDS = [
        'discounted' => 'İndirimli ürünler', 'bestseller' => 'Çok satanlar', 'new' => 'Yeni gelenler', 'top_rated' => 'En beğenilenler (4 yıldız ve üstü)',
        'fast' => 'Hızlı kargo (1 iş gününde kargoda)', 'free_shipping' => 'Kargo bedava', 'budget' => 'Bütçeye göre (en fazla TL)',
        'category' => 'Kategori', 'search' => 'Kelimeyle arama',
    ];

    public function __construct(private App $app)
    {
    }

    /** @return list<array<string, mixed>> vitrinde gösterilecek hazır sorular */
    public function chips(): array
    {
        $db = $this->app->db();
        return $db->tableExists('rafi_chips') ? $db->all('SELECT id, label FROM rafi_chips WHERE active = 1 ORDER BY sort, id LIMIT 12') : [];
    }

    /**
     * Hazır sorunun yanıtı: vitrinle aynı kurallarla (onaylı, stokta) katalogdan en fazla 6 ürün.
     * @return array{reply: string, products: list<array<string, string>>, search: string}|null soru yoksa ya da kapalıysa null
     */
    public function chip(int $id): ?array
    {
        $db = $this->app->db();
        $c = $db->tableExists('rafi_chips') ? $db->first('SELECT * FROM rafi_chips WHERE id = ? AND active = 1', [$id]) : null;
        if (!$c) {
            return null;
        }
        $f = ['in_stock' => true, 'sort' => 'onerilen'];
        $search = url('/ara');
        $value = trim((string) $c['value']);
        switch ($c['kind']) {
            case 'discounted':
                $f['discounted'] = true;
                $search = url('/kampanyalar');
                break;
            case 'bestseller':
                $f['sort'] = 'cok-satan';
                $search = url('/ara?sirala=cok-satan');
                break;
            case 'new':
                $f['sort'] = 'yeni';
                $search = url('/ara?sirala=yeni');
                break;
            case 'top_rated':
                $f['rating_min'] = 4;
                $f['sort'] = 'puan';
                $search = url('/ara?puan=4');
                break;
            case 'fast':
                $f = (array) $this->app->events()->filter('storefront.listing_filters', $f, ['query' => ['hizli' => '1'], 'base' => []]);
                $search = url('/ara?hizli=1');
                break;
            case 'free_shipping':
                $limit = setting_float('store.free_shipping_limit');
                if ($limit <= 0) {
                    return ['reply' => 'Şu an kargo bedava kampanyası yok.', 'products' => [], 'search' => $search];
                }
                $f['free_shipping_over'] = $limit;
                $search = url('/ara?kargo=bedava');
                break;
            case 'budget':
                $f['max'] = (float) $value;
                $f['sort'] = 'cok-satan';
                $search = url('/ara?max=' . (int) $value);
                break;
            case 'category':
                $f['category'] = (int) $value;
                break;
            case 'search':
                $f['q'] = $value;
                $search = url('/ara?q=' . rawurlencode($value));
                break;
        }
        $rows = $this->app->container->get('catalog')->query($f, 1, 6)['rows'];
        $label = (string) $c['label'];
        if (!$rows) {
            return ['reply' => '"' . $label . '" için şu an stokta ürün yok. Arama kutusuna ne aradığınızı yazabilirsiniz.', 'products' => [], 'search' => $search];
        }
        return ['reply' => $label . ': ' . count($rows) . ' ürün buldum. Hepsi şu an stokta.', 'products' => $this->cards($rows), 'search' => $search];
    }

    /** @param list<array<string, mixed>> $rows @return list<array<string, string>> */
    private function cards(array $rows): array
    {
        $media = $this->app->container->get('media');
        return array_map(fn($p) => ['name' => (string) $p['name'], 'price' => money(Catalog::price($p)), 'url' => Catalog::productUrl($p),
            'image' => !empty($p['image']) ? $media->url((string) $p['image'], 'thumb') : ''], $rows);
    }

    /** @return array{reply: string, products: list<array<string, string>>, search: string} */
    public function answer(string $text): array
    {
        $text = mb_substr(trim($text), 0, 200);
        $low = tr_lower($text);
        $f = ['in_stock' => true, 'sort' => 'onerilen'];
        $budget = '';
        $num = fn(string $s) => (float) str_replace(['.', ','], ['', '.'], $s);
        if (preg_match('/(\d[\d.,]*)\s*(?:tl|lira|₺)?\s*(?:-|ile|ve)\s*(\d[\d.,]*)\s*(?:tl|lira|₺)?\s*aras/u', $low, $m)) {
            [$f['min'], $f['max']] = [$num($m[1]), $num($m[2])];
            $budget = $this->tl($f['min']) . ' ile ' . $this->tl($f['max']) . ' arasında';
        } elseif (preg_match('/(\d[\d.,]*)\s*(?:tl|lira|₺)?\s*(?:altı|altında|kadar|e kadar|a kadar)/u', $low, $m) || preg_match('/(?:en fazla|max(?:imum)?)\s*(\d[\d.,]*)/u', $low, $m)) {
            $f['max'] = $num($m[1]);
            $budget = $this->tl($f['max']) . ' altında';
        } elseif (preg_match('/(\d[\d.,]*)\s*(?:tl|lira|₺)?\s*(?:üstü|üstünde|üzeri)/u', $low, $m)) {
            $f['min'] = $num($m[1]);
            $budget = $this->tl($f['min']) . ' üstünde';
        }
        if (str_contains($low, 'en ucuz') || str_contains($low, 'uygun fiyat')) {
            $f['sort'] = 'ucuz';
        } elseif (str_contains($low, 'çok satan') || str_contains($low, 'popüler')) {
            $f['sort'] = 'cok-satan';
        } elseif (str_contains($low, 'en iyi') || str_contains($low, 'kaliteli')) {
            $f['sort'] = 'puan';
        }
        $words = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', (string) preg_replace('/\d[\d.,]*/u', ' ', $low)) ?: [] as $w) {
            if ($w === '' || mb_strlen($w) < 2 || in_array($w, self::STOP, true)) {
                continue;
            }
            $words[] = (string) preg_replace('/(?<=\p{L}{3})(lar|ler)(ı|i|u|ü)?$/u', '', $w);
        }
        $q = implode(' ', array_slice(array_unique($words), 0, 5));
        $search = url('/ara?q=' . rawurlencode($q !== '' ? $q : $text));
        if ($q === '') {
            return ['reply' => 'Ne aradığınızı bir iki kelimeyle yazın; örneğin "5000 TL altı kulaklık" ya da "en çok satan termos".', 'products' => [], 'search' => $search];
        }
        $catalog = $this->app->container->get('catalog');
        $rows = $catalog->query($f + ['q' => $q], 1, 6)['rows'];
        if (!$rows && ($fixed = (new Search($this->app))->correct($q)) && $fixed !== $q) {
            $rows = $catalog->query($f + ['q' => $fixed], 1, 6)['rows'];
            $q = $fixed;
        }
        $products = $this->cards($rows);
        if (!$products) {
            return ['reply' => '"' . $q . '"' . ($budget !== '' ? ' için ' . $budget : '') . ' stokta ürün bulamadım. Aramayı genişletmek ya da başka bir kelime denemek ister misiniz?',
                'products' => [], 'search' => $search];
        }
        $sortText = ['ucuz' => ', en ucuzdan başlayarak', 'cok-satan' => ', en çok satandan başlayarak', 'puan' => ', en yüksek puanlıdan başlayarak'][$f['sort']] ?? '';
        return ['reply' => ($budget !== '' ? ucfirst($budget) . ' ' : '') . count($products) . ' ürün buldum' . $sortText . '. Hepsi şu an stokta.', 'products' => $products, 'search' => $search];
    }

    private function tl(float $v): string
    {
        return number_format($v, 0, ',', '.') . ' TL';
    }
}
