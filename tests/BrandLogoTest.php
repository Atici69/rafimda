<?php
declare(strict_types=1);

namespace Sp\Tests;

/** Rafımda logosu "Açılan Kutu" (Yakup, 29 Aralık): üstte beyaz zemin sürümü, altbilgide koyu zemin sürümü, favicon ve uygulama simgeleri. */
final class BrandLogoTest extends TestCase
{
    private const DIR = __DIR__ . '/../themes/rafimda/assets/img/';

    public function testLogoFilesArePresentAndSafe(): void
    {
        foreach (['logo.svg', 'logo-light.svg', 'logo-mark.svg', 'logo-mark-light.svg', 'favicon.svg', 'favicon.ico', 'favicon-16x16.png', 'favicon-32x32.png',
            'favicon-48x48.png', 'apple-touch-icon.png', 'icon-192.png', 'icon-512.png', 'site.webmanifest'] as $f) {
            $this->assertTrue(is_file(self::DIR . $f), $f);
        }
        foreach (glob(self::DIR . '*.svg') ?: [] as $svg) {
            $this->assertSame(0, preg_match('/<script|on[a-z]+\s*=|href\s*=\s*"https?:/i', (string) file_get_contents($svg)), basename($svg) . ' güvenli olmalı');
        }
        $this->assertTrue(!is_file(self::DIR . 'logo-original.webp'), 'eski yer tutucu logo kaldırıldı');
        $m = json_decode((string) file_get_contents(self::DIR . 'site.webmanifest'), true);
        $this->assertSame(['192x192', '512x512'], array_column($m['icons'], 'sizes'));
    }

    public function testHeaderFooterAndIconsUseTheNewLogo(): void
    {
        $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop']);
        $html = $this->request('GET', '/')->body;
        $head = substr($html, 0, (int) strpos($html, '</head>'));
        foreach (['img/favicon.ico', 'img/favicon-32x32.png', 'img/favicon.svg', 'img/apple-touch-icon.png', 'img/site.webmanifest', 'img/icon-512.png'] as $t) {
            $this->assertContains($t, $head, $t);
        }
        $this->assertNotContains('logo-original', $html);
        $header = substr($html, (int) strpos($html, 'class="logo"'), 400);
        $this->assertContains('img/logo.svg', $header);
        $footer = substr($html, (int) strpos($html, '<footer'));
        $this->assertContains('img/logo-light.svg', $footer);
    }
}
