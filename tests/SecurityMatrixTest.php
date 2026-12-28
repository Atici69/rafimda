<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

use Sp\Core\Api\Webhooks;

/**
 * Güvenlik denetimi (geliştirme talebi #6): satıcılar arası yalıtım (IDOR), rol sınırları, CSRF, XSS,
 * SQL enjeksiyonu, dosya yükleme, SSRF ve istek sınırı.
 */
final class SecurityMatrixTest extends TestCase
{
    use Support\MarketHelpers;

    private function sellerLogin(string $email): void
    {
        $this->request('POST', '/satici-paneli/cikis');
        $r = $this->request('POST', '/satici-paneli/giris', ['email' => $email, 'password' => 'satici-sifre-123']);
        $this->assertSame(302, $r->status, 'satıcı girişi');
    }

    public function testSellerCannotReachAnotherSellersProductsOrdersOrFiles(): void
    {
        $app = $this->market();
        $a = $this->vendor($app, 'Satici A', '1111111111');
        $b = $this->vendor($app, 'Satici B', '2222222222');
        $pa = $this->product($app, $a, 'A Ürünü', 100);
        $pb = $this->product($app, $b, 'B Ürünü', 200);
        $this->order($app, [$pa, $pb]);
        $db = $app->db();
        $voB = (int) $db->value('SELECT id FROM vendor_orders WHERE vendor_id = ?', [$b]);
        $voA = (int) $db->value('SELECT id FROM vendor_orders WHERE vendor_id = ?', [$a]);
        $this->assertTrue($voA > 0 && $voB > 0);

        $this->sellerLogin('satici-a@satici.test');
        $this->assertSame(200, $this->request('GET', "/satici-paneli/siparisler/$voA")->status, 'kendi paketi açılır');

        $gets = ["/satici-paneli/urunler/$pb", "/satici-paneli/siparisler/$voB", "/satici-paneli/siparisler/$voB/etiket"];
        foreach ($gets as $path) {
            $res = $this->request('GET', $path);
            $this->assertTrue(in_array($res->status, [302, 403, 404], true), "GET $path → {$res->status}");
            $this->assertNotContains('B Ürünü', $res->status === 200 ? $res->body : '', $path);
        }
        $posts = [
            ["/satici-paneli/urunler/$pb", ['name' => 'Ele geçirildi', 'price' => '1']],
            ["/satici-paneli/urunler/$pb/stok-fiyat", ['price' => '1', 'stock' => '0']],
            ["/satici-paneli/urunler/$pb/arsiv", []],
            ["/satici-paneli/urunler/$pb/sil", []],
            ["/satici-paneli/siparisler/$voB", ['status' => 'shipped', 'tracking_number' => 'X']],
            ["/satici-paneli/siparisler/$voB/kalem-iptal", ['items' => ['1' => '1'], 'reason' => 'stok']],
            ["/satici-paneli/siparisler/$voB/gonderi", []],
            ["/satici-paneli/siparisler/$voB/geri-alindi", []],
        ];
        foreach ($posts as [$path, $post]) {
            $res = $this->request('POST', $path, $post);
            $this->assertTrue(in_array($res->status, [302, 403, 404, 422], true), "POST $path → {$res->status}");
        }
        $p = $db->first('SELECT * FROM products WHERE id = ?', [$pb]);
        $this->assertSame('B Ürünü', $p['name']);
        $this->assertSame(200.0, (float) $p['price']);
        $this->assertSame(1, (int) $p['active']);
        $this->assertSame('processing', (string) $db->value('SELECT status FROM vendor_orders WHERE id = ?', [$voB]));
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM shipments WHERE vendor_order_id = ?', [$voB]));
        // satıcı listelerinde başka satıcının verisi görünmez
        foreach (['/satici-paneli/urunler', '/satici-paneli/siparisler', '/satici-paneli/finans'] as $path) {
            $this->assertNotContains('B Ürünü', $this->request('GET', $path)->body, $path);
        }
    }

    public function testRoleBoundaries(): void
    {
        $app = $this->market();
        $this->vendor($app, 'Satici A', '1111111111');
        $this->sellerLogin('satici-a@satici.test');
        $r = $this->request('GET', '/yonetim/saticilar');
        $this->assertTrue(in_array($r->status, [302, 403], true), 'satıcı yönetim paneline giremez');
        $this->request('POST', '/satici-paneli/cikis');
        $r = $this->request('GET', '/satici-paneli/siparisler');
        $this->assertTrue(in_array($r->status, [302, 403], true), 'girişsiz satıcı paneli açılmaz');
        $r = $this->request('GET', '/yonetim');
        $this->assertTrue(in_array($r->status, [302, 403], true), 'girişsiz yönetim paneli açılmaz');
    }

    public function testCsrfIsRequiredOnStateChangingRequests(): void
    {
        $app = $this->market();
        $a = $this->vendor($app, 'Satici A', '1111111111');
        $pa = $this->product($app, $a, 'A Ürünü', 100);
        foreach ([['/sepet/ekle', ['product_id' => (string) $pa, 'qty' => '1']], ['/yonetim/giris', ['email' => 'admin@test.local', 'password' => 'cok-gizli-sifre-123']],
                     ['/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']], ['/hesabim/kayit', ['email' => 'x@test.local']]] as [$path, $post]) {
            $res = $this->request('POST', $path, $post + ['_csrf' => 'sahte']);
            $this->assertTrue(in_array($res->status, [403, 419], true), "CSRF olmadan $path → {$res->status}");
        }
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM cart_items'));
    }

    public function testUserTextIsEscapedEverywhereItIsShown(): void
    {
        $app = $this->market();
        $xss = '<script>alert(1)</script><img src=x onerror=alert(2)>';
        $a = $this->vendor($app, 'Satici A', '1111111111');
        $app->db()->update('vendors', ['name' => 'Mağaza ' . $xss, 'about' => $xss], ['id' => $a]);
        $pa = $this->product($app, $a, 'Ürün ' . $xss, 100);
        $product = $app->db()->first('SELECT * FROM products WHERE id = ?', [$pa]);
        $slug = (string) $app->db()->value('SELECT slug FROM vendors WHERE id = ?', [$a]);
        $pages = [(string) parse_url($app->container->get('catalog')->productUrl($product), PHP_URL_PATH), '/magaza/' . $slug, '/ara?q=' . rawurlencode($xss), '/'];
        foreach ($pages as $path) {
            $body = $this->request('GET', $path)->body;
            $this->assertNotContains('<script>alert(1)</script>', $body, $path);
            $this->assertNotContains('onerror=alert(2)>', $body, $path);
        }
    }

    public function testInjectionInSearchAndFiltersIsHarmless(): void
    {
        $app = $this->market();
        $a = $this->vendor($app, 'Satici A', '1111111111');
        $this->product($app, $a, 'A Ürünü', 100);
        $bad = ["' OR 1=1 -- ", '1; DROP TABLE products; --', "\") UNION SELECT password FROM users -- ", '%%%', str_repeat('a', 5000)];
        foreach ($bad as $q) {
            foreach (['/ara?q=' . rawurlencode($q), '/ara?q=a&marka=' . rawurlencode($q), '/ara?q=a&sirala=' . rawurlencode($q) . '&min=' . rawurlencode($q), '/ara/oneri?q=' . rawurlencode($q)] as $path) {
                $res = $this->request('GET', $path);
                $this->assertTrue($res->status < 500, "$path → {$res->status}");
                $this->assertNotContains('cok-gizli', $res->body);
                $this->assertNotContains('$2y$', $res->body, 'parola özeti sızmaz');
            }
        }
        $this->assertTrue((int) $app->db()->value('SELECT COUNT(*) FROM products') > 0, 'tablo yerinde');
    }

    public function testDisguisedScriptUploadsAreRejected(): void
    {
        $app = $this->market();
        $php = sys_get_temp_dir() . '/sec-' . bin2hex(random_bytes(4));
        file_put_contents($php, "<?php system(\$_GET['c']); ?>");
        $fake = fn(string $name, string $type) => ['name' => $name, 'type' => $type, 'tmp_name' => $php, 'error' => UPLOAD_ERR_OK, 'size' => filesize($php)];
        $v = $app->container->get('vendors');
        $errors = $v->validateApplication(['type' => 'company'], ['tax_plate' => $fake('levha.pdf', 'application/pdf'), 'signature' => $fake('imza.jpg', 'image/jpeg')]);
        $this->assertTrue(isset($errors['doc_tax_plate'], $errors['doc_signature']), 'PHP içerikli belge reddedilir');
        $thrown = false;
        try {
            $app->container->get('media')->storeUpload($fake('kedi.png', 'image/png'));
        } catch (\Throwable $e) {
            $thrown = true;
        }
        $this->assertTrue($thrown, 'PHP içerikli görsel reddedilir');
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM media'));
        // yükleme klasörlerinde PHP çalışmaz (.htaccess kuralı)
        $ht = (string) file_get_contents(SP_ROOT . '/.htaccess');
        $this->assertContains('storage/uploads|themes/[^/]+/assets|modules/[^/]+/assets)/.*\.(php|phtml|phar)$ - [F,L]', $ht);
        $this->assertContains('private|labels)', $ht);
    }

    public function testServerSideRequestsToInternalAddressesAreRefused(): void
    {
        $app = $this->market();
        foreach (['http://127.0.0.1/x.png', 'http://localhost/x.png', 'http://169.254.169.254/latest/meta-data/', 'http://10.0.0.5/a.jpg', 'http://[::1]/a.png',
                     'http://192.168.1.1/a.png', 'file:///etc/passwd', 'gopher://127.0.0.1:6379/_', 'http://0.0.0.0/a.png'] as $url) {
            $this->assertFalse(Webhooks::safeUrl($url), "güvensiz adres kabul edildi: $url");
            $thrown = false;
            try {
                $app->container->get('media')->storeFromUrl($url);
            } catch (\Throwable $e) {
                $thrown = true;
            }
            $this->assertTrue($thrown, "görsel indirme iç adrese gitti: $url");
        }
    }

    public function testRateLimitsOnSensitiveForms(): void
    {
        $this->market();
        $last = 0;
        for ($i = 0; $i < 12; $i++) {
            $last = $this->request('POST', '/yonetim/giris', ['email' => 'admin@test.local', 'password' => 'yanlis-sifre-' . $i])->status;
        }
        $this->assertSame(429, $last, 'yönetim girişinde deneme sınırı');
        $codes = [];
        for ($i = 0; $i < 7; $i++) {
            $codes[] = $this->request('POST', '/satici-ol', ['name' => 'x'])->status;
        }
        $this->assertSame(429, end($codes), 'satıcı başvurusunda istek sınırı');
    }

    public function testRepeatedCallbacksAndStatusChangesAreIdempotent(): void
    {
        $app = $this->market();
        $a = $this->vendor($app, 'Satici A', '1111111111');
        $pa = $this->product($app, $a, 'A Ürünü', 100);
        $o = $this->order($app, [$pa]);
        $orders = $app->container->get('orders');
        // ödeme kuruluşu aynı bildirimi tekrar gönderir (ağ hatası, yeniden deneme)
        for ($i = 0; $i < 3; $i++) {
            $orders->applyPayment(new \Sp\Modules\Shop\Payment\PaymentResult($o['number'], true, 'T1', (float) $o['grand_total']));
        }
        $db = $app->db();
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM vendor_orders WHERE order_id = ?', [$o['id']]), 'paket bir kez oluşur');
        $this->assertSame(9, (int) $db->value('SELECT stock FROM products WHERE id = ?', [$pa]), 'stok bir kez düşer');
        $vo = (int) $db->value('SELECT id FROM vendor_orders WHERE order_id = ?', [$o['id']]);
        $split = $app->container->get('vendor.split');
        $split->setStatus($vo, 'shipped', ['tracking_number' => 'T']);
        $split->setStatus($vo, 'delivered');
        $split->setStatus($vo, 'delivered');
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM vendor_ledger WHERE vendor_id = ? AND type = 'sale'", [$a]), 'hakediş bir kez yazılır');
        // ödeme iki kez kaydedilemez: bakiye kadar
        $db->query('UPDATE vendor_ledger SET available_at = ? WHERE vendor_id = ?', [date('Y-m-d H:i:s', time() - 60), $a]);
        $ledger = $app->container->get('vendor.ledger');
        $first = $ledger->payout($a, 90.0, 'H1', 1);
        $second = $ledger->payout($a, 90.0, 'H2', 1);
        $this->assertSame(null, $first);
        $this->assertTrue(is_string($second), 'bakiyeyi aşan ikinci ödeme reddedilir');
        $this->assertSame(0.0, $ledger->balance($a)['total']);
    }
}
