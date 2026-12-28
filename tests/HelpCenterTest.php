<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

final class HelpCenterTest extends TestCase
{
    use Support\MarketHelpers;

    public function testBuyerHelpCenterSearchableWithFaqSchemaAndOldUrlRedirects(): void
    {
        $app = $this->market();
        $page = $this->request('GET', '/yardim');
        $this->assertSame(200, $page->status);
        $this->assertContains('Yardım merkezi', $page->body);
        $this->assertContains('Ürünü nasıl iade ederim?', $page->body);
        $this->assertContains('"@type":"FAQPage"', $page->body);
        $this->assertContains('data-help-search', $page->body);
        // satıcı soruları alıcı sayfasında yok
        $this->assertNotContains('Komisyon oranı ne kadar?', $page->body);
        $old = $this->request('GET', '/sss');
        $this->assertSame(301, $old->status);
        $this->assertContains('/yardim', (string) ($old->headers['Location'] ?? ''));
    }

    public function testSellerHelpUsesLiveSettingsAndAdminEditsByAudience(): void
    {
        $app = $this->market();
        $app->settings()->set('vendor.commission_default', '12,5');
        $app->settings()->set('vendor.payout_hold_days', '20');
        $this->vendor($app, 'Satıcı A', '1111111111');
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        $help = $this->request('GET', '/satici-paneli/yardim');
        $this->assertSame(200, $help->status);
        $this->assertContains('Komisyon oranı ne kadar?', $help->body);
        $this->assertContains('%12,5', $help->body);
        $this->assertContains('teslim edildikten 20 gün sonra', $help->body);
        $this->assertNotContains('{komisyon}', $help->body);
        $this->assertContains('/satici-paneli/yardim', $this->request('GET', '/satici-paneli')->body, 'menüde');

        $this->request('POST', '/satici-paneli/cikis');
        $this->loginAsAdmin();
        $admin = $this->request('GET', '/yonetim/sayfalar/sss?kitle=seller');
        $this->assertContains('Komisyon oranı ne kadar?', $admin->body);
        $this->assertNotContains('Ürünü nasıl iade ederim?', $admin->body);
        $this->request('POST', '/yonetim/sayfalar/sss', ['faqs' => ['new' => ['audience' => 'seller', 'grp' => 'Kampanyalar', 'question' => 'Kampanyaya nasıl katılırım?', 'answer' => '<p>Kampanyalar sayfasından.</p>', 'sort' => '1', 'active' => '1']]]);
        $this->assertSame('seller', $app->db()->value("SELECT audience FROM faqs WHERE question = 'Kampanyaya nasıl katılırım?'"));
        $this->assertNotContains('Kampanyaya nasıl katılırım?', $this->request('GET', '/yardim')->body);
    }
}
