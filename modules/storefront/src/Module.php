<?php
declare(strict_types=1);

namespace Sp\Modules\Storefront;

use Sp\Core\App;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $app->container->set('storefront', fn() => new Storefront($app));
        // Yasal sayfalar boş ya da hâlâ taslaksa panoda uyar. Mesafeli satış ve ön bilgilendirme boşken genel sözleşme örneği,
        // iletişim sayfası ayarlardaki iletişim bilgilerini gösterir; bunlar boş sayılmaz.
        $app->events()->on('admin.dashboard.warnings', function (array $w) use ($app) {
            $need = ['mesafeli-satis-sozlesmesi' => 'Mesafeli Satış Sözleşmesi', 'on-bilgilendirme-formu' => 'Ön Bilgilendirme Formu',
                'gizlilik-ve-kvkk' => 'Gizlilik ve KVKK', 'iade-ve-degisim' => 'İade ve Değişim', 'odeme-ve-kargo' => 'Ödeme ve Kargo',
                'cerez-politikasi' => 'Çerez Politikası', 'satici-sozlesmesi' => 'Satıcı sözleşmesi'];
            $generated = ['mesafeli-satis-sozlesmesi', 'on-bilgilendirme-formu'];
            try {
                $rows = $app->db()->all('SELECT slug, body FROM pages WHERE slug IN (' . implode(',', array_fill(0, count($need), '?')) . ')', array_keys($need));
            } catch (\Throwable) {
                return $w;
            }
            $empty = [];
            $draft = [];
            foreach ($rows as $r) {
                $text = trim(strip_tags((string) $r['body']));
                if ($text === '' && !in_array($r['slug'], $generated, true)) {
                    $empty[] = $need[$r['slug']];
                } elseif (str_contains($text, 'TASLAK')) {
                    $draft[] = $need[$r['slug']];
                }
            }
            if ($empty) {
                $w[] = ['level' => 'warning', 'message' => 'İçeriği boş sayfalar: ' . implode(', ', $empty) . '. Müşteri bu sayfalarda "içeriği hazırlanıyor" görüyor.', 'url' => '/yonetim/sayfalar'];
            }
            if ($draft) {
                $w[] = ['level' => 'warning', 'message' => 'Taslak yasal metinler: ' . implode(', ', $draft) . '. Hukuki danışmana gösterip düzeltin ve sayfanın başındaki "TASLAK" satırını silin.', 'url' => '/yonetim/sayfalar'];
            }
            return $w;
        });
        $app->events()->on('admin.settings.sections', function (array $sections) {
            $sections[] = ['title' => 'Vitrin', 'fields' => [
                ['key' => 'store.announcements', 'label' => 'Üst duyuru şeridi (her satır bir mesaj)', 'type' => 'textarea',
                    'help' => 'Ör. "Güvenilir satıcılar" · "750 TL üzeri ücretsiz kargo"'],
                ['key' => 'store.free_shipping_limit', 'label' => 'Ücretsiz kargo alt sınırı (TL)', 'type' => 'number'],
                ['key' => 'storefront.rafi', 'label' => 'Rafi alışveriş asistanı (sayfanın köşesinde "Rafi\'ye sor")', 'type' => 'bool', 'default' => '1', 'help' => 'Müşterinin isteğini bütçe ve ürün türüyle anlar, yalnızca stoktaki gerçek ürünleri önerir. Hazır soruları Vitrin › Rafi hazır soruları sayfasından düzenlenir. Dış yapay zekâ hizmeti kullanmaz. Varsayılan: açık'],
                ['key' => 'store.low_stock_badge', 'label' => '"Son X ürün" uyarısı (stok bu sayı ve altındaysa; 0 kapatır)', 'type' => 'number', 'help' => 'Boş bırakılırsa 3'],
                ['key' => 'store.shipping_fee', 'label' => 'Kargo ücreti (TL)', 'type' => 'number'],
                ['key' => 'store.dispatch_text', 'label' => 'Ürün sayfasında kargo bilgisi', 'type' => 'text', 'help' => 'Ör. "1-2 iş gününde kargoda"'],
                ['key' => 'shop.installment_table', 'label' => 'Taksit tablosu (ürün sayfasında "Taksit seçenekleri" sekmesi)', 'type' => 'textarea', 'help' => 'Her satıra bir kart programı, "taksit=toplam vade farkı %" biçiminde. Ör. "Bonus: 2=0, 3=1.9, 6=4.5". Oranlar ödeme kuruluşunuzun oranlarıyla aynı olmalı. Boş: sekme gösterilmez.'],
                ['key' => 'store.exchange_days', 'label' => 'Değişim/iade süresi (gün)', 'type' => 'number'],
                ['key' => 'store.instagram', 'label' => 'Instagram adresi', 'type' => 'text'],
                ['key' => 'store.facebook', 'label' => 'Facebook adresi', 'type' => 'text'],
                ['key' => 'store.youtube', 'label' => 'YouTube adresi', 'type' => 'text'],
                ['key' => 'store.etbis', 'label' => 'ETBİS logo kodu', 'type' => 'textarea',
                    'help' => 'ETBİS kaydından sonra size verilen logo/karekod kodunu olduğu gibi yapıştırın; sayfanın altında görünür. Yalnızca ETBİS bağlantısı ve görseli alınır.'],
                ['key' => 'security.force_https', 'label' => 'Siteyi her zaman https (SSL) ile aç (1: açık, 0: kapalı)', 'type' => 'text', 'help' => 'Varsayılan: açık'],
                ['key' => 'store.footer_text', 'label' => 'Alt bilgi kısa tanıtım metni', 'type' => 'textarea'],
            ]];
            return $sections;
        });
        // Ürün görüntülenme sayacı
        $app->events()->on('storefront.product_viewed', fn(array $p) => $app->db()->query('UPDATE products SET views = views + 1 WHERE id = ?', [$p['id']]));
    }

    public function routes(Router $r, App $app): void
    {
        $r->get('/', [StoreController::class, 'home'])->name('home');
        $r->get('/urunler', [StoreController::class, 'all'])->name('products');
        $r->get('/kampanyalar', [StoreController::class, 'deals'])->name('deals');
        $r->get('/ikinci-el', [StoreController::class, 'secondHand'])->name('secondhand');
        $r->get('/ara', [StoreController::class, 'search'])->name('search');
        $r->get('/rafi', [RafiController::class, 'ask'])->middleware('nosession', 'throttle:30,60');
        $r->get('/ara/oneri', [StoreController::class, 'suggest']);
        $r->get('/ara/populer', [StoreController::class, 'popularSearches']);
        $r->get('/kategori/{slug}', [StoreController::class, 'category'])->name('category');
        $r->get('/marka/{slug}', [StoreController::class, 'brand'])->name('brand');
        $r->get('/markalar', [StoreController::class, 'brands'])->name('brands');
        $r->get('/urun/{slug}', [StoreController::class, 'product'])->name('product');
        $r->get('/sayfa/{slug}', [StoreController::class, 'page'])->name('page');
        $r->get('/yardim', [StoreController::class, 'faq'])->name('faq');
        $r->get('/sss', fn() => new \Sp\Core\Http\Response('', 301, ['Location' => url('/yardim')]));
        $r->post('/bulten', [StoreController::class, 'newsletter'])->middleware('throttle:5,600');
        $r->get('/sitemap.xml', [SeoController::class, 'sitemap']);
        $r->get('/robots.txt', [SeoController::class, 'robots']);

        $r->group('/yonetim/vitrin', ['auth', 'perm:storefront.design'], function (Router $r) {
            $r->get('/', [DesignController::class, 'index'])->name('admin.design');
            $r->post('/bolumler', [DesignController::class, 'saveSections']);
            $r->get('/slider/yeni', [DesignController::class, 'sliderForm']);
            $r->get('/slider/{id:int}', [DesignController::class, 'sliderForm']);
            $r->post('/slider/kaydet', [DesignController::class, 'saveSlider']);
            $r->post('/slider/{id:int}/sil', [DesignController::class, 'deleteSlider']);
        });
        $r->group('/yonetim/rafi', ['auth', 'perm:storefront.design'], function (Router $r) {
            $r->get('/', [RafiChipsController::class, 'index'])->name('admin.rafi_chips');
            $r->post('/', [RafiChipsController::class, 'save']);
        });
        $r->group('/yonetim/aramalar', ['auth', 'perm:storefront.design'], function (Router $r) {
            $r->get('/', [SearchTermsController::class, 'index'])->name('admin.search_terms');
            $r->post('/{id:int}/gizle', [SearchTermsController::class, 'toggle']);
        });
        $r->group('/yonetim/sayfalar', ['auth', 'perm:storefront.pages'], function (Router $r) {
            $r->get('/', [PagesController::class, 'index'])->name('admin.pages');
            $r->get('/yeni', [PagesController::class, 'form']);
            $r->get('/{id:int}', [PagesController::class, 'form']);
            $r->post('/kaydet', [PagesController::class, 'save']);
            $r->post('/{id:int}/sil', [PagesController::class, 'destroy']);
            $r->get('/sss', [PagesController::class, 'faqs'])->name('admin.faqs');
            $r->post('/sss', [PagesController::class, 'saveFaqs']);
        });
    }

    public function boot(App $app): void
    {
        $view = $app->view();
        $view->share('store', $app->container->get('storefront'));
    }

    public function install(App $app): void
    {
        self::fillPages($app);
    }

    public function upgrade(App $app, string $fromVersion): void
    {
        self::fillPages($app);
    }

    /**
     * Boş kalmış kurumsal ve yasal sayfalara taslak metin yazar (data/pages/<slug>.html).
     * Yöneticinin yazdığı metne dokunulmaz: yalnızca gövdesi boş olan sayfa doldurulur.
     */
    public static function fillPages(App $app): void
    {
        $db = $app->db();
        if (!$db->tableExists('pages')) {
            return;
        }
        foreach (glob(dirname(__DIR__) . '/data/pages/*.html') ?: [] as $file) {
            $slug = basename($file, '.html');
            $page = $db->first('SELECT id, body FROM pages WHERE slug = ?', [$slug]);
            if ($page && trim(strip_tags((string) $page['body'])) === '') {
                $db->update('pages', ['body' => (string) file_get_contents($file), 'updated_at' => $db->now()], ['id' => $page['id']]);
            }
        }
    }

    public function adminMenu(): array
    {
        return [
            ['label' => 'Ana sayfa ve slider', 'url' => '/yonetim/vitrin', 'icon' => 'layout', 'permission' => 'storefront.design', 'order' => 300, 'group' => 'Vitrin'],
            ['label' => 'Rafi hazır soruları', 'url' => '/yonetim/rafi', 'icon' => 'chat', 'permission' => 'storefront.design', 'order' => 304, 'group' => 'Vitrin'],
            ['label' => 'Arama terimleri', 'url' => '/yonetim/aramalar', 'icon' => 'search', 'permission' => 'storefront.design', 'order' => 305, 'group' => 'Vitrin'],
            ['label' => 'Sayfalar ve SSS', 'url' => '/yonetim/sayfalar', 'icon' => 'file', 'permission' => 'storefront.pages', 'order' => 310, 'group' => 'Vitrin'],
        ];
    }
}
