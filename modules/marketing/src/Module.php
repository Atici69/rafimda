<?php
declare(strict_types=1);

namespace Sp\Modules\Marketing;

use Sp\Core\App;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $c = $app->container;
        $c->set('coupons', fn() => new Coupons($app));
        $c->set('reviews', fn() => new Reviews($app));
        $c->set('review_summaries', fn() => new ReviewSummaries($app));
        $c->set('alerts', fn() => new Alerts($app));
        $c->set('deals', fn() => new Deals($app));
        $c->set('consents', fn() => new Consents($app));
        $ev = $app->events();

        // ---- saatlik fırsat
        $app->scheduler()->every('marketing.deals', 1, fn() => $app->container->get('deals')->tick(true));
        $ev->on('order.created', fn(array $p) => $app->container->get('deals')->recordOrder((int) $p['id']));
        $ev->on('marketplace.base_price', fn(float $price, array $ctx) => $app->container->get('deals')->basePrice($price, (int) $ctx['product_id'], (int) $ctx['variant_id']));
        $ev->on('storefront.section_types', function (array $types) {
            $types['deal'] = 'Saatlik fırsat ürünü (geri sayım)';
            return $types;
        });
        $ev->on('storefront.product_after_buy', function (array $blocks, array $ctx) use ($app) {
            $d = $app->container->get('deals')->runningFor((int) $ctx['product']['id']);
            if ($d) {
                array_unshift($blocks, '<div class="deal-inline"><span>Fırsat bitimine</span> <b class="countdown" data-end="' . e(date('c', strtotime((string) $d['ends_at']))) . '">--:--:--</b>'
                    . ((int) $d['stock_limit'] > 0 ? ' <span class="muted small">· son ' . max(0, (int) $d['stock_limit'] - (int) $d['sold']) . ' ürün</span>' : '') . '</div>');
            }
            return $blocks;
        });

        // ---- ileti izinleri (İYS)
        $ev->on('consent.given', fn(array $p) => $app->container->get('consents')->fromForm($p));
        $ev->on('consent.set', function (array $p) use ($app) {
            $cs = $app->container->get('consents');
            $cs->record('email', (string) $p['email'], (bool) $p['email_on'], (string) $p['source'], (string) ($p['ip'] ?? ''));
            if (Consents::normalize('sms', (string) $p['phone']) !== '') {
                $cs->record('sms', (string) $p['phone'], (bool) $p['sms_on'], (string) $p['source'], (string) ($p['ip'] ?? ''));
            }
        });
        $app->queue()->handle('marketing.iys', function () use ($app) {
            $n = $app->container->get('consents')->pushPending();
            return \Sp\Core\Queue\JobResult::done("$n izin İYS'ye gönderildi");
        });
        $app->scheduler()->every('marketing.iys', 60, function () use ($app) {
            if ($app->container->get('consents')->iysActive()) {
                $app->container->get('consents')->pushPending();
            }
        });

        // ---- kupon: sepette indirim ve ücretsiz kargo
        $ev->on('shop.cart.discounts', function (array $discounts, array $ctx) use ($app) {
            $code = (string) ($ctx['cart']['coupon_code'] ?? '');
            if ($code === '') {
                return $discounts;
            }
            $cp = $app->container->get('coupons');
            $r = $cp->evaluate($cp->find($code), $ctx['items'], (float) $ctx['subtotal'], $ctx['customer'], (string) ($ctx['cart']['email'] ?? ''));
            if ($r['ok'] && $r['amount'] > 0) {
                $discounts[] = ['label' => 'Kupon (' . Coupons::normalize($code) . ')', 'amount' => $r['amount'], 'code' => Coupons::normalize($code)];
            }
            return $discounts;
        });
        $ev->on('shop.cart.shipping', function (float $fee, array $ctx) use ($app) {
            if ($fee <= 0) {
                return $fee;
            }
            $row = $app->container->get('cart')->row();
            $code = (string) ($row['coupon_code'] ?? '');
            if ($code === '') {
                return $fee;
            }
            $cp = $app->container->get('coupons');
            $customer = $app->container->get('customers')->current();
            $r = $cp->evaluate($cp->find($code), $ctx['items'], (float) $ctx['subtotal'], $customer, (string) ($row['email'] ?? ''));
            return $r['ok'] && $r['free_shipping'] ? 0.0 : $fee;
        }, 20);
        $ev->on('order.created', fn(array $p) => $app->container->get('coupons')->recordUse((int) $p['id']));
        $ev->on('order.cancelled', fn(array $p) => $app->container->get('coupons')->releaseUse((int) $p['id']));
        $ev->on('storefront.cart_summary', function (array $blocks) use ($app) {
            $row = $app->container->get('cart')->row();
            $blocks[] = $app->view()->render('marketing::store/coupon-form', ['code' => (string) ($row['coupon_code'] ?? '')]);
            return $blocks;
        });

        // ---- yorumlar: ürün sayfasında sekmelerin üstünde kendi bölümü
        $ev->on('storefront.product_sections', function (array $sections, array $ctx) use ($app) {
            $p = $ctx['product'];
            $rv = $app->container->get('reviews');
            $sections[] = $app->view()->render('marketing::store/review-section', ['p' => $p, 'counts' => $rv->counts((int) $p['id']),
                'distribution' => $rv->distribution((int) $p['id']), 'reviews' => $rv->listing((int) $p['id'], [], 10)['rows'],
                'summary' => $app->container->get('review_summaries')->forProduct((int) $p['id'])]);
            return $sections;
        });
        $app->scheduler()->every('marketing.review_summaries', 1440, fn() => $app->container->get('review_summaries')->generateDue());
        // başlık altında fotoğraflı yorum sayısı
        $ev->on('storefront.product_summary', function (array $items, array $ctx) use ($app) {
            $n = (int) $app->db()->value("SELECT COUNT(*) FROM product_reviews WHERE product_id = ? AND status = 'approved' AND photos IS NOT NULL AND photos <> '' AND photos <> '[]'",
                [(int) $ctx['product']['id']]);
            if ($n > 0) {
                $items[] = '<a href="#degerlendirmeler">' . $n . ' fotoğraflı yorum</a>';
            }
            return $items;
        });
        $ev->on('storefront.product_ld', function (array $ld, array $ctx) {
            $p = $ctx['product'];
            if ((int) $p['review_count'] > 0 && (float) $p['rating'] > 0) {
                $ld['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => number_format((float) $p['rating'], 1, '.', ''), 'reviewCount' => (int) $p['review_count']];
            }
            return $ld;
        });

        // ---- stok / fiyat alarmı
        $ev->on('storefront.product_after_buy', function (array $blocks, array $ctx) use ($app) {
            $blocks[] = $app->view()->render('marketing::store/alert-form', ['p' => $ctx['product'], 'inStock' => (bool) $ctx['in_stock'],
                'customer' => $app->container->get('customers')->current()]);
            return $blocks;
        });
        $check = fn(array $p) => !empty($p['id']) ? $app->queue()->push('marketing.alerts', ['product_id' => (int) $p['id']], 0, 'marketing.alerts.' . (int) $p['id']) : null;
        $ev->on('product.updated', $check);
        $ev->on('product.stock_changed', $check);
        $app->queue()->handle('marketing.alerts', function (array $p) use ($app) {
            $n = $app->container->get('alerts')->check((int) $p['product_id']);
            return \Sp\Core\Queue\JobResult::done("$n alarm gönderildi");
        });

        // kartta fotoğraflı yorum işareti (onaylı, fotoğraflı yorumu olan ürünler; istek başına bir sorgu)
        $photoIds = null;
        $ev->on('storefront.card_badges', function (array $badges, array $ctx) use ($app, &$photoIds) {
            $photoIds ??= array_flip(array_map('intval', array_column($app->db()->all("SELECT DISTINCT product_id FROM product_reviews WHERE status = 'approved' AND photos NOT IN ('', '[]')"), 'product_id')));
            if (isset($photoIds[(int) ($ctx['product']['id'] ?? 0)])) {
                $badges[] = ['label' => 'Fotoğraflı yorum', 'class' => 'b-photo'];
            }
            return $badges;
        });
        // favorideki ürünün fiyatı düşünce bildirim (müşterinin bildirim tercihine bağlı)
        $ev->on('favorite.toggled', function (array $p) use ($app) {
            $c = $app->db()->first('SELECT email, notify_price_drop FROM customers WHERE id = ?', [(int) $p['customer_id']]);
            if (!$c) {
                return;
            }
            if (!$p['on']) {
                $app->container->get('alerts')->dropFavorite((string) $c['email'], (int) $p['product_id']);
            } elseif ((int) ($c['notify_price_drop'] ?? 0)) {
                $app->container->get('alerts')->subscribe((int) $p['product_id'], (string) $c['email'], 'price', 'favorite');
            }
        });
        $ev->on('customer.notify_prefs', function (array $p) use ($app) {
            $p['price_drop'] ? $app->container->get('alerts')->syncFavorites((int) $p['customer_id']) : $app->container->get('alerts')->dropFavorite((string) $p['email']);
        });
        $app->scheduler()->every('marketing.favorite_alerts', 1440, fn() => $app->container->get('alerts')->syncFavorites());
        $ev->on('customer.deleting', function (array $p) use ($app) {
            $app->db()->query('DELETE FROM product_alerts WHERE email = ?', [mb_strtolower((string) $p['customer']['email'])]);
        });
        $ev->on('privacy.export', function (array $data, array $ctx) use ($app) {
            $db = $app->db();
            $id = (int) ($ctx['customer']['id'] ?? 0);
            $email = mb_strtolower((string) ($ctx['customer']['email'] ?? ''));
            $data['yorumlar'] = $db->all('SELECT r.rating, r.title, r.body, r.status, r.created_at, p.name AS urun FROM product_reviews r LEFT JOIN products p ON p.id = r.product_id WHERE r.customer_id = ?', [$id]);
            $data['alarmlar'] = $db->all('SELECT a.type, a.created_at, p.name AS urun FROM product_alerts a LEFT JOIN products p ON p.id = a.product_id WHERE a.email = ?', [$email]);
            $data['ileti_izinleri'] = $db->all('SELECT channel, recipient, status, source, given_at FROM consents WHERE recipient IN (?, ?) ORDER BY id', [$email, (string) ($ctx['customer']['phone'] ?? '-')]);
            return $data;
        });
        // ilk siparişe hoş geldin kuponu: üyelikte e-postayla gönderilir (yönetici kupon kodunu seçerse)
        $ev->on('customer.registered', function (array $p) use ($app) {
            $code = trim(setting('marketing.welcome_coupon'));
            $cp = $code !== '' ? $app->container->get('coupons')->find($code) : null;
            if (!$cp || !$cp['active'] || ($cp['ends_at'] && $cp['ends_at'] < date('Y-m-d H:i:s'))) {
                return;
            }
            try {
                $view = $app->view();
                $subject = 'Hoş geldiniz: ilk siparişinize özel kupon';
                $html = $view->render('shop::mail/layout', ['subject' => $subject, 'body' => $view->render('marketing::mail/welcome', ['c' => $cp])]);
                $app->mailer()->send((string) $p['email'], $subject . ' | ' . setting('site.name', 'Rafımda'), $html, setting('site.email'));
            } catch (\Throwable $e) {
                $app->logger()->log('error', 'Hoş geldin kuponu gönderilemedi: ' . $e->getMessage(), [], 'mail');
            }
        });

        $ev->on('admin.settings.sections', function (array $sections) {
            $sections[] = ['title' => 'Hoş geldin kuponu', 'fields' => [
                ['key' => 'marketing.welcome_coupon', 'label' => 'Yeni üyeye e-postayla gönderilecek kupon kodu', 'type' => 'text', 'help' => 'Pazarlama › Kuponlar\'dan "yalnızca ilk sipariş" ve "kişi başı 1" seçili bir kupon oluşturup kodunu buraya yazın. Boş: gönderilmez.'],
            ]];
            $sections[] = ['title' => 'Ürün feed\'leri', 'fields' => [
                ['key' => 'feed.enabled', 'label' => 'Google, TikTok, Akakçe ve Cimri feed\'leri açık (1: evet, 0: kapalı)', 'type' => 'text'],
            ]];
            $sections[] = ['title' => 'Yorumlar', 'fields' => [
                ['key' => 'marketing.reviews_verified_only', 'label' => 'Yalnızca ürünü satın alan müşteri yorum yazabilsin', 'type' => 'bool', 'default' => '1', 'help' => 'Açıkken (varsayılan) ödemesi yapılmış siparişinde ürün olmayan müşteri yorum yazamaz.'],
                ['key' => 'marketing.reviews_auto_approve', 'label' => 'Ürünü satın almış müşterinin yorumunu onaysız yayınla (1: evet)', 'type' => 'text'],
                ['key' => 'marketing.reviews_guest', 'label' => 'Üye olmayanlar da yorum yazabilsin (1: evet)', 'type' => 'text'],
                ['key' => 'marketing.gemini_key', 'label' => 'Yorum özeti için Google Gemini API anahtarı', 'type' => 'secret', 'help' => 'Google AI Studio\'dan ücretsiz alınır. Boşsa yorum özeti gösterilmez. Özet günde bir kez, en az 3 yazılı yorumu olan ürünler için yazılır; Google\'a yalnızca ürün adı ve yorum metinleri gider, müşteri adı gitmez. Ücretsiz planda gönderilen metinleri Google kendi ürünlerini geliştirmek için kullanabilir.'],
                ['key' => 'marketing.review_summary', 'label' => 'Yorum özeti açık', 'type' => 'bool', 'default' => '1', 'help' => 'Anahtar girildiyse varsayılan: açık.'],
                ['key' => 'marketing.gemini_model', 'label' => 'Gemini modeli', 'type' => 'text', 'help' => 'Varsayılan: gemini-2.5-flash-lite (ücretsiz planda kullanılabilen en hafif model).'],
            ]];
            return $sections;
        });
        $ev->on('admin.dashboard.cards', function (array $cards) use ($app) {
            $n = (int) $app->db()->value("SELECT COUNT(*) FROM product_reviews WHERE status = 'pending'");
            if ($n) {
                $cards[] = ['label' => 'Onay bekleyen yorum', 'value' => (string) $n, 'url' => '/yonetim/yorumlar', 'tone' => 'warn', 'order' => 9];
            }
            return $cards;
        });
    }

    public function routes(Router $r, App $app): void
    {
        $r->post('/sepet/kupon', [StoreController::class, 'coupon'])->middleware('throttle:30,60');
        $r->post('/urun/{id:int}/yorum', [StoreController::class, 'review'])->middleware('throttle:5,600');
        $r->post('/yorum/{id:int}/bildir', [StoreController::class, 'reportReview'])->middleware('throttle:10,600');
        $r->post('/yorum/{id:int}/faydali', [StoreController::class, 'helpful'])->middleware('throttle:60,600');
        $r->post('/urun/{id:int}/yorum-ozeti', [StoreController::class, 'summaryVote'])->middleware('throttle:20,600');
        $r->get('/urun/{id:int}/yorumlar', [ReviewsPageController::class, 'index']);
        $r->post('/urun/{id:int}/alarm', [StoreController::class, 'alert'])->middleware('throttle:10,600');
        $r->get('/alarm/iptal/{token}', [StoreController::class, 'unsubscribe']);
        $r->get('/feed/google.xml', [FeedController::class, 'google'])->middleware('nosession');
        $r->get('/feed/urunler.xml', [FeedController::class, 'plain'])->middleware('nosession');
        $r->get('/firsatlar', [DealsPageController::class, 'index'])->name('deals.all');
        $r->get('/ileti-iptal/{token}', [StoreController::class, 'optOut']);
        $r->post('/ileti-iptal/{token}', [StoreController::class, 'optOutConfirm']);
        $r->group('/yonetim', ['auth', 'perm:marketing.manage'], function (Router $r) {
            $r->get('/kuponlar', [AdminController::class, 'coupons'])->name('marketing.coupons');
            $r->post('/kuponlar', [AdminController::class, 'saveCoupon']);
            $r->post('/kuponlar/{id:int}/sil', [AdminController::class, 'deleteCoupon']);
            $r->get('/yorumlar', [AdminController::class, 'reviews'])->name('marketing.reviews');
            $r->post('/yorumlar/{id:int}', [AdminController::class, 'reviewAction']);
            $r->get('/alarmlar', [AdminController::class, 'alerts']);
            $r->get('/firsatlar', [AdminController::class, 'deals'])->name('marketing.deals');
            $r->post('/firsatlar', [AdminController::class, 'saveDeal']);
            $r->post('/firsatlar/{id:int}/iptal', [AdminController::class, 'cancelDeal']);
            $r->post('/firsatlar/{id:int}/tekrar', [AdminController::class, 'restartDeal']);
            $r->post('/firsatlar/otomatik', [AdminController::class, 'saveAutoDeals']);
            $r->get('/ileti-izinleri', [AdminController::class, 'consents'])->name('marketing.consents');
            $r->post('/ileti-izinleri', [AdminController::class, 'saveConsent']);
            $r->post('/ileti-izinleri/iys', [AdminController::class, 'saveIys']);
            $r->get('/ileti-izinleri/disa-aktar', [AdminController::class, 'exportConsents']);
            $r->get('/feedler', [AdminController::class, 'feeds']);
        });
    }

    public function install(App $app): void
    {
        // Ana sayfaya fırsat bölümü: hizmet şeridinin altına. Çalışan fırsat yokken hiç görünmez.
        $db = $app->db();
        if (!$db->tableExists('home_sections') || $db->value("SELECT id FROM home_sections WHERE type = 'deal'")) {
            return;
        }
        $sort = (int) $db->value("SELECT sort FROM home_sections WHERE type IN ('trust', 'hero') ORDER BY CASE type WHEN 'trust' THEN 0 ELSE 1 END, sort LIMIT 1");
        $db->query('UPDATE home_sections SET sort = sort + 1 WHERE sort > ?', [$sort]);
        $db->insert('home_sections', ['type' => 'deal', 'title' => '2 Saatlik Fırsat', 'config' => '{"limit":2}', 'sort' => $sort + 1, 'active' => 1]);
    }

    public function uninstall(App $app): void
    {
        if ($app->db()->tableExists('home_sections')) {
            $app->db()->query("DELETE FROM home_sections WHERE type = 'deal'");
        }
    }

    public function adminMenu(): array
    {
        return [
            ['label' => 'Kuponlar', 'url' => '/yonetim/kuponlar', 'icon' => 'tag', 'permission' => 'marketing.manage', 'order' => 40, 'group' => 'Kampanyalar'],
            ['label' => 'Yorumlar', 'url' => '/yonetim/yorumlar', 'icon' => 'chat', 'permission' => 'marketing.manage', 'order' => 41, 'group' => 'Müşteri iletişimi'],
            ['label' => 'Stok ve fiyat alarmları', 'url' => '/yonetim/alarmlar', 'icon' => 'bell', 'permission' => 'marketing.manage', 'order' => 42, 'group' => 'Müşteri iletişimi'],
            ['label' => 'Saatlik fırsatlar', 'url' => '/yonetim/firsatlar', 'icon' => 'tag', 'permission' => 'marketing.manage', 'order' => 43, 'group' => 'Kampanyalar'],
            ['label' => 'İleti izinleri (İYS)', 'url' => '/yonetim/ileti-izinleri', 'icon' => 'chat', 'permission' => 'marketing.manage', 'order' => 44, 'group' => 'Müşteri iletişimi'],
            ['label' => 'Ürün feed\'leri', 'url' => '/yonetim/feedler', 'icon' => 'globe', 'permission' => 'marketing.manage', 'order' => 45, 'group' => 'Büyüme'],
        ];
    }
}
