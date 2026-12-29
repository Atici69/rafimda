<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

/** Talimat madde 7: telefonda alt navigasyon, yeterli dokunma alanı, satın al çubuğu alt menünün üstünde. */
final class MobileNavTest extends TestCase
{
    use Support\MarketHelpers;

    public function testBottomNavigationOnEveryStorePage(): void
    {
        $this->market();
        foreach (['/', '/urunler', '/sepet'] as $path) {
            $html = $this->request('GET', $path)->body;
            $this->assertContains('class="bottom-nav"', $html, $path);
            $nav = substr($html, (int) strpos($html, 'class="bottom-nav"'), 3000);
            foreach (['Ana sayfa', 'Kategoriler', 'Favoriler', 'Sepetim', 'Hesabım'] as $label) {
                $this->assertContains($label, $nav, "$path $label");
            }
        }
        $cart = $this->request('GET', '/sepet')->body;
        $nav = substr($cart, (int) strpos($cart, 'class="bottom-nav"'), 3000);
        $this->assertMatches('~href="[^"]*/sepet"[^>]*aria-current="page"~', $nav, 'bulunulan sayfa işaretli');
    }

    public function testMobileCss(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__) . '/themes/rafimda/assets/css/store.css');
        $this->assertMatches('/\.bottom-nav\{display:none\}/', $css);
        $this->assertMatches('/@media \(max-width:768px\)\{[^@]*\.bottom-nav\{display:grid/', $css, 'telefonda görünür');
        $this->assertMatches('/\.bottom-nav a,\.bottom-nav button\{[^}]*min-height:(4[4-9]|[5-9]\d)px/', $css, 'en az 44 px dokunma alanı');
        $this->assertMatches('/\.sticky-buy\{[^}]*bottom:calc\(var\(--bnav-h\)/', $css, 'satın al çubuğu alt menünün üstünde');
        $this->assertContains('env(safe-area-inset-bottom)', $css);
        $this->assertMatches('/\.burger,\.hdr-actions>a,\.search button\{min-width:44px;min-height:44px/', $css, 'başlık simgeleri 44 px');
        $this->assertMatches('/\.fav\{width:44px;height:44px\}/', $css, 'favori düğmesi 44 px');
    }
}
