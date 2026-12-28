<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

final class ModerationExtrasTest extends TestCase
{
    use Support\MarketHelpers;

    public function testQuestionReportsHideAfterLimitAndSellerReportIsImmediate(): void
    {
        $app = $this->market(['growth']);
        $a = $this->vendor($app, 'Satıcı A', '1111111111');
        $pid = $this->product($app, $a, 'Soru Ürünü', 100);
        $g = $app->container->get('growth');
        $this->assertSame(null, $g->ask($pid, 'Ali', 'ali@test.local', 'Kutusunda şarj aleti var mı acaba?', null, '1.1.1.1'));
        $this->assertSame(null, $g->ask($pid, 'Veli', 'veli@test.local', 'Bu ürünü almayın, şu siteden daha ucuz', null, '1.1.1.2'));
        [$q1, $q2] = array_map('intval', array_column($app->db()->all('SELECT id FROM product_questions ORDER BY id'), 'id'));
        $g->answer($q1, 'Evet, kutuda şarj aleti var.', true, false);

        $url = (string) parse_url(\Sp\Modules\Catalog\Catalog::productUrl($app->container->get('catalog')->find($pid)), PHP_URL_PATH);
        $page = $this->request('GET', $url);
        $this->assertSame(200, $page->status, $url . ' ' . mb_substr(strip_tags($page->body), 0, 300));
        $this->assertContains('Kutusunda şarj aleti', $page->body);
        $this->assertContains('/soru/' . $q1 . '/bildir', $page->body);

        // sebep zorunlu, aynı kişi bir kez sayılır, üç bildirimde yayından kalkar
        $this->assertSame('Bildirme sebebini seçin.', $g->reportQuestion($q1, 'c1', 'yok'));
        $this->request('POST', '/soru/' . $q1 . '/bildir', ['reason' => 'offensive']);
        $this->request('POST', '/soru/' . $q1 . '/bildir', ['reason' => 'offensive']);
        $this->assertSame(1, (int) $app->db()->value('SELECT reports FROM product_questions WHERE id = ?', [$q1]));
        $g->reportQuestion($q1, 'c2', 'unrelated');
        $this->assertSame('answered', $app->db()->value('SELECT status FROM product_questions WHERE id = ?', [$q1]));
        $g->reportQuestion($q1, 'c3', 'personal');
        $this->assertSame('reported', $app->db()->value('SELECT status FROM product_questions WHERE id = ?', [$q1]));
        $this->assertNotContains('Kutusunda şarj aleti', $this->request('GET', $url)->body);

        // satıcı uygunsuz soruyu bildirir: hemen listeden çıkar, başka satıcı bildiremez
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        $this->assertContains('Uygunsuz soruyu bildir', $this->request('GET', '/satici-paneli/sorular')->body);
        $this->request('POST', '/satici-paneli/sorular/' . $q2 . '/bildir', ['reason' => 'ad']);
        $this->assertSame('reported', $app->db()->value('SELECT status FROM product_questions WHERE id = ?', [$q2]));
        $this->assertNotContains('şu siteden daha ucuz', $this->request('GET', '/satici-paneli/sorular')->body);

        // yönetim bildirilenleri görür ve yayına geri alır
        $this->request('POST', '/cikis');
        $this->loginAsAdmin();
        $list = $this->request('GET', '/yonetim/sorular?durum=reported');
        $this->assertContains('Bildirilen (2)', $list->body);
        $this->assertContains('(satıcı)', $list->body);
        $this->request('POST', '/yonetim/sorular/' . $q1 . '/geri-al');
        $this->assertSame('answered', $app->db()->value('SELECT status FROM product_questions WHERE id = ?', [$q1]));
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM question_reports WHERE question_id = ?', [$q1]));
    }

    public function testRejectingReceivedReturnNeedsEvidencePhotoVisibleToAll(): void
    {
        $app = $this->market();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $o = $this->order($app, [$this->product($app, $a, 'Kulaklık', 500)]);
        $vo = (int) $app->db()->value('SELECT id FROM vendor_orders WHERE order_id = ?', [$o['id']]);
        $split = $app->container->get('vendor.split');
        $split->setStatus($vo, 'shipped', ['tracking_number' => 'K1']);
        $split->setStatus($vo, 'delivered');
        $item = (int) $app->db()->value('SELECT id FROM order_items WHERE order_id = ?', [$o['id']]);
        $this->request('POST', '/siparis/' . $o['track_token'] . '/iade', ['items' => [$item => '1'], 'type' => 'return', 'reason' => 'Vazgeçtim']);
        $rr = $app->db()->first('SELECT * FROM return_requests');
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        $this->request('POST', '/satici-paneli/iadeler/' . $rr['id'], ['action' => 'approve']);
        $this->request('POST', '/satici-paneli/iadeler/' . $rr['id'], ['action' => 'received']);
        // ulaşan ürün fotoğrafsız reddedilemez
        $this->request('POST', '/satici-paneli/iadeler/' . $rr['id'], ['action' => 'reject', 'reason' => 'Ürün kullanılmış']);
        $this->assertSame('received', $app->db()->value('SELECT status FROM return_requests'));
        $this->request('POST', '/satici-paneli/iadeler/' . $rr['id'], ['action' => 'reject', 'reason' => 'Ürün kullanılmış', 'note' => 'Kutusu açılmış, çizik var'],
            [], '', ['evidence' => $this->fakeImage(300, 300, 'kanit.png')]);
        $rr = $app->db()->first('SELECT * FROM return_requests');
        $this->assertSame('rejected', $rr['status']);
        $this->assertSame(1, count(json_decode((string) $rr['seller_photos'], true)));
        $this->assertSame(200, $this->request('GET', '/satici-paneli/iadeler/' . $rr['id'] . '/foto/0?kanit=1')->status);
        // müşteri sipariş sayfasında görür ve açar
        $this->request('POST', '/satici-paneli/cikis');
        $order = $this->request('GET', '/siparis/' . $o['track_token']);
        $this->assertContains('Satıcının fotoğrafı 1', $order->body);
        $this->assertSame(200, $this->request('GET', '/siparis/' . $o['track_token'] . '/iade/' . $rr['id'] . '/kanit/0')->status);
        $this->assertSame(404, $this->request('GET', '/siparis/yanlis-token/iade/' . $rr['id'] . '/kanit/0')->status);
        // yönetim de görür
        $this->loginAsAdmin();
        $this->assertContains('Satıcının ret kanıtı', $this->request('GET', '/yonetim/iadeler?durum=rejected')->body);
        $this->assertSame(200, $this->request('GET', '/yonetim/iadeler/' . $rr['id'] . '/foto/0?kanit=1')->status);
    }

    public function testBannedCategoryBlocksSellerAndHidesExistingProducts(): void
    {
        $app = $this->market();
        $platform = $app->container->get('vendors')->platformId();
        $a = $this->vendor($app, 'Satıcı A', '3333333333');
        $root = (int) $app->db()->value('SELECT id FROM categories WHERE parent_id = 0 ORDER BY id LIMIT 1');
        $child = (int) $app->db()->value('SELECT id FROM categories WHERE parent_id = ? ORDER BY id LIMIT 1', [$root]);
        $this->assertTrue($child > 0, 'kurulumda alt kategori var');
        $sellerP = $this->product($app, $a, 'Satıcı Ürünü Yasak', 100, $child);
        $ownP = $this->product($app, $platform, 'Rafımda Ürünü Yasak', 100, $child);
        $this->assertContains('Satıcı Ürünü Yasak', $this->request('GET', '/ara?q=Yasak')->body);

        $this->loginAsAdmin();
        $this->request('POST', '/yonetim/komisyon/kapali', ['category_id' => (string) $root]);
        $this->assertContains('Satıcılara kapalı kategoriler', $this->request('GET', '/yonetim/komisyon')->body);
        $comp = $app->container->get('vendor.compliance');
        $this->assertTrue($comp->categoryBanned($child), 'alt kategori de kapalı');
        $this->assertContains('satıcı satışına kapalı', (string) $comp->checkProduct($a, 'Yeni ürün', '', 0, $child));
        $this->assertSame(null, $comp->checkProduct($platform, 'Yeni ürün', '', 0, $child), 'Rafımda etkilenmez');
        $search = $this->request('GET', '/ara?q=Yasak')->body;
        $this->assertNotContains('Satıcı Ürünü Yasak', $search);
        $this->assertContains('Rafımda Ürünü Yasak', $search);

        $this->request('POST', '/yonetim/komisyon/kapali/sil/' . $root);
        $this->assertFalse($comp->categoryBanned($child));
        $this->assertContains('Satıcı Ürünü Yasak', $this->request('GET', '/ara?q=Yasak')->body);
    }
}
