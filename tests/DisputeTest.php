<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\App;
use Sp\Tests\Support\MarketHelpers;

require_once __DIR__ . '/support/MarketHelpers.php';

/**
 * Uyuşmazlık: satıcının reddettiği iade ya da değişim talebine müşteri Rafımda'ya itiraz eder, satıcı açıklamasını yazar,
 * yönetim karar verir. Müşteri haklı çıkarsa talep onaylanır ve iade süreci kaldığı yerden devam eder.
 */
final class DisputeTest extends TestCase
{
    use MarketHelpers;

    /** @return array{0: App, 1: array, 2: int, 3: int} [app, sipariş, iade talebi, satıcı] */
    private function rejected(): array
    {
        $app = $this->market();
        $vid = $this->vendor($app, 'Iade Satici', '4444444444');
        $pid = $this->product($app, $vid, 'Deri Cüzdan', 400);
        $o = $this->order($app, [$pid]);
        $db = $app->db();
        $item = $db->first('SELECT id FROM order_items WHERE order_id = ?', [(int) $o['id']]);
        $rr = $db->insert('return_requests', ['order_id' => $o['id'], 'order_item_id' => $item['id'], 'customer_id' => (int) $o['customer_id'], 'qty' => 1, 'type' => 'return',
            'reason' => 'Kusurlu ürün', 'customer_note' => 'Dikişi sökük geldi', 'status' => 'rejected', 'admin_note' => '', 'photos' => '[]', 'reject_reason' => 'Kullanılmış iade edildi',
            'decided_by' => 'seller', 'decided_at' => $db->now(), 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        return [$app, $o, $rr, $vid];
    }

    private function sellerLogin(App $app, int $vid): void
    {
        $email = (string) $app->db()->value('SELECT email FROM vendor_users WHERE vendor_id = ?', [$vid]);
        $this->assertSame(302, $this->request('POST', '/satici-paneli/giris', ['email' => $email, 'password' => 'satici-sifre-123'])->status);
    }

    public function testCustomerAppealsSellerRejection(): void
    {
        [$app, $o, $rr, $vid] = $this->rejected();
        $page = $this->request('GET', '/siparis/' . $o['track_token'])->body;
        $this->assertContains("Rafımda'ya itiraz et", $page);
        $r = $this->request('POST', '/siparis/' . $o['track_token'] . '/itiraz/' . $rr, ['reason' => 'Ürün kullanılmadı, fotoğrafları talepte var.']);
        $this->assertSame(302, $r->status);
        $d = $app->db()->first('SELECT * FROM disputes WHERE return_request_id = ?', [$rr]);
        $this->assertSame('open', $d['status']);
        $this->assertSame($vid, (int) $d['vendor_id']);
        // aynı talebe ikinci itiraz açılmaz
        $this->request('POST', '/siparis/' . $o['track_token'] . '/itiraz/' . $rr, ['reason' => 'Tekrar yazıyorum, lütfen bakın.']);
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM disputes'));
        $this->assertContains('İtirazınız inceleniyor', $this->request('GET', '/siparis/' . $o['track_token'])->body);
    }

    public function testSellerRepliesAndAdminRulesForCustomer(): void
    {
        [$app, $o, $rr, $vid] = $this->rejected();
        $this->request('POST', '/siparis/' . $o['track_token'] . '/itiraz/' . $rr, ['reason' => 'Ürün kullanılmadı, fotoğrafları talepte var.']);
        $id = (int) $app->db()->value('SELECT id FROM disputes WHERE return_request_id = ?', [$rr]);

        $this->sellerLogin($app, $vid);
        $this->assertContains('Deri Cüzdan', $this->request('GET', '/satici-paneli/uyusmazliklar')->body);
        $this->assertSame(302, $this->request('POST', '/satici-paneli/uyusmazliklar/' . $id, ['reply' => 'Ürün kokulu ve izli geldi, fotoğrafını ekledik.'])->status);
        $this->assertContains('kokulu', (string) $app->db()->value('SELECT seller_reply FROM disputes WHERE id = ?', [$id]));

        $this->loginAsAdmin();
        $show = $this->request('GET', '/yonetim/uyusmazliklar/' . $id)->body;
        foreach (['Dikişi sökük geldi', 'Kullanılmış iade edildi', 'Ürün kullanılmadı', 'kokulu'] as $t) {
            $this->assertContains($t, $show, $t);
        }
        $this->assertSame(302, $this->request('POST', '/yonetim/uyusmazliklar/' . $id . '/karar', ['decision' => 'customer', 'note' => 'Fotoğraflar kullanılmadığını gösteriyor.'])->status);
        $this->assertSame('resolved_customer', (string) $app->db()->value('SELECT status FROM disputes WHERE id = ?', [$id]));
        $this->assertSame('approved', (string) $app->db()->value('SELECT status FROM return_requests WHERE id = ?', [$rr]));
    }

    public function testAdminRulesForSellerKeepsRejection(): void
    {
        [$app, $o, $rr] = $this->rejected();
        $this->request('POST', '/siparis/' . $o['track_token'] . '/itiraz/' . $rr, ['reason' => 'Ürün kullanılmadı, fotoğrafları talepte var.']);
        $id = (int) $app->db()->value('SELECT id FROM disputes WHERE return_request_id = ?', [$rr]);
        $this->loginAsAdmin();
        $this->request('POST', '/yonetim/uyusmazliklar/' . $id . '/karar', ['decision' => 'seller', 'note' => 'Ürün kullanılmış.']);
        $this->assertSame('resolved_seller', (string) $app->db()->value('SELECT status FROM disputes WHERE id = ?', [$id]));
        $this->assertSame('rejected', (string) $app->db()->value('SELECT status FROM return_requests WHERE id = ?', [$rr]));
        $this->assertContains('Ürün kullanılmış.', $this->request('GET', '/siparis/' . $o['track_token'])->body);
    }

    public function testOtherSellerCannotSeeDisputeAndWindowCloses(): void
    {
        [$app, $o, $rr] = $this->rejected();
        $this->request('POST', '/siparis/' . $o['track_token'] . '/itiraz/' . $rr, ['reason' => 'Ürün kullanılmadı, fotoğrafları talepte var.']);
        $id = (int) $app->db()->value('SELECT id FROM disputes WHERE return_request_id = ?', [$rr]);
        $other = $this->vendor($app, 'Baska Satici', '5555555555');
        $this->sellerLogin($app, $other);
        $this->assertNotContains('Deri Cüzdan', $this->request('GET', '/satici-paneli/uyusmazliklar')->body);
        $this->assertTrue($this->request('GET', '/satici-paneli/uyusmazliklar/' . $id)->status !== 200);

        // itiraz süresi (varsayılan 14 gün) geçince düğme çıkmaz
        [$app2, $o2, $rr2] = $this->rejected();
        $app2->db()->update('return_requests', ['decided_at' => date('Y-m-d H:i:s', time() - 15 * 86400)], ['id' => $rr2]);
        $this->assertNotContains("Rafımda'ya itiraz et", $this->request('GET', '/siparis/' . $o2['track_token'])->body);
        $this->request('POST', '/siparis/' . $o2['track_token'] . '/itiraz/' . $rr2, ['reason' => 'Geç kaldım ama itiraz ediyorum.']);
        $this->assertSame(0, (int) $app2->db()->value('SELECT COUNT(*) FROM disputes'));
    }
}
