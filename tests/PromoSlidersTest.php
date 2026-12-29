<?php
declare(strict_types=1);

namespace Sp\Tests;

/**
 * Rafımda'nın kendi tanıtım slider ve bannerları (Yakup, 29 Aralık): kurulumda hazır gelir (ana slider 5, ara slider 3,
 * kampanya bannerı 4), yalnızca o yerde slider yoksa eklenir; vaat edilmemiş bir şey (ücretsiz kargo, iade süresi,
 * teslim süresi) yazmaz; yönetimde kapatılabilir.
 */
final class PromoSlidersTest extends TestCase
{
    public function testFreshInstallHasPromoSlidesWithMobileImages(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront'], ['storefront' => ['seed_promo' => true]]);
        $db = $app->db();
        $count = fn(string $p) => (int) $db->value('SELECT COUNT(*) FROM sliders WHERE position = ? AND active = 1', [$p]);
        $this->assertSame(5, $count('hero'));
        $this->assertSame(1, $count('band1'));
        $this->assertSame(1, $count('band2'));
        $this->assertSame(1, $count('band3'));
        $this->assertSame(4, $count('campaign'));
        // ana ve ara sliderların telefon görseli var, dosyalar diskte
        $this->assertSame(0, (int) $db->value("SELECT COUNT(*) FROM sliders WHERE position <> 'campaign' AND mobile_media_id = 0"));
        // kurulumda görseller sitenin yükleme klasörüne kopyalanır
        foreach ($db->all('SELECT m.path FROM sliders s JOIN media m ON m.id IN (s.media_id, s.mobile_media_id)') as $m) {
            $this->assertTrue(is_file($app->path('storage/uploads/' . $m['path'])), (string) $m['path']);
        }
        $home = $this->request('GET', '/')->body;
        $this->assertContains('href="' . url('/satici-ol') . '"', $home);
        $this->assertContains('Satıcı ol, kazan', $home);
        $this->assertContains('Güvenli alışveriş', $home);
        // vaat edilmemiş şeyler yazmaz
        foreach ($db->all('SELECT title, subtitle FROM sliders') as $s) {
            $t = mb_strtolower($s['title'] . ' ' . $s['subtitle']);
            foreach (['ücretsiz kargo', 'kargo bedava', 'gün içinde iade', 'aynı gün', 'ertesi gün', 'hızlı teslim'] as $bad) {
                $this->assertFalse(str_contains($t, $bad), "$bad yazmamalı: $t");
            }
        }
    }

    public function testExistingSlidersAreNotTouchedAndAdminCanTurnOff(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront'], ['storefront' => ['seed_promo' => true]]);
        $db = $app->db();
        $before = (int) $db->value('SELECT COUNT(*) FROM sliders');
        $up = (require dirname(__DIR__) . '/modules/storefront/migrations/2026_12_29_190001_promo_sliders.php')['up'];
        $up(new \Sp\Core\Database\Schema($db));
        $this->assertSame($before, (int) $db->value('SELECT COUNT(*) FROM sliders'), 'dolu yerlere ikinci kez eklenmez');
        $db->update('sliders', ['active' => 0], ['position' => 'hero']);
        $this->assertNotContains('Rafında yoksa, Rafımda var! Güvenilir', $this->request('GET', '/')->body);
    }
}
