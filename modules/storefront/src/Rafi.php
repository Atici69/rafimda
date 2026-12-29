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

    public function __construct(private App $app)
    {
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
        $media = $this->app->container->get('media');
        $products = array_map(fn($p) => ['name' => (string) $p['name'], 'price' => money(Catalog::price($p)), 'url' => Catalog::productUrl($p),
            'image' => !empty($p['image']) ? $media->url((string) $p['image'], 'thumb') : ''], $rows);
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
