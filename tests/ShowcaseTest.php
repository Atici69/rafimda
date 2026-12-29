<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\App;
use Sp\Tests\Support\MarketHelpers;

require_once __DIR__ . '/support/MarketHelpers.php';

/**
 * Ücretli ana sayfa vitrini (Yakup, 29 Aralık): satıcı sabit ücretli bir paket alır (15, 20, 30 gün), paket süresince
 * bütün ürünleri ana sayfadaki "Öne çıkan mağaza ürünleri" bölümünde sırayla gösterilir. Ücret satıcı bakiyesinden düşer
 * ya da havaleyle ödenir; yönetim onaylar, iptal eder, paketleri düzenler. Aynı anda gösterilen satıcı sayısı sınırlıdır,
 * sıra dolunca kampanya ilk boşalan zamana planlanır. Satıcı panelinde gösterim, tıklama ve sipariş sayıları görünür.
 */
final class ShowcaseTest extends TestCase
{
    use MarketHelpers;

    private function sellerLogin(App $app, int $vid): void
    {
        $this->logout();
        $email = (string) $app->db()->value('SELECT email FROM vendor_users WHERE vendor_id = ?', [$vid]);
        $this->assertSame(302, $this->request('POST', '/satici-paneli/giris', ['email' => $email, 'password' => 'satici-sifre-123'])->status);
    }

    private function packageId(App $app, int $days, string $placement = 'home'): int
    {
        return (int) $app->db()->value('SELECT id FROM showcase_packages WHERE days = ? AND placement = ?', [$days, $placement]);
    }

    /** @return array{0: App, 1: int, 2: list<int>} */
    private function seller(int $products = 3, float $balance = 20000): array
    {
        $app = $this->market();
        $vid = $this->vendor($app, 'Vitrin Satici', '5555555555');
        $pids = [];
        for ($i = 1; $i <= $products; $i++) {
            $pids[] = $this->product($app, $vid, "Vitrin Ürünü $i", 100 * $i);
        }
        if ($balance > 0) {
            $app->container->get('vendor.ledger')->adjust($vid, $balance, 'Test bakiyesi', 1);
        }
        return [$app, $vid, $pids];
    }

    private function buyAndApprove(App $app, int $vid, int $days = 20): int
    {
        $this->sellerLogin($app, $vid);
        $this->request('POST', '/satici-paneli/vitrin', ['package_id' => (string) $this->packageId($app, $days), 'pay' => 'balance', 'accept' => '1']);
        $cid = (int) $app->db()->value('SELECT id FROM showcase_campaigns WHERE vendor_id = ? ORDER BY id DESC', [$vid]);
        $this->logout();
        $this->loginAsAdmin();
        $this->assertSame(302, $this->request('POST', '/yonetim/ana-sayfa-vitrini/' . $cid . '/onayla')->status);
        $this->logout();
        return $cid;
    }

    public function testDefaultPackagesAndHomeSection(): void
    {
        $app = $this->market();
        $rows = $app->db()->all("SELECT days, price, active FROM showcase_packages WHERE placement = 'home' ORDER BY days");
        $this->assertSame([15, 20, 30], array_map(fn($r) => (int) $r['days'], $rows));
        $this->assertSame([7500.0, 10000.0, 14000.0], array_map(fn($r) => (float) $r['price'], $rows));
        $cat = $app->db()->all("SELECT days, price FROM showcase_packages WHERE placement = 'category' ORDER BY days");
        $this->assertSame([2500.0, 3250.0, 4500.0], array_map(fn($r) => (float) $r['price'], $cat));
        $this->assertSame(1, (int) $app->db()->value("SELECT COUNT(*) FROM home_sections WHERE type = 'showcase'"));
        // kampanya yokken ana sayfada bölüm görünmez (boşluk bırakmaz)
        $this->assertNotContains('Öne çıkan mağaza ürünleri', $this->request('GET', '/')->body);
    }

    public function testSellerSeesBenefitsAndBuysWithBalance(): void
    {
        [$app, $vid] = $this->seller(3, 9000);
        $this->sellerLogin($app, $vid);
        $page = $this->request('GET', '/satici-paneli/vitrin')->body;
        $this->assertContains('Ana sayfada gösterilmenin faydaları', $page);
        $this->assertContains('20 gün', $page);
        $this->assertContains('satış garantisi', $page);
        // bakiye yetmiyor
        $this->request('POST', '/satici-paneli/vitrin', ['package_id' => (string) $this->packageId($app, 20), 'pay' => 'balance', 'accept' => '1']);
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM showcase_campaigns'));
        // 15 günlük paket 7.500 TL: bakiye yeter, kayıt düşer, onay bekler
        $this->request('POST', '/satici-paneli/vitrin', ['package_id' => (string) $this->packageId($app, 15), 'pay' => 'balance', 'accept' => '1']);
        $c = $app->db()->first('SELECT * FROM showcase_campaigns WHERE vendor_id = ?', [$vid]);
        $this->assertSame('pending', $c['status']);
        $this->assertSame(15, (int) $c['days']);
        $this->assertSame(-7500.0, (float) $app->db()->value("SELECT SUM(amount) FROM vendor_ledger WHERE vendor_id = ? AND type = 'showcase'", [$vid]));
        $this->assertSame(1500.0, $app->container->get('vendor.ledger')->balance($vid)['available']);
        // bekleyen kampanya varken ikincisi alınamaz
        $app->container->get('vendor.ledger')->adjust($vid, 10000, 'Ek', 1);
        $this->request('POST', '/satici-paneli/vitrin', ['package_id' => (string) $this->packageId($app, 15), 'pay' => 'balance', 'accept' => '1']);
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM showcase_campaigns'));
    }

    public function testSellerWithoutLiveProductsCannotBuy(): void
    {
        [$app, $vid] = $this->seller(0);
        $this->sellerLogin($app, $vid);
        $this->request('POST', '/satici-paneli/vitrin', ['package_id' => (string) $this->packageId($app, 15), 'pay' => 'balance', 'accept' => '1']);
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM showcase_campaigns'));
    }

    public function testApprovedCampaignShowsAllProductsInRotationOnHome(): void
    {
        [$app, $vid, $pids] = $this->seller(3);
        $db = $app->db();
        $sid = (int) $db->value("SELECT id FROM home_sections WHERE type = 'showcase'");
        $db->update('home_sections', ['config' => json_encode(['limit' => 2])], ['id' => $sid]);
        $cid = $this->buyAndApprove($app, $vid, 20);
        $c = $db->first('SELECT * FROM showcase_campaigns WHERE id = ?', [$cid]);
        $this->assertSame('approved', $c['status']);
        $this->assertSame(20 * 86400, strtotime((string) $c['ends_at']) - strtotime((string) $c['starts_at']));
        $seen = [];
        for ($i = 0; $i < 2; $i++) {
            $body = $this->request('GET', '/')->body;
            $this->assertContains('Öne çıkan mağaza ürünleri', $body);
            $this->assertContains('Sponsorlu', $body);
            foreach ($pids as $n => $pid) {
                if (str_contains($body, 'Vitrin Ürünü ' . ($n + 1))) {
                    $seen[$pid] = true;
                }
            }
        }
        $this->assertSame(3, count($seen), 'iki gösterimde üç ürünün hepsi sırayla çıkmalı');
        $this->assertSame(4, (int) $db->value('SELECT impressions FROM showcase_campaigns WHERE id = ?', [$cid]));
        // tüm ürünler sayfası
        $all = $this->request('GET', '/one-cikan-magaza-urunleri')->body;
        foreach ([1, 2, 3] as $n) {
            $this->assertContains('Vitrin Ürünü ' . $n, $all);
        }
    }

    public function testClickAndOrderAreCountedForTheSeller(): void
    {
        [$app, $vid, $pids] = $this->seller(2);
        $cid = $this->buyAndApprove($app, $vid, 15);
        $r = $this->request('GET', '/vitrin/tik/' . $cid . '/' . $pids[0]);
        $this->assertSame(302, $r->status);
        $this->request('GET', '/vitrin/tik/' . $cid . '/' . $pids[0]);   // aynı oturumda ikinci tık sayılmaz
        $this->assertSame(1, (int) $app->db()->value('SELECT clicks FROM showcase_campaigns WHERE id = ?', [$cid]));
        // başka satıcının ürünüyle tık sayılmaz
        $other = $this->vendor($app, 'Baska Satici', '6666666666');
        $op = $this->product($app, $other, 'Başka Ürün', 50);
        $this->request('GET', '/vitrin/tik/' . $cid . '/' . $op);
        $this->assertSame(1, (int) $app->db()->value('SELECT clicks FROM showcase_campaigns WHERE id = ?', [$cid]));
        $this->order($app, [$pids[0]]);
        $c = $app->db()->first('SELECT * FROM showcase_campaigns WHERE id = ?', [$cid]);
        $this->assertSame(1, (int) $c['sales_count']);
        $this->assertSame(100.0, (float) $c['sales_amount']);
        $this->sellerLogin($app, $vid);
        $page = $this->request('GET', '/satici-paneli/vitrin')->body;
        $this->assertContains('Tıklama', $page);
        $this->assertContains('Sipariş', $page);
        // diğer satıcı bu kampanyayı görmez
        $this->sellerLogin($app, $other);
        $this->assertNotContains('15 gün · ', $this->request('GET', '/satici-paneli/vitrin')->body);
    }

    public function testExpiredCampaignEndsAndLeavesHome(): void
    {
        [$app, $vid] = $this->seller(1);
        $cid = $this->buyAndApprove($app, $vid, 15);
        $db = $app->db();
        $db->update('showcase_campaigns', ['starts_at' => date('Y-m-d H:i:s', time() - 20 * 86400), 'ends_at' => date('Y-m-d H:i:s', time() - 60)], ['id' => $cid]);
        $this->assertNotContains('Öne çıkan mağaza ürünleri', $this->request('GET', '/')->body);
        $this->assertSame(1, $app->container->get('vendor.showcase')->expire());
        $this->assertSame('ended', $db->value('SELECT status FROM showcase_campaigns WHERE id = ?', [$cid]));
    }

    public function testAdminCancelRefundsUnusedDays(): void
    {
        [$app, $vid] = $this->seller(1);
        $cid = $this->buyAndApprove($app, $vid, 20);
        $db = $app->db();
        // 5 gün kullanılmış: 15 günlük kısım iade önerilir
        $db->update('showcase_campaigns', ['starts_at' => date('Y-m-d H:i:s', time() - 5 * 86400), 'ends_at' => date('Y-m-d H:i:s', time() + 15 * 86400)], ['id' => $cid]);
        $this->assertSame(7500.0, $app->container->get('vendor.showcase')->suggestedRefund($db->first('SELECT * FROM showcase_campaigns WHERE id = ?', [$cid])));
        $this->loginAsAdmin();
        $this->request('POST', '/yonetim/ana-sayfa-vitrini/' . $cid . '/iptal', ['refund' => '7500', 'reason' => 'Satıcı isteği']);
        $this->assertSame('cancelled', $db->value('SELECT status FROM showcase_campaigns WHERE id = ?', [$cid]));
        $this->assertSame(-2500.0, (float) $db->value("SELECT SUM(amount) FROM vendor_ledger WHERE vendor_id = ? AND type IN ('showcase','showcase_refund')", [$vid]));
        // iade, ödenen tutarı aşamaz
        $cid2 = $this->buyAndApprove($app, $vid, 15);
        $this->loginAsAdmin();
        $this->request('POST', '/yonetim/ana-sayfa-vitrini/' . $cid2 . '/iptal', ['refund' => '99999', 'reason' => 'Deneme']);
        $this->assertSame('approved', $db->value('SELECT status FROM showcase_campaigns WHERE id = ?', [$cid2]));
    }

    public function testBankTransferWaitsForAdminConfirmation(): void
    {
        [$app, $vid] = $this->seller(1, 0);
        $this->sellerLogin($app, $vid);
        $this->request('POST', '/satici-paneli/vitrin', ['package_id' => (string) $this->packageId($app, 30), 'pay' => 'bank', 'accept' => '1']);
        $c = $app->db()->first('SELECT * FROM showcase_campaigns WHERE vendor_id = ?', [$vid]);
        $this->assertSame('awaiting_payment', $c['status']);
        $this->assertSame(0, (int) $app->db()->value("SELECT COUNT(*) FROM vendor_ledger WHERE type = 'showcase'"));
        $this->logout();
        $this->loginAsAdmin();
        $this->request('POST', '/yonetim/ana-sayfa-vitrini/' . $c['id'] . '/odeme-alindi', ['reference' => 'DEKONT-77']);
        $c = $app->db()->first('SELECT * FROM showcase_campaigns WHERE id = ?', [$c['id']]);
        $this->assertSame('approved', $c['status']);
        $this->assertSame('DEKONT-77', $c['payment_ref']);
    }

    public function testSlotLimitSchedulesNextCampaign(): void
    {
        [$app, $vid] = $this->seller(1);
        $app->settings()->set('vendor.showcase_max_active', '1');
        $first = $this->buyAndApprove($app, $vid, 15);
        $other = $this->vendor($app, 'Ikinci Satici', '7777777777');
        $this->product($app, $other, 'İkinci Ürün', 80);
        $app->container->get('vendor.ledger')->adjust($other, 20000, 'Test', 1);
        $second = $this->buyAndApprove($app, $other, 20);
        $db = $app->db();
        $this->assertSame($db->value('SELECT ends_at FROM showcase_campaigns WHERE id = ?', [$first]), $db->value('SELECT starts_at FROM showcase_campaigns WHERE id = ?', [$second]));
        $this->request('GET', '/');
        $this->assertSame(0, (int) $db->value('SELECT impressions FROM showcase_campaigns WHERE id = ?', [$second]), 'sırası gelmeyen kampanya gösterilmez');
        $this->assertTrue((int) $db->value('SELECT impressions FROM showcase_campaigns WHERE id = ?', [$first]) > 0);
    }

    /** @return array{0: int, 1: int, 2: int} [kök, alt kategori, başka kök] */
    private function categories(App $app): array
    {
        $root = $this->category($app, 'Elektrikli Ev Aletleri Test');
        $leaf = $this->category($app, 'Kahve Makinesi', $root);
        $other = $this->category($app, 'Kitap Test');
        return [$root, $leaf, $other];
    }

    private function category(App $app, string $name, int $parent = 0): int
    {
        $db = $app->db();
        $id = $db->insert('categories', ['parent_id' => $parent, 'name' => $name, 'slug' => slugify($name), 'description' => '', 'sort' => 0, 'active' => 1, 'in_menu' => 1,
            'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $app->container->get('catalog')->flush();
        return $id;
    }

    public function testCategoryPriceUsesInheritedMultiplier(): void
    {
        $app = $this->market();
        [$root, $leaf, $other] = $this->categories($app);
        $s = $app->container->get('vendor.showcase');
        $pk = $app->db()->first("SELECT * FROM showcase_packages WHERE placement = 'category' AND days = 20");
        $this->assertSame(3250.0, $s->priceFor($pk, $leaf));
        $this->loginAsAdmin();
        $this->request('POST', '/yonetim/ana-sayfa-vitrini/carpanlar', ['new_category' => (string) $root, 'new_multiplier' => '1,5']);
        $this->assertSame(4875.0, $s->priceFor($pk, $leaf), 'alt kategori üst kategorinin çarpanını kullanır');
        $this->request('POST', '/yonetim/ana-sayfa-vitrini/carpanlar', ['new_category' => (string) $leaf, 'new_multiplier' => '2']);
        $this->assertSame(6500.0, $s->priceFor($pk, $leaf));
        $this->assertSame(3250.0, $s->priceFor($pk, $other));
        $home = $app->db()->first("SELECT * FROM showcase_packages WHERE placement = 'home' AND days = 20");
        $this->assertSame(10000.0, $s->priceFor($home, $leaf), 'ana sayfa fiyatı çarpandan etkilenmez');
    }

    public function testCategorySponsorshipShowsOnCategoryPageOnly(): void
    {
        $app = $this->market();
        [$root, $leaf, $other] = $this->categories($app);
        $vid = $this->vendor($app, 'Kahve Satici', '8888888888');
        $p1 = $this->product($app, $vid, 'Espresso Makinesi', 3000, $leaf);
        $this->product($app, $vid, 'Roman Kitabı', 90, $other);
        $app->container->get('vendor.ledger')->adjust($vid, 5000, 'Test', 1);
        $this->sellerLogin($app, $vid);
        $this->assertContains('Kahve Makinesi', $this->request('GET', '/satici-paneli/vitrin')->body);
        $this->assertContains('3.250', $this->request('GET', '/satici-paneli/vitrin?kategori=' . $root)->body);
        // ürünü olmayan kategori seçilemez
        $empty = $this->category($app, 'Bahçe Test');
        $this->request('POST', '/satici-paneli/vitrin', ['package_id' => (string) $this->packageId($app, 20, 'category'), 'category_id' => (string) $empty, 'pay' => 'balance', 'accept' => '1']);
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM showcase_campaigns'));
        $this->request('POST', '/satici-paneli/vitrin', ['package_id' => (string) $this->packageId($app, 20, 'category'), 'category_id' => (string) $root, 'pay' => 'balance', 'accept' => '1']);
        $c = $app->db()->first('SELECT * FROM showcase_campaigns');
        $this->assertSame('category', $c['placement']);
        $this->assertSame($root, (int) $c['category_id']);
        $this->assertSame(3250.0, (float) $c['price']);
        // aynı anda ana sayfa kampanyası da alınabilir (ayrı yer)
        $this->logout();
        $this->loginAsAdmin();
        $this->request('POST', '/yonetim/ana-sayfa-vitrini/' . $c['id'] . '/onayla');
        $this->logout();
        $cats = $app->container->get('catalog')->categories();
        // alt kategori sayfasında sponsorlu bant ve satıcının o kategorideki ürünü
        $page = $this->request('GET', '/kategori/' . $cats[$leaf]['slug'])->body;
        $this->assertContains('Sponsorlu ürünler', $page);
        $this->assertContains('/vitrin/tik/' . $c['id'] . '/' . $p1, $page);
        $this->assertNotContains('Roman Kitabı', $page);
        // başka kategoride ve ana sayfa bandında görünmez
        $this->assertNotContains('Sponsorlu ürünler', $this->request('GET', '/kategori/' . $cats[$other]['slug'])->body);
        $this->assertNotContains('/vitrin/tik/', $this->request('GET', '/')->body);
    }

    public function testMixingPutsOneSponsoredCardPerSixWhenEnabled(): void
    {
        [$app, $vid, $pids] = $this->seller(2);
        $other = $this->vendor($app, 'Organik Satici', '9999999999');
        for ($i = 1; $i <= 12; $i++) {
            $this->product($app, $other, "Organik Ürün $i", 50 + $i);
        }
        $cid = $this->buyAndApprove($app, $vid, 15);
        $db = $app->db();
        $db->update('home_sections', ['active' => 0], ['type' => 'showcase']);
        $s = $app->container->get('vendor.showcase');
        $rows = $app->container->get('catalog')->query(['vendor' => $other], 1, 12)['rows'];
        $this->assertSame(0, count(array_filter($s->mix($rows, 'home'), fn($r) => !empty($r['_campaign']))), 'varsayılan kapalı');
        $app->settings()->set('vendor.showcase_mix', '1');
        $mixed = $s->mix($rows, 'home');
        $this->assertSame(12, count($mixed));
        $sp = array_keys(array_filter($mixed, fn($r) => !empty($r['_campaign'])));
        $this->assertSame([5, 11], $sp);
        $this->assertSame($cid, (int) $mixed[5]['_campaign']);
    }

    public function testAdminManagesPackagesAndRejectionRefunds(): void
    {
        [$app, $vid] = $this->seller(1);
        $db = $app->db();
        $this->loginAsAdmin();
        $this->assertSame(200, $this->request('GET', '/yonetim/ana-sayfa-vitrini')->status);
        $this->request('POST', '/yonetim/ana-sayfa-vitrini/paketler', ['packages' => [
            ['id' => (string) $this->packageId($app, 15), 'name' => '15 günlük vitrin', 'days' => '15', 'price' => '8000', 'active' => '1'],
            ['id' => (string) $this->packageId($app, 30), 'name' => '30 günlük vitrin', 'days' => '30', 'price' => '14000', 'active' => '0'],
        ], 'new' => ['name' => '7 günlük deneme', 'days' => '7', 'price' => '3000', 'active' => '1']]);
        $this->assertSame(8000.0, (float) $db->value('SELECT price FROM showcase_packages WHERE days = 15'));
        $this->assertSame(0, (int) $db->value('SELECT active FROM showcase_packages WHERE days = 30'));
        $this->assertSame(3000.0, (float) $db->value('SELECT price FROM showcase_packages WHERE days = 7'));
        // kapalı paket satın alınamaz
        $this->sellerLogin($app, $vid);
        $this->assertNotContains('30 günlük vitrin', $this->request('GET', '/satici-paneli/vitrin')->body);
        $this->request('POST', '/satici-paneli/vitrin', ['package_id' => (string) $this->packageId($app, 30), 'pay' => 'balance', 'accept' => '1']);
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM showcase_campaigns'));
        // onay bekleyen kampanya reddedilince ücret iade edilir
        $this->request('POST', '/satici-paneli/vitrin', ['package_id' => (string) $this->packageId($app, 15), 'pay' => 'balance', 'accept' => '1']);
        $cid = (int) $db->value('SELECT id FROM showcase_campaigns');
        $this->logout();
        $this->loginAsAdmin();
        $this->request('POST', '/yonetim/ana-sayfa-vitrini/' . $cid . '/reddet', ['reason' => 'Ürün görselleri yetersiz']);
        $this->assertSame('rejected', $db->value('SELECT status FROM showcase_campaigns WHERE id = ?', [$cid]));
        $this->assertSame(0.0, (float) $db->value("SELECT SUM(amount) FROM vendor_ledger WHERE vendor_id = ? AND type IN ('showcase','showcase_refund')", [$vid]));
    }
}
