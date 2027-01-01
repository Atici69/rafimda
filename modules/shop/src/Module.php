<?php
declare(strict_types=1);

namespace Sp\Modules\Shop;

use Sp\Core\App;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;
use Sp\Modules\Shop\Admin\CustomersController;
use Sp\Modules\Shop\Admin\OrdersController;
use Sp\Modules\Shop\Admin\ReturnsController;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $c = $app->container;
        $c->set('cart', fn() => new Cart($app));
        $c->set('customers', fn() => new Customers($app));
        $c->set('customers.removal', fn() => new CustomerRemoval($app));
        $c->set('shop.privacy', fn() => new Privacy($app));
        $c->set('shop.contracts', fn() => new Contracts($app));
        $c->set('orders', fn() => new Orders($app));
        $c->set('payments', fn() => new Payments($app));
        $c->set('shop.mail', fn() => new ShopMail($app));
        $c->set('refunds', fn() => new Refunds($app));
        $c->set('shop.order_sms', fn() => new OrderSms($app));
        $c->set('shop.lists', fn() => new CustomerLists($app));
        // ürün sayfası: "Listeye ekle" (sepet formunun dışında)
        $app->events()->on('storefront.product_after_buy', function (array $blocks, array $ctx) use ($app) {
            $cust = $app->container->get('customers');
            $blocks[] = $app->view()->render('shop::store/list-add', ['p' => $ctx['product'], 'logged' => $cust->id() > 0,
                'lists' => $cust->id() ? $app->container->get('shop.lists')->forCustomer($cust->id()) : []]);
            return $blocks;
        });

        // ---- sipariş bilgilendirme SMS'leri; pazaryeri siparişinde kargo ve teslim SMS'i her paket için ayrı gider (satıcı modülü)
        $sms = fn(): OrderSms => $app->container->get('shop.order_sms');
        $app->events()->on('order.paid', fn(array $p) => $sms()->send((int) $p['id'], 'paid'), 90);
        $app->events()->on('order.status_changed', function (array $p) use ($app, $sms) {
            if (!in_array($p['to'], ['shipped', 'delivered', 'cancelled'], true) || $app->events()->filter('shipping.order_by_packages', false, ['order_id' => (int) $p['id']])) {
                return;
            }
            $o = $app->db()->first('SELECT tracking_number, carrier FROM orders WHERE id = ?', [$p['id']]);
            $sms()->send((int) $p['id'], $p['to'], ['tracking' => (string) ($o['tracking_number'] ?? ''),
                'carrier' => (string) $app->events()->filter('shop.carrier_label', (string) ($o['carrier'] ?? ''), ['code' => (string) ($o['carrier'] ?? '')])]);
        });
        $app->events()->on('refund.done', fn(array $p) => $sms()->send((int) $p['order_id'], 'refund', ['amount' => money((float) $p['amount'])]));

        // ---- ürün sayfasında taksit tablosu: yöneticinin girdiği banka banka taksit oranlarıyla (oran girilmemişse sekme yok)
        $app->events()->on('storefront.product_tabs', function (array $tabs, array $ctx) use ($app) {
            $rows = Installments::parse(setting('shop.installment_table'));
            if ($rows && (float) ($ctx['product']['price'] ?? 0) > 0) {
                $tabs[] = ['id' => 't-installments', 'label' => 'Taksit seçenekleri',
                    'html' => $app->view()->render('shop::store/installments', ['table' => Installments::table($rows, (float) $ctx['product']['price'])])];
            }
            return $tabs;
        });

        // ---- ön bilgilendirme ve mesafeli satış sözleşmesi: sipariş anındaki metin saklanır (satıcı bölme kancalarından sonra çalışsın diye kuyruğun sonunda)
        $app->events()->on('order.created', function (array $p) use ($app) {
            try {
                $app->container->get('shop.contracts')->snapshot((int) $p['id']);
            } catch (\Throwable $e) {
                $app->logger()->log('error', 'Sözleşme kopyası saklanamadı: ' . $e->getMessage(), ['order' => $p['id']]);
            }
        }, 1000);

        // ---- para iadesi: sipariş tamamen iptal ya da iade edilince kalan tutar; iade talebi "ücret iade edildi" olunca o kalemin tutarı
        $app->events()->on('order.status_changed', function (array $p) use ($app) {
            if (in_array($p['to'] ?? '', ['cancelled', 'refunded'], true)) {
                $app->container->get('refunds')->refundRemaining((int) $p['id'], $p['to'] === 'cancelled' ? 'Sipariş iptali' : 'Sipariş iadesi', 'order', 'order:' . $p['id'] . ':' . $p['to']);
            }
        }, 50);
        $app->events()->on('return.updated', function (array $p) use ($app) {
            $rr = $app->db()->first('SELECT * FROM return_requests WHERE id = ?', [(int) $p['id']]);
            if (($p['to'] ?? '') !== 'refunded' || !$rr || $rr['type'] !== 'return') {
                return;
            }
            $amount = Refunds::itemShare($app, (int) $rr['order_item_id'], (int) $rr['qty']);
            $app->container->get('refunds')->refund((int) $rr['order_id'], $amount, 'İade: ' . $rr['reason'], 'return', 'return:' . $rr['id']);
        }, 50);
        $ev = $app->events();

        // Yönetim panosu: mağazanın sipariş almasını engelleyen ya da yanlış gösteren ayarlar
        $ev->on('admin.dashboard.warnings', function (array $w) use ($app) {
            if (!$app->container->get('payments')->enabled()) {
                $w[] = ['level' => 'error', 'message' => 'Açık ödeme yöntemi yok: müşteriler ödeme adımında "Şu an ödeme alınamıyor" görüyor ve sipariş veremiyor. Ayarlar › Ödeme: PayTR ya da Ödeme: iyzico bölümünden bilgileri girip açın.', 'url' => '/yonetim/ayarlar'];
            }
            if (setting_float('store.free_shipping_limit') > 0 && setting_float('store.shipping_fee') <= 0) {
                $w[] = ['level' => 'warning', 'message' => 'Kargo ücreti girilmemiş (0): ücretsiz kargo sınırının altındaki siparişlerde de kargo ücretsiz hesaplanıyor. Ayarlar › Vitrin › Kargo ücreti (TL) alanına ör. 79,90 yazın.', 'url' => '/yonetim/ayarlar'];
            }
            return $w;
        });
        $ev->on('storefront.cart_count', fn(int $n) => $app->session()->get('shop.cart') || $app->session()->get('shop.customer') ? $app->container->get('cart')->count() : $n);

        $ev->on('admin.settings.sections', function (array $sections) {
            $sections[] = ['title' => 'Satış', 'fields' => [
                ['key' => 'shop.order_prefix', 'label' => 'Sipariş numarası ön eki', 'type' => 'text', 'help' => 'Varsayılan: RFM (ör. RFM100245)'],
                ['key' => 'shop.unpaid_cancel_hours', 'label' => 'Ödemesi tamamlanmayan kartlı siparişi kaç saat sonra iptal et', 'type' => 'number', 'help' => 'Stok geri eklenir. Varsayılan: 2'],
                ['key' => 'shop.points_enabled', 'label' => 'Rafımda puanı açık', 'type' => 'bool', 'default' => '1'],
                ['key' => 'shop.points_percent', 'label' => 'Teslim edilen siparişte kazanılan puan (%)', 'type' => 'number', 'help' => '1 puan = 1 TL. Varsayılan: 1'],
                ['key' => 'shop.guest_checkout', 'label' => 'Üye olmadan alışverişe izin ver', 'type' => 'bool'],
                ['key' => 'pay.order', 'label' => 'Ödeme yöntemlerinin sırası', 'type' => 'text', 'help' => 'Varsayılan: iyzico,paytr'],
            ]];
            $smsFields = [];
            foreach (OrderSms::EVENTS as $k => $l) {
                $smsFields[] = ['key' => 'shop.sms_' . $k, 'label' => 'SMS: ' . $l, 'type' => 'bool', 'default' => '1',
                    'help' => $k === 'paid' ? 'Bilgilendirme SMS\'leri açık bir SMS firması varsa gider (Müşteri iletişimi › SMS firmaları). Ticari ileti değildir.' : ''];
            }
            $sections[] = ['title' => 'Sipariş SMS\'leri', 'fields' => $smsFields];
            return $sections;
        });

        $ev->on('admin.dashboard.cards', function (array $cards) use ($app) {
            $db = $app->db();
            $today = date('Y-m-d 00:00:00');
            $n = (int) $db->value("SELECT COUNT(*) FROM orders WHERE created_at >= ? AND status != 'cancelled'", [$today]);
            $sum = (float) $db->value("SELECT COALESCE(SUM(grand_total), 0) FROM orders WHERE created_at >= ? AND payment_status = 'paid'", [$today]);
            $todo = (int) $db->value("SELECT COUNT(*) FROM orders WHERE status = 'processing'");
            $returns = (int) $db->value("SELECT COUNT(*) FROM return_requests WHERE status = 'requested'");
            $cards[] = ['label' => 'Bugünkü sipariş', 'value' => (string) $n, 'hint' => money($sum) . ' tahsil edildi', 'url' => '/yonetim/siparisler', 'order' => 1];
            $cards[] = ['label' => 'Hazırlanacak sipariş', 'value' => (string) $todo, 'url' => '/yonetim/siparisler?durum=processing', 'tone' => $todo ? 'warn' : 'ok', 'hint' => $todo ? 'Kargoya verin' : 'Tamam', 'order' => 2];
            $cards[] = ['label' => 'İade/değişim talebi', 'value' => (string) $returns, 'url' => '/yonetim/iadeler?durum=requested', 'tone' => $returns ? 'warn' : 'ok', 'order' => 4];
            return $cards;
        });

        $app->scheduler()->every('shop.cancel_unpaid', 15, fn() => $app->container->get('orders')->cancelExpired());
        // 30 günden eski, boş ya da misafir sepetlerini temizle
        $app->scheduler()->every('shop.cleanup_carts', 24 * 60, function () use ($app) {
            $old = date('Y-m-d H:i:s', time() - 30 * 86400);
            $app->db()->query('DELETE FROM cart_items WHERE cart_id IN (SELECT id FROM carts WHERE updated_at < ? AND customer_id = 0)', [$old]);
            $app->db()->query('DELETE FROM carts WHERE updated_at < ? AND customer_id = 0', [$old]);
        });
    }

    public function routes(Router $r, App $app): void
    {
        $r->get('/sepet', [CartController::class, 'show'])->name('cart');
        $r->post('/sepet/ekle', [CartController::class, 'add'])->middleware('throttle:60,60');
        $r->post('/sepet/guncelle', [CartController::class, 'update']);
        $r->post('/sepet/sil/{id:int}', [CartController::class, 'remove']);
        $r->get('/sepet/ozet', [CartController::class, 'summary']);

        $r->get('/odeme', [CheckoutController::class, 'form'])->name('checkout');
        $r->post('/odeme', [CheckoutController::class, 'place'])->middleware('throttle:10,60');
        $r->add(['GET', 'POST'], '/odeme/sonuc/{code}', [CheckoutController::class, 'paymentReturn'])->middleware('nocsrf', 'nosession');
        $r->post('/odeme/bildirim/{code}', [CheckoutController::class, 'paymentNotify'])->middleware('nocsrf', 'nosession');
        $r->get('/siparis/{token}', [CheckoutController::class, 'show'])->name('order');
        $r->get('/siparis/{token}/ode', [CheckoutController::class, 'pay']);
        $r->get('/siparis/{token}/belge/{kind}', [CheckoutController::class, 'orderDocument']);
        $r->get('/siparis/{token}/iade/{id:int}/kanit/{n:int}', [CheckoutController::class, 'returnEvidence']);
        $r->get('/odeme/sozlesme/{kind}', [CheckoutController::class, 'cartDocument']);
        $r->post('/siparis/{token}/iade', [CheckoutController::class, 'requestReturn'])->middleware('throttle:10,600');
        $r->get('/siparis-takip', [CheckoutController::class, 'trackForm'])->name('track');
        $r->post('/siparis-takip', [CheckoutController::class, 'track'])->middleware('throttle:10,600');

        $r->get('/hesabim', [AccountController::class, 'dashboard'])->name('account');
        $r->get('/hesabim/giris', [AccountController::class, 'loginForm']);
        $r->post('/hesabim/giris', [AccountController::class, 'login']);
        $r->get('/hesabim/kayit', [AccountController::class, 'registerForm']);
        $r->post('/hesabim/kayit', [AccountController::class, 'register'])->middleware('throttle:5,600');
        $r->post('/hesabim/cikis', [AccountController::class, 'logout']);
        $r->get('/hesabim/sifremi-unuttum', [AccountController::class, 'forgotForm']);
        $r->post('/hesabim/sifremi-unuttum', [AccountController::class, 'forgot']);
        $r->get('/hesabim/sifre-yenile/{token}', [AccountController::class, 'resetForm']);
        $r->post('/hesabim/sifre-yenile/{token}', [AccountController::class, 'reset']);
        $r->get('/hesabim/adresler', [AccountController::class, 'addresses']);
        $r->post('/hesabim/adresler', [AccountController::class, 'saveAddress']);
        $r->post('/hesabim/adresler/{id:int}/sil', [AccountController::class, 'deleteAddress']);
        $r->get('/hesabim/verilerim', [AccountController::class, 'privacy']);
        $r->post('/hesabim/verilerim/indir', [AccountController::class, 'exportData'])->middleware('throttle:5,600');
        $r->post('/hesabim/verilerim/sil', [AccountController::class, 'deleteAccount'])->middleware('throttle:5,600');
        $r->get('/hesabim/bildirimler', [AccountController::class, 'notifications']);
        $r->post('/hesabim/bildirimler', [AccountController::class, 'saveNotifications']);
        $r->get('/hesabim/bilgiler', [AccountController::class, 'profile']);
        $r->post('/hesabim/bilgiler', [AccountController::class, 'saveProfile']);
        $r->get('/favoriler', [AccountController::class, 'favorites'])->name('favorites');
        $r->post('/favoriler/{id:int}', [AccountController::class, 'toggleFavorite']);
        $r->get('/hesabim/listelerim', [ListsController::class, 'index']);
        $r->post('/hesabim/listelerim', [ListsController::class, 'create'])->middleware('throttle:30,600');
        $r->get('/hesabim/listelerim/{id:int}', [ListsController::class, 'show']);
        $r->post('/hesabim/listelerim/{id:int}', [ListsController::class, 'update']);
        $r->post('/hesabim/listelerim/{id:int}/sil', [ListsController::class, 'delete']);
        $r->post('/hesabim/listelerim/{id:int}/ekle', [ListsController::class, 'add'])->middleware('throttle:120,600');
        $r->post('/hesabim/listelerim/{id:int}/cikar/{product:int}', [ListsController::class, 'remove']);
        $r->get('/liste/{token}', [ListsController::class, 'shared']);

        $r->group('/yonetim/siparisler', ['auth', 'perm:shop.orders'], function (Router $r) {
            $r->get('/', [OrdersController::class, 'index'])->name('admin.orders');
            $r->get('/disa-aktar', [OrdersController::class, 'export']);
            $r->get('/{id:int}', [OrdersController::class, 'show']);
            $r->post('/{id:int}', [OrdersController::class, 'update']);
            $r->post('/{id:int}/odendi', [OrdersController::class, 'markPaid']);
            $r->post('/{id:int}/eposta', [OrdersController::class, 'resend']);
        });
        $r->group('/yonetim/musteriler', ['auth', 'perm:shop.customers'], function (Router $r) {
            $r->get('/', [CustomersController::class, 'index'])->name('admin.customers');
            $r->get('/yeni', [CustomersController::class, 'create']);
            $r->post('/yeni', [CustomersController::class, 'store']);
            $r->post('/{id:int}/sil', [CustomersController::class, 'remove']);
            $r->get('/{id:int}', [CustomersController::class, 'show']);
            $r->post('/{id:int}', [CustomersController::class, 'update']);
        });
        $r->group('/yonetim/iadeler', ['auth', 'perm:shop.returns'], function (Router $r) {
            $r->get('/', [ReturnsController::class, 'index'])->name('admin.returns');
            $r->post('/{id:int}', [ReturnsController::class, 'update']);
            $r->get('/{id:int}/foto/{n:int}', [ReturnsController::class, 'photo']);
        });
        $r->group('/yonetim/para-iadeleri', ['auth', 'perm:shop.returns'], function (Router $r) {
            $r->get('', [\Sp\Modules\Shop\Admin\RefundsController::class, 'index']);
            $r->post('/{id:int}/yapildi', [\Sp\Modules\Shop\Admin\RefundsController::class, 'done']);
            $r->post('/{id:int}/tekrar', [\Sp\Modules\Shop\Admin\RefundsController::class, 'retry']);
        });

        // REST API (ör. muhasebe/ERP entegrasyonu)
        $r->group('/api/v1', ['api:orders:read'], function (Router $r) use ($app) {
            $r->get('/orders', function (Request $q) use ($app) {
                $since = $q->str('updated_since');
                $rows = $app->db()->all('SELECT id FROM orders' . ($since !== '' ? ' WHERE updated_at >= ?' : '') . ' ORDER BY id DESC LIMIT 100', $since !== '' ? [$since] : []);
                return Response::json(['data' => array_map(fn($x) => self::present($app->container->get('orders')->find((int) $x['id'])), $rows)]);
            });
            $r->get('/orders/{id:int}', function (Request $q) use ($app) {
                $o = $app->container->get('orders')->find((int) $q->param('id'));
                return $o ? Response::json(['data' => self::present($o)]) : Response::json(['error' => 'Sipariş bulunamadı.'], 404);
            });
        });
        $r->group('/api/v1', ['api:orders:write'], function (Router $r) use ($app) {
            $r->add(['PATCH', 'POST'], '/orders/{id:int}/status', function (Request $q) use ($app) {
                $j = $q->json();
                $err = $app->container->get('orders')->setStatus((int) $q->param('id'), (string) ($j['status'] ?? ''), (string) ($j['note'] ?? ''), (bool) ($j['notify'] ?? true), 0,
                    array_intersect_key($j, ['carrier' => 1, 'tracking_number' => 1]));
                return $err ? Response::json(['error' => $err], 422) : Response::json(['data' => self::present($app->container->get('orders')->find((int) $q->param('id')))]);
            });
        });
    }

    /** @param array<string, mixed>|null $o @return array<string, mixed> */
    public static function present(?array $o): array
    {
        if (!$o) {
            return [];
        }
        unset($o['track_token'], $o['ip'], $o['user_agent'], $o['payment_data'], $o['shipping_address'], $o['billing_address'], $o['admin_note']);
        foreach (['subtotal', 'discount_total', 'shipping_total', 'fee_total', 'tax_total', 'grand_total'] as $k) {
            $o[$k] = (float) $o[$k];
        }
        return $o;
    }

    public function boot(App $app): void
    {
        $app->view()->share('shopCustomer', fn() => $app->container->get('customers')->current());
    }

    public function adminMenu(): array
    {
        return [
            ['label' => 'Siparişler', 'url' => '/yonetim/siparisler', 'icon' => 'box', 'permission' => 'shop.orders', 'order' => 10, 'group' => 'Satış'],
            ['label' => 'Müşteriler', 'url' => '/yonetim/musteriler', 'icon' => 'users', 'permission' => 'shop.customers', 'order' => 11, 'group' => 'Satış'],
            ['label' => 'İade ve değişim', 'url' => '/yonetim/iadeler', 'icon' => 'redirect', 'permission' => 'shop.returns', 'order' => 12, 'group' => 'Satış'],
            ['label' => 'Para iadeleri', 'url' => '/yonetim/para-iadeleri', 'icon' => 'card', 'permission' => 'shop.returns', 'order' => 13, 'group' => 'Satış'],
        ];
    }
}
