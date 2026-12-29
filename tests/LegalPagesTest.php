<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

/** Temiz kurulumda yasal ve kurumsal sayfalar boş kalmaz; yöneticinin metnine dokunulmaz. */
final class LegalPagesTest extends TestCase
{
    use Support\MarketHelpers;

    public function testFreshInstallFillsDraftLegalPages(): void
    {
        $app = $this->market();
        $app->settings()->set('site.company', 'Rafımda Teknoloji A.Ş.');
        foreach (['gizlilik-ve-kvkk', 'cerez-politikasi', 'iade-ve-degisim', 'odeme-ve-kargo', 'hakkimizda', 'satici-sozlesmesi', 'siralama-kurallari'] as $slug) {
            $res = $this->request('GET', '/sayfa/' . $slug);
            $this->assertSame(200, $res->status, $slug);
            $this->assertNotContains('içeriği hazırlanıyor', $res->body, $slug);
        }
        $kvkk = $this->request('GET', '/sayfa/gizlilik-ve-kvkk')->body;
        $this->assertContains('TASLAK', $kvkk);
        $this->assertContains('Rafımda Teknoloji A.Ş.', $kvkk);   // {{unvan}} ayardan geliyor
        $this->assertNotContains('{{unvan}}', $kvkk);
        $this->assertContains('TASLAK', $this->request('GET', '/sayfa/satici-sozlesmesi')->body);
    }

    public function testContractPagesShowGenericContract(): void
    {
        $this->market();
        foreach (['mesafeli-satis-sozlesmesi', 'on-bilgilendirme-formu'] as $slug) {
            $body = $this->request('GET', '/sayfa/' . $slug)->body;
            $this->assertContains('genel örneğidir', $body, $slug);
            $this->assertNotContains('içeriği hazırlanıyor', $body, $slug);
        }
    }

    public function testUpgradeNeverOverwritesAdminText(): void
    {
        $app = $this->market();
        $app->db()->update('pages', ['body' => '<p>Bizim avukatımızın metni</p>'], ['slug' => 'iade-ve-degisim']);
        $app->db()->update('pages', ['body' => ''], ['slug' => 'cerez-politikasi']);
        \Sp\Modules\Storefront\Module::fillPages($app);
        $this->assertSame('<p>Bizim avukatımızın metni</p>', (string) $app->db()->value("SELECT body FROM pages WHERE slug = 'iade-ve-degisim'"));
        $this->assertContains('TASLAK', (string) $app->db()->value("SELECT body FROM pages WHERE slug = 'cerez-politikasi'"));
        // satıcı sözleşmesi silinip yeniden oluşturulmaz, yönetici metni kalır
        $app->db()->update('pages', ['body' => '<p>Son sürüm</p>'], ['slug' => 'satici-sozlesmesi']);
        $app->modules()->get('vendor')->upgrade($app, '1.11.0');
        $this->assertSame('<p>Son sürüm</p>', (string) $app->db()->value("SELECT body FROM pages WHERE slug = 'satici-sozlesmesi'"));
    }

    public function testDashboardWarnsAboutDraftLegalTextsNotGeneratedPages(): void
    {
        $app = $this->market();
        $w = (array) $app->events()->filter('admin.dashboard.warnings', []);
        $msgs = implode(' | ', array_column($w, 'message'));
        $this->assertContains('Taslak yasal metinler', $msgs);
        $this->assertContains('Satıcı sözleşmesi', $msgs);
        $this->assertNotContains('İçeriği boş sayfalar', $msgs, 'sözleşme sayfaları genel örneği, iletişim ayarları gösterir');
        $app->db()->update('pages', ['body' => '<p>Avukat onaylı metin</p>'], ['slug' => 'satici-sozlesmesi']);
        $app->db()->update('pages', ['body' => ''], ['slug' => 'iade-ve-degisim']);
        $msgs = implode(' | ', array_column((array) $app->events()->filter('admin.dashboard.warnings', []), 'message'));
        $this->assertContains('İçeriği boş sayfalar: İade ve Değişim', $msgs);
        $this->assertNotContains('Satıcı sözleşmesi', $msgs);
    }
}
