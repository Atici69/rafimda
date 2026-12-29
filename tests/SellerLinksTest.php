<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

/** Üst şeritte "Satıcı ol" ve "Satıcı girişi" (Trendyol gibi); telefonda menüde ve alt menünün Hesabım sayfasında da ulaşılır. */
final class SellerLinksTest extends TestCase
{
    use Support\MarketHelpers;

    public function testTopStripAndMobileMenuHaveSellerLinks(): void
    {
        $this->market();
        $html = $this->request('GET', '/')->body;
        $top = substr($html, (int) strpos($html, 'class="topbar"'), 1500);
        $this->assertMatches('~href="[^"]*/satici-ol"[^>]*>[^<]*Satıcı ol~u', $top, 'üst şeritte satıcı ol');
        $this->assertMatches('~href="[^"]*/satici-paneli/giris"[^>]*>[^<]*Satıcı girişi~u', $top, 'üst şeritte satıcı girişi');
        $nav = substr($html, (int) strpos($html, 'id="site-nav"'), 6000);
        $this->assertContains('nav-seller', $nav, 'telefon menüsünde satıcı bağlantıları');
        $this->assertContains('/satici-paneli/giris', $nav);
        $css = (string) file_get_contents(dirname(__DIR__) . '/themes/rafimda/assets/css/store.css');
        $this->assertMatches('/\.topbar nav \.tb-seller\{/', $css, 'satıcı bağlantıları şeritte öne çıkar');
    }
}
