<?php
declare(strict_types=1);

namespace Sp\Tests;

/**
 * Canlı hata (1 Oca 2027, "Rafi düğmesi görünmüyor"): Ayarlar sayfası varsayılanı açık kutuları boş gösteriyordu; sayfa kaydedilince
 * Rafi, ürün onayı, satıcı iki adımlı giriş gibi ayarlar kapanıyordu.
 */
final class SettingsDefaultsTest extends TestCase
{
    public function testDefaultOnCheckboxesStayOnWhenSettingsAreSaved(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'marketing', 'vendor']);
        $this->loginAsAdmin();
        $page = $this->request('GET', '/yonetim/ayarlar')->body;
        $this->assertSame(1, preg_match('~<input type="checkbox" name="storefront__rafi" value="1" checked>~', $page), 'Rafi kutusu işaretli görünür');
        // sayfadaki işaretli kutularla kaydet (tarayıcının gönderdiği gibi)
        preg_match_all('~<input type="checkbox" name="([a-z0-9_]+)" value="1" checked>~', $page, $m);
        $post = array_fill_keys($m[1], '1');
        $this->request('POST', '/yonetim/ayarlar', $post);
        $s = $app->settings();
        foreach (['storefront.rafi', 'vendor.product_approval', 'vendor.two_factor', 'marketing.reviews_verified_only', 'shop.points_enabled'] as $k) {
            $this->assertSame('1', $s->get($k), "$k açık kalır");
        }
        $this->assertContains('data-rafi', $this->request('GET', '/')->body, 'Rafi düğmesi görünür');
    }

    public function testDashboardWarnsOnceAboutDefaultsTurnedOff(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop']);
        $app->settings()->set('storefront.rafi', '0');   // eski sürümde kaydedince kapanmış
        $this->loginAsAdmin();
        $dash = $this->request('GET', '/yonetim')->body;
        $this->assertContains('Şu ayarlar kapalı', $dash);
        $this->assertContains('Rafi alışveriş asistanı', $dash);
        $this->assertNotContains('data-rafi', $this->request('GET', '/')->body);
        $this->request('POST', '/yonetim/ayarlar', []);   // gözden geçirip kaydetti (kapalı bırakmayı seçti)
        $this->assertNotContains('Şu ayarlar kapalı', $this->request('GET', '/yonetim')->body, 'kaydedince uyarı kalkar');
    }

    /** Kodda varsayılanı açık olan her onay kutusunun Ayarlar alanında da varsayılanı açık olmalı. */
    public function testEveryDefaultOnCheckboxDeclaresItsDefault(): void
    {
        $root = dirname(__DIR__);
        $all = '';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/modules', \FilesystemIterator::SKIP_DOTS)) as $f) {
            if (str_ends_with((string) $f, '.php')) {
                $all .= file_get_contents((string) $f) . "\n";
            }
        }
        foreach (glob($root . '/themes/*/*.php') ?: [] as $f) {
            $all .= file_get_contents($f) . "\n";
        }
        preg_match_all("~\\['key' => '([a-z0-9_.]+)'[^\\]]*?'type' => 'bool'[^\\]]*\\]~", $all, $m, PREG_SET_ORDER);
        $this->assertTrue(count($m) > 20, 'onay kutuları bulundu');
        $missing = [];
        foreach ($m as $x) {
            $k = preg_quote($x[1], '~');
            $on = preg_match("~setting\\(\\s*'$k'\\s*,\\s*'1'\\s*\\)~", $all) || preg_match("~bool\\(\\s*'$k'\\s*,\\s*true\\s*\\)~", $all);
            if ($on && !str_contains($x[0], "'default' => '1'")) {
                $missing[] = $x[1];
            }
        }
        $this->assertSame([], $missing);
    }
}
