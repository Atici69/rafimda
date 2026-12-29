<?php
declare(strict_types=1);

namespace Sp\Tests;

/**
 * Tasarım sistemi (talimat madde 2): ana renk lacivert, ikincil açık mavi, kampanya vurgusu ölçülü turuncu,
 * zemin beyaz/çok açık gri-mavi, Poppins. Renk değişkenleri tek yerde; düğmeler turuncu değil, indirim rozeti turuncu.
 */
final class DesignSystemTest extends TestCase
{
    private function css(): string
    {
        return (string) file_get_contents(dirname(__DIR__) . '/themes/rafimda/assets/css/store.css');
    }

    /** @return array<string, string> */
    private function tokens(): array
    {
        preg_match('/:root\{(.*?)\}/s', $this->css(), $m);
        preg_match_all('/--([a-z0-9-]+):([^;]+)/', $m[1] ?? '', $all, PREG_SET_ORDER);
        $out = [];
        foreach ($all as [, $k, $v]) {
            $out[$k] = trim($v);
        }
        return $out;
    }

    private function hue(string $hex): float
    {
        [$r, $g, $b] = array_map(fn($x) => hexdec($x) / 255, str_split(ltrim($hex, '#'), 2));
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        if ($max === $min) {
            return 0.0;
        }
        $d = $max - $min;
        $h = match ($max) { $r => fmod(($g - $b) / $d, 6), $g => ($b - $r) / $d + 2, default => ($r - $g) / $d + 4 };
        return fmod($h * 60 + 360, 360);
    }

    private function lum(string $hex): float
    {
        $c = array_map(function ($x) {
            $v = hexdec($x) / 255;
            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));
        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }

    private function contrast(string $a, string $b): float
    {
        [$x, $y] = [$this->lum($a), $this->lum($b)];
        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    public function testPaletteRoles(): void
    {
        $t = $this->tokens();
        foreach (['navy', 'accent', 'sky', 'action', 'promo', 'promo-ink', 'bg', 'ink'] as $k) {
            $this->assertTrue(isset($t[$k]), "--$k tanımlı olmalı");
        }
        $blue = fn(string $hex) => ($h = $this->hue($hex)) >= 195 && $h <= 235;
        $this->assertTrue($blue($t['navy']) && $this->lum($t['navy']) < 0.05, 'ana renk koyu lacivert');
        $this->assertTrue($blue($t['accent']) && $this->lum($t['accent']) > 0.2, 'ikincil renk açık mavi');
        $this->assertTrue($blue($t['sky']), 'yumuşak zemin mavi tonunda (turuncu değil)');
        $this->assertTrue($blue($t['action']), 'düğmeler lacivert/mavi, turuncu değil');
        $h = $this->hue($t['promo']);
        $this->assertTrue($h >= 15 && $h <= 40, 'kampanya vurgusu turuncu');
        $this->assertTrue($this->contrast($t['action'], '#ffffff') >= 4.5, 'düğme yazısı okunur');
        $this->assertTrue($this->contrast($t['promo-ink'], '#ffffff') >= 4.5, 'turuncu rozet yazısı okunur');
        $this->assertTrue($this->contrast($t['ink'], '#ffffff') >= 7, 'metin yüksek okunurlukta');
        $this->assertTrue($this->lum($t['bg']) > 0.9, 'zemin beyaz ya da çok açık');
        $this->assertContains("'Poppins'", $t['font']);
    }

    public function testOrangeOnlyForCampaigns(): void
    {
        $css = $this->css();
        $this->assertMatches('/\.b-sale\{[^}]*var\(--promo-ink\)/', $css, 'indirim rozeti turuncu');
        $this->assertMatches('/\.btn-primary\{[^}]*var\(--action\)/', $css);
        preg_match('/:root\{.*?\}/s', $css, $root);
        $rest = str_replace($root[0], '', $css);
        $this->assertSame(0, preg_match_all('/#f37021|#c2540a/i', $rest), 'turuncu yalnızca değişkenle kullanılır');
    }

    public function testTypeScale(): void
    {
        $t = $this->tokens();
        foreach (['fs-h1', 'fs-h2', 'fs-title', 'fs-price'] as $k) {
            $this->assertTrue(isset($t[$k]), "--$k tanımlı olmalı");
        }
        $this->assertContains('var(--fs-h2)', $this->css());
        $this->assertContains('var(--fs-price)', $this->css());
    }
}
