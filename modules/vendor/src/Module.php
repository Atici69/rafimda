<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;
use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;
use Sp\Modules\Vendor\Admin\CommissionController;
use Sp\Modules\Vendor\Admin\ComplaintsController as AdminComplaintsController;
use Sp\Modules\Vendor\Panel\ComplaintsController as PanelComplaintsController;
use Sp\Modules\Vendor\Admin\PayoutsController;
use Sp\Modules\Vendor\Admin\ProductsController as AdminProductsController;
use Sp\Modules\Vendor\Admin\SubOrdersController;
use Sp\Modules\Vendor\Admin\VendorsController;
use Sp\Modules\Vendor\Panel\AuthController;
use Sp\Modules\Vendor\Panel\DashboardController;
use Sp\Modules\Vendor\Panel\FinanceController;
use Sp\Modules\Vendor\Panel\OrdersController;
use Sp\Modules\Vendor\Panel\ProductsController;
use Sp\Modules\Vendor\Panel\StaffController;
use Sp\Modules\Vendor\Panel\StoreSettingsController;
use Sp\Modules\Vendor\Panel\SecurityController as PanelSecurityController;
use Sp\Modules\Vendor\Panel\BulkController;
use Sp\Modules\Vendor\Panel\ReturnsController as PanelReturnsController;
use Sp\Modules\Vendor\Admin\ReconciliationController;
use Sp\Modules\Vendor\Admin\ReviewsController as AdminReviewsController;
use Sp\Modules\Vendor\Admin\CommissionInvoicesController;
use Sp\Modules\Vendor\Admin\ComplianceController as AdminComplianceController;
use Sp\Modules\Vendor\Admin\ReportsController as AdminReportsController;
use Sp\Modules\Vendor\Panel\ReportsController as PanelReportsController;
use Sp\Modules\Vendor\Panel\ComplianceController as PanelComplianceController;
use Sp\Modules\Vendor\Panel\QuestionsController as PanelQuestionsController;
use Sp\Modules\Vendor\Panel\ReviewsController as PanelReviewsController;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $c = $app->container;
        $c->set('vendors', fn() => new Vendors($app));
        $c->set('vendor.auth', fn() => new VendorAuth($app));
        $c->set('vendor.commission', fn() => new Commission($app));
        $c->set('vendor.split', fn() => new Split($app));
        $c->set('vendor.ledger', fn() => new Ledger($app));
        $c->set('vendor.mail', fn() => new VendorMail($app));
        $c->set('vendor.package_shipping', fn() => new PackageShipping($app));
        $c->set('vendor.locks', fn() => new ProductLocks($app));
        $c->set('vendor.brands', fn() => new BrandRequests($app));
        $c->set('vendor.alerts', fn() => new RiskAlerts($app));
        $app->events()->on('product.price_changed', fn(array $p) => $app->container->get('vendor.alerts')->onPriceChanged($p));
        $app->scheduler()->every('vendor.growth_alerts', 1440, fn() => $app->container->get('vendor.alerts')->scanGrowth());
        $c->set('vendor.invites', fn() => new Invites($app));
        $c->set('vendor.complaints', fn() => new Complaints($app));
        $c->set('vendor.security', fn() => new Security($app));
        $c->set('vendor.bulk', fn() => new BulkImport($app));
        $c->set('vendor.cancel', fn() => new Cancellations($app));
        $c->set('vendor.reconciliation', fn() => new Reconciliation($app));
        $c->set('vendor.questions', fn() => new SellerQuestions($app));
        $c->set('vendor.reviews', fn() => new SellerReviews($app));
        $c->set('vendor.buybox', fn() => new Buybox($app));
        $c->set('vendor.disputes', fn() => new Disputes($app));
        $c->set('vendor.showcase', fn() => new Showcase($app));
        $c->set('vendor.messages', fn() => new OrderMessages($app));
        $c->set('vendor.followers', fn() => new Followers($app));
        $c->set('vendor.scores', fn() => new Scores($app));
        $c->set('vendor.finance', fn() => new Finance($app));
        $c->set('vendor.compliance', fn() => new Compliance($app));
        $c->set('vendor.reports', fn() => new Reports($app));
        $c->set('vendor.worklist', fn() => new Worklist($app));
        $c->set('vendor.commission_invoices', fn() => new CommissionInvoices($app));
        $c->set('vendor.analytics', fn() => new VendorAnalytics($app));
        $c->set('vendor.store_design', fn() => new StoreDesign($app));

        // Satıcı paneli ara katmanları: giriş ve rol izni
        $app->middleware('vendor', function (Request $r, callable $next) use ($app) {
            if (!$app->container->get('vendor.auth')->user()) {
                if ($r->wantsJson()) {
                    throw new HttpException(401);
                }
                return Response::redirect(url('/satici-paneli/giris?donus=' . rawurlencode($r->path)));
            }
            // Yönetimin eklediği satıcı: sözleşmeyi ilk girişte kendisi onaylar
            $v = $app->container->get('vendor.auth')->user()['vendor'] ?? [];
            if (($v['contract_version'] ?? '') === Vendors::CONTRACT_PENDING && $r->path !== '/satici-paneli/sozlesme') {
                if ($r->wantsJson()) {
                    throw new HttpException(403, 'Önce satıcı sözleşmesini onaylayın.');
                }
                return Response::redirect(url('/satici-paneli/sozlesme'));
            }
            return $next($r);
        });
        $app->middleware('vendorperm', function (Request $r, callable $next, string $perm) use ($app) {
            $auth = $app->container->get('vendor.auth');
            if (!$auth->can($perm)) {
                throw new HttpException(403, 'Bu bölüm için yetkiniz yok. Mağaza sahibinden yetki isteyin.');
            }
            if (($auth->user()['vendor']['status'] ?? '') !== 'approved' && in_array($perm, ['products', 'staff'], true)) {
                throw new HttpException(403, 'Mağazanız onaylanınca bu bölüm açılır.');
            }
            return $next($r);
        });

        $ev = $app->events();
        $ev->on('http.request', fn() => $app->container->has('vendor.auth') ? $app->container->get('vendor.auth')->forget() : null);

        // Satıcısı belirtilmeden eklenen ürünler (yönetim paneli, XML/Excel aktarımı) Rafımda'nın kendi mağazasına aittir
        $ev->on('product.created', function (array $p) use ($app) {
            $db = $app->db();
            if (!(int) $db->value('SELECT vendor_id FROM products WHERE id = ?', [$p['id']])) {
                $db->update('products', ['vendor_id' => $app->container->get('vendors')->platformId()], ['id' => $p['id']]);
            }
        }, 1);

        // Yönetimin XML/Excel aktarımı aynı barkod ya da stok koduyla bir satıcının ürününe yazmasın
        $ev->on('importer.owns_product', fn(bool $ok, array $p) => $ok && (int) $app->db()->value('SELECT vendor_id FROM products WHERE id = ?', [$p['product_id']]) === $app->container->get('vendors')->platformId());

        // Kargo: satıcı başına ayrı paket ve ayrı ücret (ücretsiz kargo sınırı paket başına). Kupon kuralı (öncelik 20) bundan sonra çalışır.
        $ev->on('shop.cart.shipping', function (float $fee, array $ctx) use ($app) {
            if (!$ctx['items']) {
                return 0.0;
            }
            return round(array_sum(array_column($app->container->get('vendor.split')->groupCart($ctx['items']), 'shipping')), 2);
        }, 15);

        // Sipariş bölme ve durum eşitleme
        $ev->on('order.created', fn(array $p) => $app->container->get('vendor.split')->split((int) $p['id']), 5);
        $ev->on('shipment.package_status', fn(array $p) => $app->container->get('vendor.package_shipping')->onStatus($p));
        // müşteriye paket başına SMS: kargoya verildi (takip no), teslim edildi, iptal
        $ev->on('vendor.order_status', function (array $p) use ($app) {
            if (!$app->container->has('shop.order_sms') || !in_array($p['to'], ['shipped', 'delivered', 'cancelled'], true)) {
                return;
            }
            $vo = $app->db()->first('SELECT number, tracking_number, carrier FROM vendor_orders WHERE id = ?', [$p['id']]);
            $app->container->get('shop.order_sms')->send((int) $p['order_id'], $p['to'], ['package' => (string) $vo['number'], 'tracking' => (string) $vo['tracking_number'],
                'carrier' => (string) $app->events()->filter('shop.carrier_label', (string) $vo['carrier'], ['code' => (string) $vo['carrier']])]);
        });
        $ev->on('shipping.order_by_packages', fn(bool $v, array $ctx) => $v || (bool) $app->db()->value('SELECT id FROM vendor_orders WHERE order_id = ? LIMIT 1', [$ctx['order_id']]));
        // otomatik gönderi açıksa Rafımda'nın kendi mağazasının paketi ödeme alınınca kendiliğinden gönderilir (gönderen: mağaza ayarları)
        $ev->on('order.paid', function (array $p) use ($app) {
            if (setting('shipping.auto_create') !== '1') {
                return;
            }
            $ps = $app->container->get('vendor.package_shipping');
            if (!$ps->available()) {
                return;
            }
            $split = $app->container->get('vendor.split');
            foreach ($app->db()->all("SELECT vo.id, vo.vendor_id, vo.status FROM vendor_orders vo JOIN vendors v ON v.id = vo.vendor_id
                WHERE vo.order_id = ? AND v.is_platform = 1 AND vo.status IN ('pending', 'processing')", [$p['id']]) as $vo) {
                if ($vo['status'] === 'pending') {
                    $split->setStatus((int) $vo['id'], 'processing', ['by' => 'system']);
                }
                $ps->create((int) $vo['id'], (int) $vo['vendor_id']);
            }
        }, 50);
        $ev->on('order.paid', fn(array $p) => $app->container->get('vendor.split')->onPaid((int) $p['id']), 5);
        $ev->on('order.status_changed', fn(array $p) => $app->container->get('vendor.split')->cascade($p));
        $ev->on('shop.restock_item', fn(bool $ok, array $ctx) => $ok && (int) ($ctx['item']['vendor_restocked'] ?? 0) !== 1);
        $ev->on('return.updated', function (array $p) use ($app) {
            if (($p['to'] ?? '') === 'refunded' && ($p['from'] ?? '') !== 'refunded' && $p['request']['type'] !== 'exchange') {
                $app->container->get('vendor.ledger')->refundItem((int) $p['id'], (int) $p['request']['order_item_id'], (int) $p['request']['qty'], $app->auth()->id());
            }
        });

        // Vitrin: ürün sayfasında satıcı kutusu ve aynı ürünü satan diğer satıcılar
        $ev->on('storefront.product_after_buy', function (array $blocks, array $ctx) use ($app) {
            $p = $ctx['product'];
            $v = $app->container->get('vendors')->find((int) ($p['vendor_id'] ?? 0));
            $cust = $app->container->has('customers') ? $app->container->get('customers')->id() : 0;
            $blocks[] = $app->view()->render('vendor::store/product-seller', [
                'v' => $v, 'p' => $p, 'others' => $app->container->get('vendor.buybox')->offers((int) $p['id']), 'rating' => $v ? (new StoreQuery($app))->rating((int) $v['id']) : null,
                'badges' => $v ? $app->container->get('vendors')->badges($v, (int) ($p['brand_id'] ?? 0)) : [],
                'following' => $v && $cust ? $app->container->get('vendor.followers')->follows((int) $v['id'], $cust) : false,
                'estimate' => $v && !empty($ctx['in_stock']) ? Delivery::estimate(Delivery::shipDays($p, $v)) : null,
            ]);
            return $blocks;
        });
        // tek ürün sayfasında çok satıcı: aynı ürünün bütün sayfaları arama motoruna öne çıkan teklifin adresini gösterir
        $ev->on('storefront.product_canonical', function (string $url, array $ctx) use ($app) {
            $win = $app->container->get('vendor.buybox')->winner((int) $ctx['product']['id']);
            if ($win === (int) $ctx['product']['id']) {
                return $url;
            }
            $w = $app->db()->first('SELECT id, slug FROM products WHERE id = ?', [$win]);
            return $w ? \Sp\Modules\Catalog\Catalog::productUrl($w) : $url;
        });
        // Sepet: birden çok satıcı varsa paket paket kargo
        $ev->on('storefront.cart_summary', function (array $blocks) use ($app) {
            $items = array_values(array_filter($app->container->get('cart')->items(), fn($i) => $i['problem'] === ''));
            $groups = $items ? $app->container->get('vendor.split')->groupCart($items) : [];
            if (count($groups) > 1) {
                $blocks[] = $app->view()->render('vendor::store/cart-packages', ['groups' => $groups]);
            }
            return $blocks;
        });
        $ev->on('storefront.sitemap_urls', function (array $urls) use ($app) {
            foreach ($app->db()->all("SELECT slug, updated_at FROM vendors WHERE status = 'approved'") as $v) {
                $urls[] = [url('/magaza/' . $v['slug']), (string) $v['updated_at'], '0.6'];
            }
            return $urls;
        });

        // Yönetim: sipariş ekranında paketler, ürün formunda satıcı ve ürün komisyonu
        $ev->on('shop.admin.order_panels', function (array $panels, array $ctx) use ($app) {
            $subs = $app->container->get('vendor.split')->forOrder((int) $ctx['order']['id']);
            if ($subs) {
                $panels[] = $app->view()->render('vendor::admin/order-panel', ['subs' => $subs, 'carriers' => (array) $app->events()->filter('shop.carriers', [])]);
            }
            return $panels;
        });
        $ev->on('catalog.product_form.panels', function (array $panels, array $ctx) use ($app) {
            $p = $ctx['product'];
            if ($p && $app->auth()->can('vendor.products')) {
                $panels[] = $app->view()->render('vendor::admin/product-panel', [
                    'p' => $p, 'v' => $app->container->get('vendors')->find((int) ($p['vendor_id'] ?? 0)),
                    'categoryRate' => $app->container->get('vendor.commission')->rateForCategory((int) $p['category_id']),
                ]);
            }
            return $panels;
        });
        $ev->on('catalog.product_form.saved', function (array $p) use ($app) {
            $r = $p['request'];
            if (!$app->auth()->can('vendor.products') || !array_key_exists('vendor_commission_rate', $r->post)) {
                return;
            }
            $raw = trim((string) $r->post['vendor_commission_rate']);
            $rate = $raw === '' ? -1.0 : (parse_number($raw) ?? -1.0);
            $app->db()->update('products', ['commission_rate' => $rate < 0 ? -1 : min(100.0, $rate)], ['id' => $p['id']]);
        });
        $ev->on('admin.dashboard.cards', function (array $cards) use ($app) {
            $db = $app->db();
            $apps = (int) $db->value("SELECT COUNT(*) FROM vendors WHERE status = 'pending'");
            $prods = (int) $db->value("SELECT COUNT(*) FROM products WHERE approval_status = 'pending'");
            $cards[] = ['label' => 'Satıcı başvurusu', 'value' => (string) $apps, 'url' => '/yonetim/saticilar?durum=pending', 'tone' => $apps ? 'warn' : 'ok', 'hint' => $apps ? 'İnceleyin' : 'Bekleyen yok', 'order' => 5];
            $open = (int) $db->value("SELECT COUNT(*) FROM complaints WHERE status IN ('open','answered')");
            $cards[] = ['label' => 'Yanıt bekleyen şikâyet', 'value' => (string) $open, 'url' => '/yonetim/sikayetler', 'tone' => $open ? 'warn' : 'ok', 'order' => 7];
            $noInv = (int) $db->value("SELECT COUNT(*) FROM vendor_orders vo JOIN vendors v ON v.id = vo.vendor_id WHERE vo.status IN ('shipped','delivered')
                AND vo.invoice_path = '' AND vo.invoice_url = '' AND v.is_platform = 0 AND vo.shipped_at < ?", [date('Y-m-d H:i:s', time() - 3 * 86400)]);
            if ($noInv) {
                $cards[] = ['label' => '3 günü geçen faturasız satıcı paketi', 'value' => (string) $noInv, 'url' => '/yonetim/komisyon-faturalari', 'tone' => 'warn', 'order' => 9];
            }
            $br = (int) $db->value('SELECT COUNT(*) FROM brands WHERE requested_by > 0 AND active = 0');
            if ($br) {
                $cards[] = ['label' => 'Marka talebi', 'value' => (string) $br, 'url' => '/yonetim/marka-talepleri', 'tone' => 'warn', 'order' => 8];
            }
            $al = (int) $db->value("SELECT COUNT(*) FROM vendor_alerts WHERE status = 'open'");
            if ($al) {
                $cards[] = ['label' => 'Risk uyarısı', 'value' => (string) $al, 'url' => '/yonetim/risk-uyarilari', 'tone' => 'warn', 'order' => 8];
            }
            $ba = (int) $db->value("SELECT COUNT(*) FROM brand_authorizations WHERE status = 'pending'");
            if ($ba) {
                $cards[] = ['label' => 'Marka yetki başvurusu', 'value' => (string) $ba, 'url' => '/yonetim/marka-yetkileri', 'tone' => 'warn', 'order' => 8];
            }
            $rv = (int) $db->value("SELECT COUNT(*) FROM vendor_reviews WHERE status = 'pending'");
            if ($rv) {
                $cards[] = ['label' => 'Onay bekleyen satıcı yorumu', 'value' => (string) $rv, 'url' => '/yonetim/satici-degerlendirmeleri', 'tone' => 'warn', 'order' => 8];
            }
            $cards[] = ['label' => 'Onay bekleyen ürün', 'value' => (string) $prods, 'url' => '/yonetim/satici-urunleri?durum=pending', 'tone' => $prods ? 'warn' : 'ok', 'order' => 6];
            return $cards;
        });
        // ayın başında önceki ayın komisyon faturaları (her gün denenir, aynı dönem ikinci kez oluşmaz)
        $app->scheduler()->every('vendor.commission_invoices', 1440, fn() => $app->container->get('vendor.commission_invoices')->monthly());
        // pazaryerinde Rafımda'nın müşteri faturası yalnızca kendi sattığı ürünleri ve kendi paketinin kargosunu kapsar
        $ev->on('invoice.order_scope', function (array $pair) use ($app) {
            [$o, $items] = $pair;
            $platform = $app->container->get('vendors')->platformId();
            $mine = array_values(array_filter($items, fn($i) => in_array((int) ($i['vendor_id'] ?? 0), [0, $platform], true) && (int) ($i['cancelled'] ?? 0) === 0));
            if (count($mine) === count($items)) {
                return $pair;
            }
            $gross = array_sum(array_map(fn($i) => (float) $i['line_total'], $items));
            $own = array_sum(array_map(fn($i) => (float) $i['line_total'], $mine));
            $share = $gross > 0 ? $own / $gross : 0.0;
            $o['discount_total'] = round(((float) $o['discount_total'] + (int) ($o['points_used'] ?? 0)) * $share, 2);
            $o['points_used'] = 0;
            $o['shipping_total'] = round((float) $app->db()->value('SELECT COALESCE(SUM(shipping_total), 0) FROM vendor_orders WHERE order_id = ? AND vendor_id = ?', [(int) $o['id'], $platform]), 2);
            $o['grand_total'] = round($own - $o['discount_total'] + $o['shipping_total'] + (float) ($o['fee_total'] ?? 0), 2);
            return [$o, $mine];
        });
        // vitrin filtreleri: satıcı (?satici[]=3) ve hızlı kargo (?hizli=1: 1 iş gününde kargoda)
        $ev->on('storefront.listing_filters', function (array $f, array $ctx) {
            $ids = array_values(array_filter(array_map('intval', (array) ($ctx['query']['satici'] ?? []))));
            if ($ids && empty($ctx['base']['vendor'])) {
                $f['vendors'] = array_slice($ids, 0, 20);
            }
            if (($ctx['query']['hizli'] ?? '') === '1') {
                $f['max_ship_days'] = 1;
            }
            if (($ctx['query']['basarili'] ?? '') === '1' && empty($ctx['base']['vendor'])) {
                $top = app()->container->get('vendors')->topSellerIds();
                $f['vendors'] = !empty($f['vendors']) ? array_values(array_intersect($f['vendors'], $top)) : $top;
                $f['vendors'] = $f['vendors'] ?: [-1];
            }
            return $f;
        });
        $ev->on('catalog.query_conditions', function (array $pair, array $f) {
            [$where, $p] = $pair;
            if (!empty($f['vendors'])) {
                $where[] = 'p.vendor_id IN (' . implode(',', array_map('intval', (array) $f['vendors'])) . ')';
            }
            // vitrin: hiç onaylanmamış (onay bekleyen, taslak, reddedilen) satıcı ürünü yayında olsa bile listelenmez ve sayılmaz
            if (!array_key_exists('active', $f) || $f['active'] === true) {
                $where[] = "(p.approval_status = 'approved' OR p.approved_at IS NOT NULL) AND p.approval_status <> 'locked'";
                // aynı barkodlu ürünlerden yalnızca öne çıkan teklif listelenir (mağaza sayfası satıcının kendi ürünlerini gösterir)
                if (empty($f['vendors']) && empty($f['vendor'])) {
                    $where[] = 'p.buybox = 1';
                }
                // satıcılara kapalı kategorideki satıcı ürünleri vitrinden çekilir (Rafımda'nın kendi ürünleri kalır)
                if (Compliance::bannedCategories() && ($tree = app()->container->get('vendor.compliance')->bannedCategoryTree())) {
                    $where[] = '(p.category_id NOT IN (' . implode(',', $tree) . ') OR p.vendor_id = ' . (int) app()->container->get('vendors')->platformId() . ')';
                }
            }
            if (!empty($f['max_ship_days'])) {
                $where[] = '(CASE WHEN p.ship_days > 0 THEN p.ship_days ELSE COALESCE((SELECT sv.ship_days FROM vendors sv WHERE sv.id = p.vendor_id), 2) END) <= :msd';
                $p['msd'] = max(1, (int) $f['max_ship_days']);
            }
            return [$where, $p];
        });
        $ev->on('storefront.listing_facets', function (array $facets, array $ctx) use ($app) {
            $q = $ctx['query'];
            $html = '<section><h3>Kargo</h3><label><input type="checkbox" name="hizli" value="1"' . (($q['hizli'] ?? '') === '1' ? ' checked' : '') . '> Hızlı kargo (1 iş gününde kargoda)</label></section>';
            if (empty($ctx['base']['vendor'])) {
                $html .= '<section><h3>Satıcı tipi</h3><label><input type="checkbox" name="basarili" value="1"' . (($q['basarili'] ?? '') === '1' ? ' checked' : '') . '> Başarılı satıcılar</label></section>';
            }
            if (empty($ctx['base']['vendor'])) {
                $count = [];
                foreach ($ctx['rows'] as $row) {
                    $vid = (int) ($row['vendor_id'] ?? 0);
                    $count[$vid] = ($count[$vid] ?? 0) + 1;
                }
                unset($count[0]);
                if (count($count) > 1) {
                    $sel = array_map('intval', (array) ($q['satici'] ?? []));
                    $vendors = $app->db()->all('SELECT id, name, score FROM vendors WHERE id IN (' . implode(',', array_keys($count)) . ") AND status = 'approved' ORDER BY name");
                    $html .= '<section class="facet-seller"><h3>Satıcı</h3><div class="facet-list">';
                    foreach ($vendors as $v) {
                        $html .= '<label><input type="checkbox" name="satici[]" value="' . (int) $v['id'] . '"' . (in_array((int) $v['id'], $sel, true) ? ' checked' : '') . '> '
                            . e($v['name']) . ($v['score'] !== null ? ' <span class="muted">' . e(Scores::format((float) $v['score'])) . '</span>' : '') . '</label>';
                    }
                    $html .= '</div></section>';
                }
            }
            $facets[] = $html;
            return $facets;
        });
        $ev->on('storefront.listing_chips', function (array $chips, array $ctx) use ($app) {
            $q = $ctx['query'];
            unset($q['sayfa']);
            $ids = array_values(array_filter(array_map('intval', (array) ($q['satici'] ?? []))));
            if ($ids) {
                foreach ($app->db()->all('SELECT id, name FROM vendors WHERE id IN (' . implode(',', array_slice($ids, 0, 20)) . ')') as $v) {
                    $qq = $q;
                    $qq['satici'] = array_values(array_diff(array_map('intval', (array) $q['satici']), [(int) $v['id']]));
                    if (!$qq['satici']) {
                        unset($qq['satici']);
                    }
                    $chips[] = ['label' => 'Satıcı: ' . $v['name'], 'url' => '?' . http_build_query($qq)];
                }
            }
            if (($q['hizli'] ?? '') === '1') {
                $qq = $q;
                unset($qq['hizli']);
                $chips[] = ['label' => 'Hızlı kargo', 'url' => '?' . http_build_query($qq)];
            }
            if (($q['basarili'] ?? '') === '1') {
                $qq = $q;
                unset($qq['basarili']);
                $chips[] = ['label' => 'Başarılı satıcılar', 'url' => '?' . http_build_query($qq)];
            }
            return $chips;
        });
        $days = null;   // istek başına bir kez okunur
        // ürün kartı: satıcı adı, puanı (yalnızca hesaplanmışsa) ve tahmini teslim tarihi
        $cardVendors = null;
        $ev->on('storefront.card_meta', function (array $meta, array $ctx) use ($app, &$cardVendors) {
            $cardVendors ??= array_column($app->db()->all('SELECT id, name, slug, score, ship_days, is_platform FROM vendors'), null, 'id');
            $p = $ctx['product'];
            $v = $cardVendors[(int) ($p['vendor_id'] ?? 0)] ?? null;
            if (!$v) {
                return $meta;
            }
            $meta['seller'] = ['name' => (string) $v['name'], 'slug' => (string) $v['slug'], 'score' => !$v['is_platform'] && $v['score'] !== null ? (float) $v['score'] : null];
            $days = (int) ($p['ship_days'] ?? 0) > 0 ? (int) $p['ship_days'] : max(1, (int) ($v['ship_days'] ?: 2));
            $est = Delivery::estimate($days);
            $meta['eta'] = Delivery::range($est['from'], $est['to']);
            return $meta;
        });
        $ev->on('storefront.card_badges', function (array $badges, array $ctx) use ($app, &$days) {
            $days ??= array_column($app->db()->all('SELECT id, ship_days FROM vendors'), 'ship_days', 'id');
            $p = $ctx['product'];
            $d = (int) ($p['ship_days'] ?? 0) > 0 ? (int) $p['ship_days'] : (int) ($days[(int) ($p['vendor_id'] ?? 0)] ?? 2);
            if ($d <= 1) {
                $badges[] = ['label' => 'Hızlı kargo', 'class' => 'b-fast'];
            }
            return $badges;
        });
        // ürün sayfası ve kartta ücretsiz kargo sınırı: satıcının kendi sınırı varsa o
        $limits = null;
        $ev->on('storefront.product_free_limit', function (float $limit, array $ctx) use ($app, &$limits) {
            $limits ??= array_column($app->db()->all('SELECT id, free_shipping_limit FROM vendors WHERE free_shipping_limit > 0'), 'free_shipping_limit', 'id');
            $vid = (int) ($ctx['product']['vendor_id'] ?? 0);
            return isset($limits[$vid]) ? (float) $limits[$vid] : $limit;
        });
        // vitrin: öne çıkan mağazalar bölümü ve aramada mağaza önerisi
        $ev->on('storefront.section_types', function (array $types) {
            $types['stores'] = 'Öne çıkan mağazalar (yöneticinin seçtikleri, yoksa puanı yüksekler)';
            $types['showcase'] = 'Öne çıkan mağaza ürünleri (ücretli vitrin, "Sponsorlu"; kampanya yoksa görünmez; ayarda: {"limit":12})';
            return $types;
        });
        // ücretli vitrin: süre dolumu, vitrinden gelen sipariş, kategori bandı ve isteğe bağlı karıştırma
        $app->scheduler()->every('vendor.showcase_expire', 60, fn() => $app->container->get('vendor.showcase')->expire());
        $ev->on('order.created', fn(array $p) => $app->container->get('vendor.showcase')->attribute((int) $p['id']), 20);
        $ev->on('storefront.category_sponsored', fn(array $rows, array $ctx) => $rows ?: $app->container->get('vendor.showcase')
            ->band(max(1, min(12, (int) (setting('vendor.showcase_category_limit', '4') ?: 4))), 'category', (int) $ctx['category']));
        $ev->on('storefront.listing_rows', fn(array $rows, array $ctx) => $app->container->get('vendor.showcase')->mix($rows, 'category', (int) $ctx['category']));
        $ev->on('storefront.section_rows', fn(array $rows, array $ctx) => ($ctx['section']['type'] ?? '') === 'products'
            ? $app->container->get('vendor.showcase')->mix($rows, 'home') : $rows);
        $ev->on('storefront.suggest_groups', function (array $groups, array $ctx) use ($app) {
            $groups['stores'] = array_map(fn($v) => ['name' => $v['name'], 'url' => url('/magaza/' . $v['slug']), 'note' => (int) $v['product_count'] . ' ürün'],
                (new StoreQuery($app))->stores(3, false, (string) $ctx['q']));
            return $groups;
        });
        // ön bilgilendirme ve mesafeli satış sözleşmesi: her paketin satıcısı kendi yasal bilgileriyle
        $ev->on('shop.contract_sellers', function (array $sellers, array $ctx) use ($app) {
            $db = $app->db();
            $groups = [];
            foreach ($ctx['items'] as $it) {
                $vid = (int) ($it['vendor_id'] ?? 0) ?: (int) $db->value('SELECT vendor_id FROM products WHERE id = ?', [(int) $it['product_id']]);
                $groups[$vid][] = $it;
            }
            if (!$groups) {
                return $sellers;
            }
            $out = [];
            foreach ($groups as $vid => $items) {
                $v = $vid ? $db->first('SELECT * FROM vendors WHERE id = ?', [$vid]) : null;
                if (!$v || (int) $v['is_platform']) {
                    $seller = ($sellers[0]['seller'] ?? []) + ['store' => setting('site.name', 'Rafımda')];
                } else {
                    $seller = ['legal_name' => (string) $v['legal_name'], 'store' => (string) $v['name'], 'tax' => trim($v['tax_office'] . ' / ' . $v['tax_number'], ' /'),
                        'mersis' => (string) $v['mersis'], 'kep' => (string) $v['kep'], 'address' => trim($v['address'] . ' ' . $v['district'] . ' / ' . $v['city'], ' /'),
                        'phone' => (string) $v['phone'], 'email' => (string) $v['email']];
                }
                $out[] = ['key' => $v && !(int) $v['is_platform'] ? $vid : 0, 'seller' => $seller, 'items' => $items];
            }
            return $out;
        });
        // cezadan önce uyarı: kargo süresi yaklaşan ve geçen paketler
        $app->scheduler()->every('vendor.ship_reminders', 60, fn() => $app->container->get('vendor.worklist')->remind());
        // belge geçerlilik süreleri: hatırlatma ve kısıt
        $app->scheduler()->every('vendor.documents', 1440, fn() => $app->container->get('vendor.compliance')->scanDocuments());
        $ev->on('vendor.panel.dashboard_alerts', function (array $alerts, array $ctx) {
            $v = $ctx['vendor'];
            if (!empty($v['docs_expired'])) {
                $alerts[] = '<div class="alert alert-warning">Süresi geçen belgeniz var; yeni ürün açamazsınız. <a href="' . e(url('/satici-paneli/belgeler')) . '">Güncel belgeyi yükleyin</a></div>';
            }
            if (!empty($v['payout_hold'])) {
                $alerts[] = '<div class="alert alert-warning">Hakediş ödemeleriniz inceleme nedeniyle bekletiliyor. Sorunuz için Destek bölümünden yazabilirsiniz.</div>';
            }
            return $alerts;
        });
        // satıcı puanı her gün yeniden hesaplanır
        $app->scheduler()->every('vendor.scores', 1440, fn() => $app->container->get('vendor.scores')->refreshAll());
        // tek ürün sayfasında çok satıcı: öne çıkan teklif fiyat, stok, puan ve onay değişince yeniden seçilir
        $app->scheduler()->every('vendor.buybox', 60, fn() => $app->container->get('vendor.buybox')->refreshAll());
        foreach (['product.created', 'product.updated', 'product.price_changed', 'product.stock_changed'] as $bbEvent) {
            $app->events()->on($bbEvent, function (array $p) use ($app) {
                if (!empty($p['id']) && $app->db()->tableExists('products')) {
                    $app->container->get('vendor.buybox')->refresh((int) $p['id']);
                }
            }, 50);
        }
        $app->events()->on('importer.finished', fn() => $app->container->get('vendor.buybox')->refreshAll(), 50);
        // satıcıya sor: soru ürünün satıcısına düşer; Rafımda dışı satıcının sorusu yönetime e-posta olarak gitmez
        $ev->on('question.asked', fn(array $p) => $app->container->get('vendor.questions')->onAsked((int) $p['id'], (int) $p['product_id']));
        $ev->on('growth.question_admin_mail', fn($send, array $ctx) => $send && $app->container->get('vendor.questions')->isPlatformProduct((int) $ctx['product_id']));
        $ev->on('storefront.account_dashboard', function (array $boxes, array $ctx) use ($app) {
            $stores = $app->container->get('vendor.followers')->forCustomer((int) ($ctx['customer']['id'] ?? 0));
            if ($stores) {
                $boxes[] = $app->view()->render('vendor::store/followed', ['stores' => $stores]);
            }
            return $boxes;
        });
        $app->scheduler()->every('vendor.vacations', 60, fn() => $app->container->get('vendors')->endExpiredVacations());
        // satıcının süresi içinde yanıtlamadığı iade talepleri kendiliğinden onaylanır
        $app->scheduler()->every('vendor.return_auto', 30, fn() => self::autoApproveReturns($app));
        $ev->on('return.requested', function (array $p) use ($app) {
            $rr = $app->db()->first('SELECT rr.*, oi.name, oi.vendor_id, v.email, v.is_platform, o.number FROM return_requests rr JOIN order_items oi ON oi.id = rr.order_item_id
                JOIN vendors v ON v.id = oi.vendor_id JOIN orders o ON o.id = rr.order_id WHERE rr.id = ?', [(int) $p['id']]);
            if ($rr && !$rr['is_platform']) {
                $app->container->get('vendor.mail')->send((string) $rr['email'], 'Yeni ' . ($rr['type'] === 'exchange' ? 'değişim' : 'iade') . ' talebi: ' . $rr['number'], 'return-new',
                    ['number' => $rr['number'], 'item' => $rr['name'], 'type' => $rr['type'], 'reason' => $rr['reason'], 'hours' => Panel\ReturnsController::autoHours()]);
            }
        });
        $ev->on('shop.order_page.boxes', function (array $boxes, array $ctx) use ($app) {
            $items = $app->container->get('vendor.cancel')->cancellable((int) $ctx['order']['id']);
            if ($items && !in_array($ctx['order']['status'], ['cancelled', 'refunded'], true)) {
                $boxes[] = $app->view()->render('vendor::store/cancel-box', ['o' => $ctx['order'], 'items' => $items]);
            }
            $inv = $app->db()->all("SELECT vo.id, vo.number, vo.invoice_number, v.name AS vendor_name FROM vendor_orders vo JOIN vendors v ON v.id = vo.vendor_id
                WHERE vo.order_id = ? AND v.is_platform = 0 AND (vo.invoice_path <> '' OR vo.invoice_url <> '') ORDER BY vo.id", [(int) $ctx['order']['id']]);
            if ($inv) {
                $boxes[] = $app->view()->render('vendor::store/package-invoices', ['o' => $ctx['order'], 'packages' => $inv]);
            }
            $pk = $app->db()->all('SELECT vo.id, vo.number, v.name AS vendor_name FROM vendor_orders vo JOIN vendors v ON v.id = vo.vendor_id WHERE vo.order_id = ? AND v.is_platform = 0 ORDER BY vo.id',
                [(int) $ctx['order']['id']]);
            if ($pk && !in_array($ctx['order']['status'], ['pending'], true)) {
                foreach ($pk as &$one) {
                    $one['thread'] = $app->container->get('vendor.messages')->thread((int) $one['id']);
                }
                unset($one);
                $boxes[] = $app->view()->render('vendor::store/messages-box', ['o' => $ctx['order'], 'packages' => $pk]);
            }
            $disputes = $app->container->get('vendor.disputes')->forOrder((int) $ctx['order']['id']);
            if ($disputes) {
                $boxes[] = $app->view()->render('vendor::store/dispute-box', ['o' => $ctx['order'], 'rows' => $disputes]);
            }
            $packages = $app->container->get('vendor.reviews')->pendingFor((int) $ctx['order']['id']);
            if ($packages) {
                $boxes[] = $app->view()->render('vendor::store/review-box', ['o' => $ctx['order'], 'packages' => $packages]);
            }
            return $boxes;
        });
        $ev->on('admin.settings.sections', function (array $sections) use ($app) {
            $sections[] = ['title' => 'Pazaryeri', 'fields' => [
                ['key' => 'vendor.commission_default', 'label' => 'Varsayılan komisyon oranı (%)', 'type' => 'number', 'help' => 'Kategori ya da ürün için ayrı oran yoksa kullanılır. Varsayılan: 10. Kategori oranları: Pazaryeri › Komisyon oranları'],
                ['key' => 'vendor.commission_on_shipping', 'label' => 'Kargo ücretine de komisyon uygula', 'type' => 'bool', 'help' => 'Kapalıyken (varsayılan) müşterinin ödediği kargo ücretinden komisyon alınmaz.'],
                ['key' => 'vendor.payout_hold_days', 'label' => 'Teslimden sonra hakediş bekleme süresi (gün)', 'type' => 'number', 'help' => 'Satıcının parası teslimden bu kadar gün sonra ödenebilir olur. Varsayılan: 15'],
                ['key' => 'vendor.product_approval', 'label' => 'Satıcı ürünleri yayına girmeden önce onaylansın', 'type' => 'bool', 'default' => '1', 'help' => 'Açıkken yeni satıcı ürünleri Pazaryeri › Ürün onayı ekranında bekler.'],
                ['key' => 'vendor.dispute_days', 'label' => 'Reddedilen iadeye itiraz süresi (gün)', 'type' => 'number', 'help' => 'Müşteri satıcının reddettiği talebe bu süre içinde Rafımda\'ya itiraz edebilir. Varsayılan: 14'],
                ['key' => 'vendor.showcase', 'label' => 'Ücretli vitrin (ana sayfa ve kategori sponsorluğu) satışta', 'type' => 'bool', 'default' => '1', 'help' => 'Paketler ve kategori fiyat çarpanları: Pazaryeri › Vitrin ve sponsorluk. Varsayılan: açık'],
                ['key' => 'vendor.showcase_max_active', 'label' => 'Ana sayfada aynı anda gösterilen en çok mağaza', 'type' => 'number', 'help' => 'Sıra doluysa yeni kampanya ilk boşalan zamana planlanır. Varsayılan: 10'],
                ['key' => 'vendor.showcase_category_max', 'label' => 'Bir kategoride aynı anda gösterilen en çok mağaza', 'type' => 'number', 'help' => 'Varsayılan: 5'],
                ['key' => 'vendor.showcase_category_limit', 'label' => 'Kategori sayfasındaki sponsorlu bantta kart sayısı', 'type' => 'number', 'help' => 'Varsayılan: 4. Ana sayfa bandındaki kart sayısı Vitrin › Ana sayfa bölüm ayarında.'],
                ['key' => 'vendor.showcase_mix', 'label' => 'Organik vitrinlere sponsorlu kart karıştır (6 kartta en çok 1)', 'type' => 'bool', 'help' => 'Açıkken ana sayfadaki ürün vitrinlerinde ve kategori sonuçlarında her 6 karttan biri sponsorlu kart olur. Varsayılan: kapalı'],
                ['key' => 'vendor.showcase_bank_info', 'label' => 'Vitrin ödemesi için havale bilgisi (satıcı paneline yazılır)', 'type' => 'text', 'help' => 'Ör. banka, IBAN ve açıklamaya yazılacak mağaza adı.'],
                ['key' => 'vendor.buybox_rule', 'label' => 'Aynı üründe öne çıkan satıcı (Buybox) kuralı', 'type' => 'select', 'options' => Buybox::RULES, 'help' => 'Aynı barkodlu ürünler tek sayfada birleşir; listede öne çıkan teklif görünür, ürün sayfasında bütün satıcılar yan yana çıkar.'],
                ['key' => 'vendor.buybox_score_weight', 'label' => 'Buybox: satıcı puanının her eksik puanı için fiyata eklenen pay (%)', 'type' => 'number', 'help' => 'Dengeli kuralda kullanılır. Varsayılan: 1 (puanı 7 olan satıcının fiyatı karşılaştırmada %3 yüksek sayılır).'],
                ['key' => 'vendor.buybox_speed_weight', 'label' => 'Buybox: kargoya vermede her ek gün için fiyata eklenen pay (%)', 'type' => 'number', 'help' => 'Dengeli kuralda kullanılır. Varsayılan: 1.'],
                ['key' => 'vendor.reapprove_on_edit', 'label' => 'Onaylı ürünün adı, açıklaması, kategorisi, özellikleri ya da görseli değişince yeniden onaya gitsin', 'type' => 'bool', 'default' => '1', 'help' => 'Açıkken (varsayılan) düzenleme onay kuyruğuna düşer; ürün bu sırada satışta kalır. Fiyat ve stok değişikliği onaya gitmez.'],
                ['key' => 'vendor.cargo_carrier', 'label' => 'Rafımda anlaşmalı kargo firması (kod)', 'type' => 'text', 'help' => 'Satıcılar gönderiyi bu firmayla verir. Kodlar Kargo bölümündeki listede (ör. aras, yurtici, mng).'],
                ['key' => 'vendor.cargo_code', 'label' => 'Rafımda kargo anlaşma kodu', 'type' => 'text', 'help' => 'Satıcı paneline ve yeni sipariş e-postasına yazılır. Firmaya özel kod için ayara vendor.cargo_code.{firma} eklenebilir.'],
                ['key' => 'vendor.cargo_cost', 'label' => 'Paket başına sabit kargo bedeli (TL, satıcı bakiyesinden düşülür)', 'type' => 'number', 'help' => 'Pazaryeri › Kargo desi tablosu doluysa bedel desiye göre hesaplanır, bu alan kullanılmaz. Boş: 0'],
                ['key' => 'vendor.two_factor', 'label' => 'Satıcı girişinde doğrulama kodu iste', 'type' => 'bool', 'default' => '1', 'help' => 'Açıkken (önerilen) şifreden sonra 6 haneli kod istenir. Kod SMS firması bağlıysa telefona, değilse e-postaya gider.'],
                ['key' => 'vendor.invite_discount', 'label' => 'Davetle gelen satıcıya komisyon indirimi (puan)', 'type' => 'number', 'help' => 'Komisyon oranından düşülür (ör. 2: %10 → %8). Varsayılan: 2. 0: indirim yok.'],
                ['key' => 'vendor.invite_discount_days', 'label' => 'Komisyon indirimi süresi (gün)', 'type' => 'number', 'help' => 'Davet edilen mağazanın onayından sonra. Varsayılan: 365 (ilk 12 ay).'],
                ['key' => 'vendor.invite_share', 'label' => 'Davet edene satış payı (%)', 'type' => 'number', 'help' => 'Davet eden satıcı, davet ettiği satıcının her teslim edilen satışından bu oranda pay alır; Rafımda\'nın komisyonundan ödenir. Varsayılan: 2. 0: pay yok.'],
                ['key' => 'vendor.invite_share_days', 'label' => 'Davet payı süresi (gün)', 'type' => 'number', 'help' => 'Davet edilen mağazanın onayından sonra. Varsayılan: 365 (ilk bir sene).'],
                ['key' => 'vendor.transit_min', 'label' => 'Kargo süresi en az (iş günü)', 'type' => 'number', 'help' => 'Ürün sayfasındaki tahmini teslim tarihi için. Varsayılan: 1'],
                ['key' => 'vendor.transit_max', 'label' => 'Kargo süresi en çok (iş günü)', 'type' => 'number', 'help' => 'Varsayılan: 3'],
                ['key' => 'vendor.return_auto_hours', 'label' => 'Satıcının iade talebine yanıt süresi (saat)', 'type' => 'number', 'help' => 'Süre dolunca talep kendiliğinden onaylanır. Varsayılan: 48'],
                ['key' => 'vendor.payout_weekdays', 'label' => 'Satıcı ödeme günleri', 'type' => 'text', 'help' => 'Haftanın günleri, virgülle (1 Pazartesi … 7 Pazar). Satıcı panelindeki ödeme takvimi buna göre hesaplanır. Varsayılan: 1,4 (Pazartesi ve Perşembe)'],
                ['key' => 'vendor.commission_invoice_auto', 'label' => 'Komisyon faturalarını e-fatura entegratöründen kendiliğinden kes', 'type' => 'bool', 'default' => '1', 'help' => 'Açıkken (varsayılan) ve e-fatura entegratörü bağlıyken ayın ilk günü faturalar kesilip satıcıya gönderilir. Kapalıyken Pazaryeri › Komisyon faturaları ekranında bekler.'],
                ['key' => 'vendor.ship_reminder_hours', 'label' => 'Kargo hatırlatması (son kargolama saatinden kaç saat önce)', 'type' => 'number', 'help' => 'Varsayılan: 6'],
                ['key' => 'vendor.ship_reminder_sms', 'label' => 'Kargo hatırlatmasını SMS ile de gönder', 'type' => 'bool', 'default' => '1', 'help' => 'Varsayılan: açık'],
                ['key' => 'vendor.first_late_grace', 'label' => 'Satıcının ilk gecikmesi puana yazılmasın, yalnızca uyarı gitsin', 'type' => 'bool', 'default' => '1', 'help' => 'Varsayılan: açık'],
                ['key' => 'vendor.cutoff_hour', 'label' => 'Günlük son sipariş saati', 'type' => 'number', 'help' => 'Bu saatten sonra verilen sipariş tahmini teslimde ertesi günden sayılır; ürün sayfasında geri sayım çıkar. Varsayılan: 15'],
                ['key' => 'vendor.support_whatsapp', 'label' => 'Satıcı destek WhatsApp numarası', 'type' => 'text', 'help' => 'Satıcı panelindeki Yardım sayfasında görünür. ör. 0850 000 00 00'],
                ['key' => 'vendor.top_score', 'label' => 'Başarılı satıcı rozeti: en az satıcı puanı', 'type' => 'number', 'help' => '10 üzerinden. Varsayılan: 9'],
                ['key' => 'vendor.top_min_orders', 'label' => 'Başarılı satıcı rozeti: en az teslim edilen paket', 'type' => 'number', 'help' => 'Varsayılan: 20'],
                ['key' => 'vendor.brand_approval', 'label' => 'Satıcının yazdığı yeni marka onaydan sonra açılsın', 'type' => 'bool', 'default' => '1', 'help' => 'Açıkken listede olmayan marka Pazaryeri › Marka talepleri ekranında bekler; ürün bu sırada markasız görünür.'],
                ['key' => 'vendor.alert_price_drop', 'label' => 'Ani fiyat düşüşü uyarısı (% düşüş)', 'type' => 'number', 'help' => 'Satıcı fiyatı bir seferde bu oranda ya da daha fazla düşürürse Risk uyarıları ekranına düşer. 0: kapalı. Varsayılan: 50'],
                ['key' => 'vendor.alert_new_seller_sales', 'label' => 'Hızlı büyüyen yeni mağaza uyarısı (son 7 gün satış, TL)', 'type' => 'number', 'help' => 'Son 30 günde onaylanan mağaza 7 günde bu tutarı aşarsa uyarı. 0: kapalı. Varsayılan: 50000'],
                ['key' => 'vendor.banned_words', 'label' => 'Yasaklı kelimeler (her satıra bir tane)', 'type' => 'textarea', 'help' => 'Satıcı ürün adında ya da açıklamasında geçerse ürün kaydedilmez (ör. replika, muadil, sahte). Onay listesinde de uyarı çıkar.'],
                ['key' => 'vendor.review_moderation', 'label' => 'Yorumlu satıcı değerlendirmeleri yönetim onayından sonra yayınlansın', 'type' => 'bool', 'default' => '1', 'help' => 'Açıkken (varsayılan) yorum Pazaryeri › Satıcı değerlendirmeleri ekranında bekler. Yorumsuz puan hemen sayılır.'],
                ['key' => 'vendor.complaint_days', 'label' => 'Satıcının şikâyete yanıt süresi (iş günü)', 'type' => 'number', 'help' => 'Varsayılan: 3'],
                ['key' => 'vendor.contract_version', 'label' => 'Satıcı sözleşmesi sürümü', 'type' => 'text', 'help' => 'Başvuruda onaylanan sözleşme sürümü olarak kaydedilir. Sözleşme metni: Sayfalar › satici-sozlesmesi'],
            ]];
            return $sections;
        });
    }

    public function routes(Router $r, App $app): void
    {
        // Satıcı başvurusu ve mağaza sayfası (vitrin)
        $r->get('/satici-ol', [ApplyController::class, 'form'])->name('vendor.apply');
        $r->post('/satici-ol', [ApplyController::class, 'submit'])->middleware('throttle:5,600');
        $r->get('/magazalar', [StorePageController::class, 'index'])->name('vendor.stores');
        $r->get('/magaza/{slug}', [StorePageController::class, 'show'])->name('vendor.store');
        $r->post('/urun/{id:int}/sikayet', [ComplaintController::class, 'submit'])->middleware('throttle:5,600');
        $r->post('/siparis/{token}/iptal', [CustomerCancelController::class, 'cancel'])->middleware('throttle:10,600');
        $r->post('/siparis/{token}/mesaj/{id:int}', [CustomerMessageController::class, 'post'])->middleware('throttle:20,600');
        $r->post('/siparis/{token}/itiraz/{id:int}', [CustomerDisputeController::class, 'open'])->middleware('throttle:10,600');
        $r->get('/siparis/{token}/satici-fatura/{id:int}', [CustomerInvoiceController::class, 'show']);
        $r->post('/siparis/{token}/satici-degerlendir', [TrustController::class, 'review'])->middleware('throttle:10,600');
        $r->post('/magaza/{slug}/takip', [TrustController::class, 'follow'])->middleware('throttle:30,600');

        // Satıcı paneli
        $r->get('/satici-paneli/giris', [AuthController::class, 'loginForm']);
        $r->post('/satici-paneli/giris', [AuthController::class, 'login'])->middleware('throttle:10,300');
        $r->post('/satici-paneli/cikis', [AuthController::class, 'logout']);
        $r->get('/satici-paneli/sozlesme', [\Sp\Modules\Vendor\Panel\ContractController::class, 'show'])->middleware('vendor');
        $r->post('/satici-paneli/sozlesme', [\Sp\Modules\Vendor\Panel\ContractController::class, 'accept'])->middleware('vendor');
        $r->get('/satici-paneli/dogrulama', [AuthController::class, 'codeForm']);
        $r->post('/satici-paneli/dogrulama', [AuthController::class, 'code'])->middleware('throttle:10,300');
        $r->get('/satici-paneli/sifremi-unuttum', [AuthController::class, 'forgotForm']);
        $r->post('/satici-paneli/sifremi-unuttum', [AuthController::class, 'forgot'])->middleware('throttle:5,600');
        $r->get('/satici-paneli/sifre-yenile/{token}', [AuthController::class, 'resetForm']);
        $r->post('/satici-paneli/sifre-yenile/{token}', [AuthController::class, 'reset'])->middleware('throttle:10,600');
        $r->group('/satici-paneli', ['vendor'], function (Router $r) {
            $r->get('', [DashboardController::class, 'index'])->name('vendor.panel');
            $r->get('/ara', [\Sp\Modules\Vendor\Panel\SearchController::class, 'index'])->middleware('throttle:120,60');
        });
        $r->group('/satici-paneli/urunler', ['vendor', 'vendorperm:products'], function (Router $r) {
            $r->get('', [ProductsController::class, 'index']);
            $r->get('/teklif', [\Sp\Modules\Vendor\Panel\OfferController::class, 'find']);
            $r->post('/teklif', [\Sp\Modules\Vendor\Panel\OfferController::class, 'create']);
            $r->get('/yeni', [ProductsController::class, 'form']);
            $r->post('/yeni', [ProductsController::class, 'save']);
            $r->get('/{id:int}', [ProductsController::class, 'form']);
            $r->post('/{id:int}', [ProductsController::class, 'save']);
            $r->post('/{id:int}/gorsel-sil/{image:int}', [ProductsController::class, 'deleteImage']);
            $r->post('/{id:int}/stok-fiyat', [ProductsController::class, 'quick']);
            $r->post('/{id:int}/arsiv', [ProductsController::class, 'archive']);
            $r->post('/{id:int}/sil', [ProductsController::class, 'delete']);
            $r->post('/{id:int}/kilit-talebi', [ProductsController::class, 'appeal'])->middleware('throttle:10,600');
            $r->get('/ozellikler/{id:int}', [ProductsController::class, 'attributeFields']);
        });
        $r->get('/satici-paneli/vitrin', [\Sp\Modules\Vendor\Panel\ShowcaseController::class, 'index'])->middleware('vendor');
        $r->post('/satici-paneli/vitrin', [\Sp\Modules\Vendor\Panel\ShowcaseController::class, 'buy'])->middleware('vendor', 'vendorperm:finance', 'throttle:20,600');
        $r->get('/vitrin/tik/{campaign:int}/{product:int}', [ShowcaseStoreController::class, 'click'])->middleware('throttle:120,60');
        $r->get('/one-cikan-magaza-urunleri', [ShowcaseStoreController::class, 'all']);
        $r->group('/yonetim/ana-sayfa-vitrini', ['auth', 'perm:vendor.payouts'], function (Router $r) {
            $r->get('', [\Sp\Modules\Vendor\Admin\ShowcaseController::class, 'index'])->name('admin.showcase');
            $r->post('/paketler', [\Sp\Modules\Vendor\Admin\ShowcaseController::class, 'packages']);
            $r->post('/carpanlar', [\Sp\Modules\Vendor\Admin\ShowcaseController::class, 'rates']);
            $r->post('/{id:int}/onayla', [\Sp\Modules\Vendor\Admin\ShowcaseController::class, 'approve']);
            $r->post('/{id:int}/reddet', [\Sp\Modules\Vendor\Admin\ShowcaseController::class, 'reject']);
            $r->post('/{id:int}/odeme-alindi', [\Sp\Modules\Vendor\Admin\ShowcaseController::class, 'paid']);
            $r->post('/{id:int}/iptal', [\Sp\Modules\Vendor\Admin\ShowcaseController::class, 'cancel']);
        });
        $r->group('/satici-paneli/uyusmazliklar', ['vendor', 'vendorperm:orders'], function (Router $r) {
            $r->get('', [\Sp\Modules\Vendor\Panel\DisputesController::class, 'index']);
            $r->get('/{id:int}', [\Sp\Modules\Vendor\Panel\DisputesController::class, 'show']);
            $r->post('/{id:int}', [\Sp\Modules\Vendor\Panel\DisputesController::class, 'reply']);
        });
        $r->group('/satici-paneli/mesajlar', ['vendor', 'vendorperm:orders'], function (Router $r) {
            $r->get('', [\Sp\Modules\Vendor\Panel\MessagesController::class, 'index']);
            $r->get('/{id:int}', [\Sp\Modules\Vendor\Panel\MessagesController::class, 'show']);
            $r->post('/{id:int}', [\Sp\Modules\Vendor\Panel\MessagesController::class, 'reply']);
        });
        $r->get('/yonetim/satici-mesajlari', [\Sp\Modules\Vendor\Admin\MessagesController::class, 'index'])->middleware('auth', 'perm:vendor.manage')->name('admin.vendor_messages');
        $r->group('/yonetim/uyusmazliklar', ['auth', 'perm:vendor.manage'], function (Router $r) {
            $r->get('', [\Sp\Modules\Vendor\Admin\DisputesController::class, 'index'])->name('admin.disputes');
            $r->get('/{id:int}', [\Sp\Modules\Vendor\Admin\DisputesController::class, 'show']);
            $r->post('/{id:int}/karar', [\Sp\Modules\Vendor\Admin\DisputesController::class, 'decide']);
        });
        $r->group('/satici-paneli/toplu-islemler', ['vendor', 'vendorperm:products'], function (Router $r) {
            $r->get('', [BulkController::class, 'index']);
            $r->post('', [BulkController::class, 'upload'])->middleware('throttle:20,600');
            $r->get('/sablon', [BulkController::class, 'template']);
            $r->get('/fiyat-stok', [BulkController::class, 'prices']);
        });
        $r->group('/satici-paneli/siparisler', ['vendor', 'vendorperm:orders'], function (Router $r) {
            $r->get('', [OrdersController::class, 'index']);
            $r->get('/{id:int}', [OrdersController::class, 'show']);
            $r->post('/{id:int}', [OrdersController::class, 'update']);
            $r->post('/{id:int}/kalem-iptal', [OrdersController::class, 'cancelItems']);
            $r->post('/{id:int}/gonderi', [OrdersController::class, 'createShipment'])->middleware('throttle:20,600');
            $r->get('/{id:int}/etiket', [OrdersController::class, 'label']);
            $r->post('/{id:int}/geri-alindi', [OrdersController::class, 'returnReceived']);
            $r->post('/{id:int}/fatura', [OrdersController::class, 'invoice'])->middleware('throttle:30,600');
        });
        $r->group('/satici-paneli/iadeler', ['vendor', 'vendorperm:orders'], function (Router $r) {
            $r->get('', [PanelReturnsController::class, 'index']);
            $r->post('/{id:int}', [PanelReturnsController::class, 'update']);
            $r->get('/{id:int}/foto/{n:int}', [PanelReturnsController::class, 'photo']);
        });
        $r->group('/satici-paneli/finans', ['vendor', 'vendorperm:finance'], function (Router $r) {
            $r->get('', [FinanceController::class, 'index']);
            $r->get('/ekstre', [FinanceController::class, 'statement']);
            $r->get('/faturalar', [FinanceController::class, 'invoices']);
            $r->get('/faturalar/{id:int}', [FinanceController::class, 'invoice']);
        });
        $r->post('/satici-paneli/finans/iban', [PanelSecurityController::class, 'iban'])->middleware('vendor', 'vendorperm:store', 'throttle:5,600');
        $r->group('/satici-paneli/magaza', ['vendor', 'vendorperm:store'], function (Router $r) {
            $r->get('', [StoreSettingsController::class, 'form']);
            $r->post('', [StoreSettingsController::class, 'save']);
            $r->get('/tasarim', [\Sp\Modules\Vendor\Panel\StoreDesignController::class, 'form']);
            $r->post('/tasarim', [\Sp\Modules\Vendor\Panel\StoreDesignController::class, 'save']);
        });
        $r->get('/satici-paneli/davet', [DashboardController::class, 'invite'])->middleware('vendor');
        $r->group('/satici-paneli/sikayetler', ['vendor', 'vendorperm:products'], function (Router $r) {
            $r->get('', [PanelComplaintsController::class, 'index']);
            $r->get('/{id:int}', [PanelComplaintsController::class, 'show']);
            $r->post('/{id:int}', [PanelComplaintsController::class, 'respond']);
        });
        $r->get('/satici-paneli/urun-yorumlari', [\Sp\Modules\Vendor\Panel\ProductReviewsController::class, 'index'])->middleware('vendor', 'vendorperm:products');
        $r->post('/satici-paneli/urun-yorumlari/{id:int}', [\Sp\Modules\Vendor\Panel\ProductReviewsController::class, 'reply'])->middleware('vendor', 'vendorperm:products', 'throttle:60,600');
        $r->get('/satici-paneli/yardim', [\Sp\Modules\Vendor\Panel\HelpController::class, 'index'])->middleware('vendor');
        $r->group('/satici-paneli/sorular', ['vendor', 'vendorperm:products'], function (Router $r) {
            $r->get('', [PanelQuestionsController::class, 'index']);
            $r->post('/{id:int}', [PanelQuestionsController::class, 'answer'])->middleware('throttle:60,600');
            $r->post('/{id:int}/bildir', [PanelQuestionsController::class, 'report'])->middleware('throttle:30,600');
        });
        $r->group('/satici-paneli/degerlendirmeler', ['vendor', 'vendorperm:products'], function (Router $r) {
            $r->get('', [PanelReviewsController::class, 'index']);
            $r->post('/{id:int}/cevap', [PanelReviewsController::class, 'reply'])->middleware('throttle:30,600');
        });
        $r->group('/satici-paneli/personel', ['vendor', 'vendorperm:staff'], function (Router $r) {
            $r->get('', [StaffController::class, 'index']);
            $r->post('', [StaffController::class, 'add']);
            $r->post('/{id:int}', [StaffController::class, 'update']);
        });

        // Yönetim paneli
        $r->group('/yonetim/saticilar', ['auth', 'perm:vendor.manage'], function (Router $r) {
            $r->get('', [VendorsController::class, 'index'])->name('admin.vendors');
            $r->get('/yeni', [VendorsController::class, 'create']);
            $r->post('/yeni', [VendorsController::class, 'store']);
            $r->get('/{id:int}', [VendorsController::class, 'show']);
            $r->post('/{id:int}/sil', [VendorsController::class, 'remove']);
            $r->post('/{id:int}/magaza-gorseli', [VendorsController::class, 'removeStoreImage']);
            $r->post('/{id:int}/onayla', [VendorsController::class, 'approve']);
            $r->post('/{id:int}/reddet', [VendorsController::class, 'reject']);
            $r->post('/{id:int}/askiya-al', [VendorsController::class, 'suspend']);
            $r->post('/{id:int}/bilgiler', [VendorsController::class, 'update']);
            $r->get('/{id:int}/belge/{doc:int}', [VendorsController::class, 'document']);
            $r->post('/{id:int}/belge/{doc:int}/sure', [VendorsController::class, 'documentExpiry']);
            $r->post('/{id:int}/kapat', [VendorsController::class, 'ban']);
            $r->post('/{id:int}/odeme-bekletme', [VendorsController::class, 'payoutHold']);
            $r->post('/{id:int}/one-cikar', [VendorsController::class, 'feature']);
            $r->post('/{id:int}/onaysiz', [VendorsController::class, 'autoApprove']);
        });
        $r->get('/yonetim/kararlar', [AdminComplianceController::class, 'decisions'])->middleware('auth', 'perm:vendor.manage');
        $r->get('/yonetim/pazaryeri-raporlari', [AdminReportsController::class, 'index'])->middleware('auth', 'perm:vendor.payouts');
        $r->get('/satici-paneli/raporlar', [PanelReportsController::class, 'index'])->middleware('vendor', 'vendorperm:finance');
        $r->get('/satici-paneli/analiz', [\Sp\Modules\Vendor\Panel\AnalyticsController::class, 'index'])->middleware('vendor', 'vendorperm:products');
        $r->get('/yonetim/marka-talepleri', [\Sp\Modules\Vendor\Admin\RiskController::class, 'brands'])->middleware('auth', 'perm:vendor.products');
        $r->post('/yonetim/marka-talepleri/{id:int}', [\Sp\Modules\Vendor\Admin\RiskController::class, 'decideBrand'])->middleware('auth', 'perm:vendor.products');
        $r->get('/yonetim/risk-uyarilari', [\Sp\Modules\Vendor\Admin\RiskController::class, 'alerts'])->middleware('auth', 'perm:vendor.manage');
        $r->post('/yonetim/risk-uyarilari/{id:int}/kapat', [\Sp\Modules\Vendor\Admin\RiskController::class, 'closeAlert'])->middleware('auth', 'perm:vendor.manage');
        $r->group('/yonetim/marka-yetkileri', ['auth', 'perm:vendor.products'], function (Router $r) {
            $r->get('', [AdminComplianceController::class, 'brands']);
            $r->post('/koruma', [AdminComplianceController::class, 'restrictBrand']);
            $r->post('/{id:int}', [AdminComplianceController::class, 'decideBrand']);
            $r->get('/{id:int}/belge', [AdminComplianceController::class, 'brandDocument']);
        });
        $r->group('/satici-paneli/belgeler', ['vendor', 'vendorperm:store'], function (Router $r) {
            $r->get('', [PanelComplianceController::class, 'index']);
            $r->post('', [PanelComplianceController::class, 'renew'])->middleware('throttle:10,600');
            $r->post('/marka', [PanelComplianceController::class, 'brand'])->middleware('throttle:10,600');
        });
        $r->group('/yonetim/satici-degerlendirmeleri', ['auth', 'perm:vendor.products'], function (Router $r) {
            $r->get('', [AdminReviewsController::class, 'index']);
            $r->post('/{id:int}', [AdminReviewsController::class, 'update']);
        });
        $r->group('/yonetim/sikayetler', ['auth', 'perm:vendor.products'], function (Router $r) {
            $r->get('', [AdminComplaintsController::class, 'index'])->name('admin.complaints');
            $r->get('/{id:int}', [AdminComplaintsController::class, 'show']);
            $r->post('/{id:int}/ilet', [AdminComplaintsController::class, 'forward']);
            $r->post('/{id:int}/karar', [AdminComplaintsController::class, 'decide']);
            $r->get('/{id:int}/dosya', [AdminComplaintsController::class, 'file']);
        });
        $r->get('/yonetim/satici-davetleri', [VendorsController::class, 'invites'])->middleware('auth', 'perm:vendor.manage')->name('admin.vendor_invites');
        $r->group('/yonetim/satici-urunleri', ['auth', 'perm:vendor.products'], function (Router $r) {
            $r->get('', [AdminProductsController::class, 'index'])->name('admin.vendor_products');
            $r->post('/toplu', [AdminProductsController::class, 'bulk']);
            $r->post('/{id:int}/onayla', [AdminProductsController::class, 'approve']);
            $r->post('/{id:int}/reddet', [AdminProductsController::class, 'reject']);
            $r->post('/{id:int}/kilitle', [AdminProductsController::class, 'lock']);
            $r->get('/talepler', [AdminProductsController::class, 'appeals'])->name('admin.vendor_appeals');
            $r->post('/talepler/{id:int}', [AdminProductsController::class, 'decideAppeal']);
            $r->get('/talepler/{id:int}/belge', [AdminProductsController::class, 'appealFile']);
        });
        $r->group('/yonetim/komisyon', ['auth', 'perm:vendor.commission'], function (Router $r) {
            $r->get('', [CommissionController::class, 'index'])->name('admin.commission');
            $r->post('', [CommissionController::class, 'save']);
            $r->post('/sil/{category:int}', [CommissionController::class, 'delete']);
            $r->post('/kapali', [CommissionController::class, 'banCategory']);
            $r->post('/kapali/sil/{category:int}', [CommissionController::class, 'unbanCategory']);
        });
        $r->group('/yonetim/mutabakat', ['auth', 'perm:vendor.payouts'], function (Router $r) {
            $r->get('', [ReconciliationController::class, 'index']);
            $r->post('', [ReconciliationController::class, 'add']);
            $r->post('/{id:int}/sil', [ReconciliationController::class, 'delete']);
        });
        $r->group('/yonetim/desi-tablosu', ['auth', 'perm:vendor.payouts'], function (Router $r) {
            $r->get('', [ReconciliationController::class, 'desi']);
            $r->post('', [ReconciliationController::class, 'saveDesi']);
        });
        $r->post('/yonetim/saticilar/iban-talebi/{id:int}', [VendorsController::class, 'decideIban'])->middleware('auth', 'perm:vendor.manage');
        $r->group('/yonetim/hakedisler', ['auth', 'perm:vendor.payouts'], function (Router $r) {
            $r->get('', [PayoutsController::class, 'index'])->name('admin.payouts');
            $r->get('/disa-aktar', [PayoutsController::class, 'export']);
            $r->get('/satici/{id:int}', [PayoutsController::class, 'vendor']);
            $r->post('/satici/{id:int}/ode', [PayoutsController::class, 'pay']);
            $r->post('/satici/{id:int}/duzeltme', [PayoutsController::class, 'adjust']);
            $r->get('/satici/{id:int}/ekstre', [CommissionInvoicesController::class, 'statement']);
        });
        $r->group('/yonetim/komisyon-faturalari', ['auth', 'perm:vendor.payouts'], function (Router $r) {
            $r->get('', [CommissionInvoicesController::class, 'index']);
            $r->post('/hazirla', [CommissionInvoicesController::class, 'generate']);
            $r->get('/{id:int}', [CommissionInvoicesController::class, 'show']);
            $r->post('/{id:int}/kes', [CommissionInvoicesController::class, 'issue']);
            $r->post('/{id:int}/isaretle', [CommissionInvoicesController::class, 'mark']);
        });
        $r->post('/yonetim/paketler/{id:int}', [SubOrdersController::class, 'update'])->middleware('auth', 'perm:shop.orders');
    }

    public function install(App $app): void
    {
        // Rafımda'nın kendi mağazası; daha önce eklenmiş ürünler ona bağlanır
        $id = $app->container->get('vendors')->platformId();
        $app->db()->query('UPDATE products SET vendor_id = ? WHERE vendor_id = 0', [$id]);
        $this->pages($app);
        $s = $app->settings();
        foreach (['vendor.commission_default' => '10', 'vendor.payout_hold_days' => '15', 'vendor.product_approval' => '1', 'vendor.contract_version' => '1',
            'vendor.invite_share' => '2', 'vendor.invite_share_days' => '365', 'vendor.invite_discount' => '2', 'vendor.invite_discount_days' => '365'] as $k => $v) {
            if ($s->get($k) === '') {
                $s->set($k, $v);
            }
        }
        $this->defaults($app);
    }

    public function upgrade(App $app, string $fromVersion): void
    {
        $this->pages($app);
        $this->defaults($app);
    }

    /** Sonradan eklenen ayarların varsayılanları (boşsa yazılır; yöneticinin değerine dokunulmaz). */
    private function defaults(App $app): void
    {
        $s = $app->settings();
        foreach (['vendor.ship_reminder_hours' => '6', 'vendor.ship_reminder_sms' => '1', 'vendor.first_late_grace' => '1'] as $k => $v) {
            if ($s->get($k) === '') {
                $s->set($k, $v);
            }
        }
    }

    /**
     * Pazaryeri sayfaları (yoksa oluşturulur, yönetimden düzenlenir): sıralama kuralları ve satıcı sözleşmesi taslağı.
     * Var olan sayfaya dokunulmaz.
     */
    private function pages(App $app): void
    {
        $db = $app->db();
        if (!$db->tableExists('pages')) {
            return;
        }
        $pages = [
            'siralama-kurallari' => ['Sıralama ve öne çıkarma kuralları', 'yardim', 90],
            'satici-sozlesmesi' => ['Satıcı sözleşmesi', 'kurumsal', 95],
        ];
        foreach ($pages as $slug => [$title, $group, $sort]) {
            if ($db->value('SELECT id FROM pages WHERE slug = ?', [$slug])) {
                continue;
            }
            $db->insert('pages', ['slug' => $slug, 'title' => $title,
                'body' => (string) file_get_contents(__DIR__ . '/../data/' . $slug . '.html'), 'footer_group' => $group, 'sort' => $sort, 'active' => 1,
                'seo_title' => '', 'seo_description' => '', 'legacy_id' => 0, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        }
    }

    public function adminMenu(): array
    {
        return [
            ['label' => 'Satıcılar', 'url' => '/yonetim/saticilar', 'icon' => 'store', 'permission' => 'vendor.manage', 'order' => 20, 'group' => 'Pazaryeri'],
            ['label' => 'Satıcı davetleri', 'url' => '/yonetim/satici-davetleri', 'icon' => 'users', 'permission' => 'vendor.manage', 'order' => 24, 'group' => 'Pazaryeri'],
            ['label' => 'Marka yetkileri', 'url' => '/yonetim/marka-yetkileri', 'icon' => 'tag', 'permission' => 'vendor.products', 'order' => 26, 'group' => 'Pazaryeri'],
            ['label' => 'Marka talepleri', 'url' => '/yonetim/marka-talepleri', 'icon' => 'tag', 'permission' => 'vendor.products', 'order' => 27, 'group' => 'Pazaryeri'],
            ['label' => 'Müşteri-satıcı mesajları', 'url' => '/yonetim/satici-mesajlari', 'icon' => 'chat', 'permission' => 'vendor.manage', 'order' => 27, 'group' => 'Pazaryeri'],
            ['label' => 'Uyuşmazlıklar', 'url' => '/yonetim/uyusmazliklar', 'icon' => 'alert', 'permission' => 'vendor.manage', 'order' => 27, 'group' => 'Pazaryeri'],
            ['label' => 'Vitrin ve sponsorluk', 'url' => '/yonetim/ana-sayfa-vitrini', 'icon' => 'star', 'permission' => 'vendor.payouts', 'order' => 23, 'group' => 'Pazaryeri'],
            ['label' => 'Risk uyarıları', 'url' => '/yonetim/risk-uyarilari', 'icon' => 'alert', 'permission' => 'vendor.manage', 'order' => 28, 'group' => 'Pazaryeri'],
            ['label' => 'Pazaryeri raporları', 'url' => '/yonetim/pazaryeri-raporlari', 'icon' => 'chart', 'permission' => 'vendor.payouts', 'order' => 28, 'group' => 'Pazaryeri'],
            ['label' => 'Karar kayıtları', 'url' => '/yonetim/kararlar', 'icon' => 'file', 'permission' => 'vendor.manage', 'order' => 29, 'group' => 'Pazaryeri'],
            ['label' => 'Satıcı değerlendirmeleri', 'url' => '/yonetim/satici-degerlendirmeleri', 'icon' => 'star', 'permission' => 'vendor.products', 'order' => 26, 'group' => 'Pazaryeri'],
            ['label' => 'Şikâyetler', 'url' => '/yonetim/sikayetler', 'icon' => 'bell', 'permission' => 'vendor.products', 'order' => 25, 'group' => 'Pazaryeri'],
            ['label' => 'Ürün onayı', 'url' => '/yonetim/satici-urunleri', 'icon' => 'box', 'permission' => 'vendor.products', 'order' => 21, 'group' => 'Pazaryeri'],
            ['label' => 'Komisyon oranları', 'url' => '/yonetim/komisyon', 'icon' => 'percent', 'permission' => 'vendor.commission', 'order' => 22, 'group' => 'Pazaryeri'],
            ['label' => 'Hakediş ve ödemeler', 'url' => '/yonetim/hakedisler', 'icon' => 'card', 'permission' => 'vendor.payouts', 'order' => 23, 'group' => 'Pazaryeri'],
            ['label' => 'Komisyon faturaları', 'url' => '/yonetim/komisyon-faturalari', 'icon' => 'file', 'permission' => 'vendor.payouts', 'order' => 24, 'group' => 'Pazaryeri'],
            ['label' => 'Günlük mutabakat', 'url' => '/yonetim/mutabakat', 'icon' => 'chart', 'permission' => 'vendor.payouts', 'order' => 24, 'group' => 'Pazaryeri'],
            ['label' => 'Kargo desi tablosu', 'url' => '/yonetim/desi-tablosu', 'icon' => 'truck', 'permission' => 'vendor.payouts', 'order' => 25, 'group' => 'Pazaryeri'],
        ];
    }

    /** Satıcının süresi içinde yanıtlamadığı iade/değişim talepleri: kendiliğinden onay. @return int onaylanan */
    public static function autoApproveReturns(App $app): int
    {
        $limit = date('Y-m-d H:i:s', time() - Panel\ReturnsController::autoHours() * 3600);
        $rows = $app->db()->all("SELECT rr.id FROM return_requests rr JOIN order_items oi ON oi.id = rr.order_item_id JOIN vendors v ON v.id = oi.vendor_id
            WHERE rr.status = 'requested' AND v.is_platform = 0 AND rr.created_at < ? ORDER BY rr.id LIMIT 200", [$limit]);
        foreach ($rows as $r) {
            \Sp\Modules\Shop\Returns::setStatus($app, (int) $r['id'], 'approved', 'Satıcı süresi içinde yanıt vermediği için talebiniz onaylandı.', true, 'auto');
        }
        return count($rows);
    }
}
