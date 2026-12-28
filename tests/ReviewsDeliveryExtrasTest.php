<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Modules\Vendor\Delivery;

require_once __DIR__ . '/support/MarketHelpers.php';

final class ReviewsDeliveryExtrasTest extends TestCase
{
    use Support\MarketHelpers;

    public function testPhotoReviewCountSellerReplyAndRateFromOrder(): void
    {
        $app = $this->market(['marketing']);
        $db = $app->db();
        $a = $this->vendor($app, 'Satıcı A', '1111111111');
        $pid = $this->product($app, $a, 'Yorumlu Ürün', 200);
        $rid = (int) $db->insert('product_reviews', ['product_id' => $pid, 'customer_id' => 0, 'name' => 'Zeynep', 'rating' => 4, 'title' => 'Güzel', 'body' => 'Beğendim, kargo hızlıydı.',
            'status' => 'approved', 'verified' => 1, 'reply' => '', 'ip' => '', 'photos' => json_encode(['2026/12/a.jpg']), 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $app->container->get('reviews')->refresh($pid);
        $url = (string) parse_url(\Sp\Modules\Catalog\Catalog::productUrl($app->container->get('catalog')->find($pid)), PHP_URL_PATH);
        $this->assertContains('1 fotoğraflı yorum', $this->request('GET', $url)->body);

        // satıcı panelinden yanıt; başka satıcı yanıtlayamaz
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        $list = $this->request('GET', '/satici-paneli/urun-yorumlari?durum=yanitsiz')->body;
        $this->assertContains('Beğendim, kargo hızlıydı.', $list);
        $this->request('POST', '/satici-paneli/urun-yorumlari/' . $rid, ['reply' => 'Teşekkür ederiz, iyi günlerde kullanın.']);
        $this->assertContains('Satıcının yanıtı:', $this->request('GET', $url)->body);
        $this->assertNotContains('Beğendim, kargo hızlıydı.', $this->request('GET', '/satici-paneli/urun-yorumlari?durum=yanitsiz')->body);
        $this->request('POST', '/satici-paneli/cikis');
        $this->vendor($app, 'Satıcı B', '2222222222');
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-b@satici.test', 'password' => 'satici-sifre-123']);
        $this->request('POST', '/satici-paneli/urun-yorumlari/' . $rid, ['reply' => 'Başkasının yanıtı']);
        $this->assertSame('Teşekkür ederiz, iyi günlerde kullanın.', $db->value('SELECT seller_reply FROM product_reviews WHERE id = ?', [$rid]));
        $this->request('POST', '/satici-paneli/cikis');

        // sipariş sayfası: teslim edilen paketteki ürün için "Ürünü değerlendir"
        $o = $this->order($app, [$pid]);
        $page = $this->request('GET', '/siparis/' . $o['track_token'])->body;
        $this->assertNotContains('Ürünü değerlendir', $page);
        $vo = (int) $db->value('SELECT id FROM vendor_orders WHERE order_id = ?', [$o['id']]);
        $app->container->get('vendor.split')->setStatus($vo, 'shipped', ['tracking_number' => 'K1']);
        $app->container->get('vendor.split')->setStatus($vo, 'delivered');
        $page = $this->request('GET', '/siparis/' . $o['track_token'])->body;
        $this->assertContains('Ürünü değerlendir', $page);
        $this->assertContains('#t-reviews', $page);
    }

    public function testOrderDeadlineOnlyOnBusinessDaysBeforeCutoff(): void
    {
        $this->market();
        $monday10 = (int) strtotime('2027-01-04 10:00:00');
        $this->assertSame((int) strtotime('2027-01-04 15:00:00'), Delivery::orderDeadline($monday10));
        $this->assertSame(null, Delivery::orderDeadline((int) strtotime('2027-01-04 16:00:00')), 'saat geçti');
        $this->assertSame(null, Delivery::orderDeadline((int) strtotime('2027-01-09 10:00:00')), 'cumartesi');
        app()->settings()->set('vendor.cutoff_hour', '12');
        $this->assertSame(null, Delivery::orderDeadline((int) strtotime('2027-01-04 13:00:00')));
        $this->assertSame((int) strtotime('2027-01-04 12:00:00'), Delivery::orderDeadline($monday10));
    }
}
