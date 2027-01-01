<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

use Sp\Modules\Storefront\Search;

/** Talimat madde 8: yazım hatası ve Türkçe karakter toleransı, popüler aramalar, arama terimi kaydı (kişisel veri tutmadan). */
final class SearchExperienceTest extends TestCase
{
    use Support\MarketHelpers;

    private function seed(): \Sp\Core\App
    {
        $app = $this->market();
        $v = $this->vendor($app, 'Arama Satici', '8888888888');
        foreach (['Kablosuz Bluetooth Kulaklık', 'Akıllı Telefon Kılıfı', 'Çelik Termos 500 ml'] as $i => $n) {
            $this->product($app, $v, $n, 100 + $i);
        }
        $app->container->get('catalog')->flush();
        $app->cache()->flush();
        return $app;
    }

    public function testFoldAndCorrect(): void
    {
        $app = $this->seed();
        $this->assertSame('kulaklik celik', Search::fold('Kulaklık Çelik'));
        $s = new Search($app);
        $this->assertSame('kulaklık', $s->correct('kulaklik'), 'Türkçe karakter olmadan yazılan');
        $this->assertSame('telefon', $s->correct('telfon'), 'bir harf eksik');
        $this->assertSame('termos', $s->correct('termso'), 'harf yer değiştirmiş');
        $this->assertSame(null, $s->correct('kulaklık'), 'doğru yazılana dokunulmaz');
        $this->assertSame(null, $s->correct('xqzw'), 'benzeri yoksa öneri yok');
    }

    public function testSearchPageShowsCorrectedResults(): void
    {
        $this->seed();
        // i ile ı farkı düzeltme gerektirmez: doğrudan bulunur
        $direct = $this->request('GET', '/ara?q=kulaklik')->body;
        $this->assertContains('Kablosuz Bluetooth Kulaklık', $direct);
        $this->assertNotContains('search-note', $direct);
        $html = $this->request('GET', '/ara?q=kulklik')->body;
        $this->assertContains('Kablosuz Bluetooth Kulaklık', $html);
        $this->assertContains('search-note', $html);
        $this->assertContains('kulaklık', substr($html, (int) strpos($html, 'search-note'), 600));
        $exact = $this->request('GET', '/ara?q=kulklik&tam=1')->body;
        $this->assertNotContains('search-note', $exact, 'kullanıcı tam aramayı seçebilir');
        $sug = json_decode($this->request('GET', '/ara/oneri?q=telfon')->body, true);
        $this->assertSame('telefon', $sug['corrected'] ?? null);
        $this->assertSame('Akıllı Telefon Kılıfı', $sug['items'][0]['name'] ?? null);
    }

    public function testPopularSearchesLoggedWithoutPersonalData(): void
    {
        $app = $this->seed();
        for ($i = 0; $i < 3; $i++) {
            $this->request('GET', '/ara?q=Termos');
        }
        $this->request('GET', '/ara?q=termos');
        $this->request('GET', '/ara?q=ali@ornek.com');
        $this->request('GET', '/ara?q=05321112233');
        $this->request('GET', '/ara?q=yokboyleurun');
        $this->request('GET', '/ara?q=yokboyleurun');
        $db = $app->db();
        $this->assertSame(4, (int) $db->value("SELECT hits FROM search_terms WHERE term = 'termos'"), 'büyük küçük harf tek terim');
        $this->assertSame(0, (int) $db->value("SELECT COUNT(*) FROM search_terms WHERE term LIKE '%@%' OR term LIKE '%0532%'"), 'e-posta ve telefon kaydedilmez');
        $pop = json_decode($this->request('GET', '/ara/populer')->body, true);
        $this->assertSame(['termos'], array_column($pop['items'], 'term'), 'yalnızca sonucu olan ve en az iki kez aranan');
        $this->assertContains('Popüler aramalar', $this->request('GET', '/ara?q=xqzw')->body, 'sonuçsuz aramada popüler aramalar');
        $this->loginAsAdmin();
        $admin = $this->request('GET', '/yonetim/aramalar')->body;
        $this->assertContains('termos', $admin);
        $this->assertContains('yokboyleurun', $admin, 'sonuçsuz aramalar listelenir');
        $id = (int) $db->value("SELECT id FROM search_terms WHERE term = 'termos'");
        $this->request('POST', '/yonetim/aramalar/' . $id . '/gizle');
        $this->logout();
        $this->assertSame([], json_decode($this->request('GET', '/ara/populer')->body, true)['items'], 'gizlenen terim popülerde çıkmaz');
    }
}
