<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

final class ProductLocksTest extends TestCase
{
    use Support\MarketHelpers;

    private function seller(): array
    {
        $app = $this->market();
        $app->settings()->set('mail.admin_to', 'yonetim@rafimda.test');
        $a = $this->vendor($app, 'Satıcı A', '1111111111');
        $b = $this->vendor($app, 'Satıcı B', '2222222222');
        $pid = $this->product($app, $a, 'Kilit Ürünü', 150);
        return [$app, $a, $b, $pid];
    }

    public function testAdminLocksSellerCannotEditAndProductLeavesStorefront(): void
    {
        [$app, $a, , $pid] = $this->seller();
        $slug = (string) $app->db()->value('SELECT slug FROM products WHERE id = ?', [$pid]);
        $this->loginAsAdmin();
        $this->request('POST', '/yonetim/satici-urunleri/' . $pid . '/kilitle', ['reason' => '']);
        $this->assertSame('approved', $app->db()->value('SELECT approval_status FROM products WHERE id = ?', [$pid]), 'sebepsiz kilit olmaz');
        $this->request('POST', '/yonetim/satici-urunleri/' . $pid . '/kilitle', ['reason' => 'Sahte marka şüphesi']);
        $p = $app->db()->first('SELECT * FROM products WHERE id = ?', [$pid]);
        $this->assertSame('locked', $p['approval_status']);
        $this->assertSame(0, (int) $p['active']);
        $this->assertSame(1, (int) $app->db()->value("SELECT COUNT(*) FROM vendor_decisions WHERE product_id = ? AND decision = 'locked'", [$pid]));
        $subjects = implode(' | ', array_column($app->mailer()->sent ?? [], 'subject'));
        $this->assertContains('Ürününüz satıştan kaldırıldı', $subjects);
        // vitrinde yok, kilitli üründe "Onayla" yok
        $this->assertNotContains('Kilit Ürünü', $this->request('GET', '/ara?q=Kilit')->body);
        $this->assertNotContains('/yonetim/satici-urunleri/' . $pid . '/onayla', $this->request('GET', '/yonetim/satici-urunleri?durum=locked')->body);
        $this->request('POST', '/yonetim/satici-urunleri/' . $pid . '/onayla');
        $this->assertSame('locked', $app->db()->value('SELECT approval_status FROM products WHERE id = ?', [$pid]), 'onay düğmesiyle kilit açılmaz');

        // satıcı düzenleyemez, satışa açamaz
        $this->request('POST', '/cikis');
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        $form = $this->request('GET', '/satici-paneli/urunler/' . $pid);
        $this->assertContains('Kilit açma talebi gönder', $form->body);
        $this->assertContains('Sahte marka şüphesi', $form->body);
        $this->request('POST', '/satici-paneli/urunler/' . $pid, ['name' => 'Yeni ad', 'category_id' => (string) $p['category_id'], 'price' => '150', 'stock' => '5', 'active' => '1']);
        $p2 = $app->db()->first('SELECT name, approval_status, active FROM products WHERE id = ?', [$pid]);
        $this->assertSame('Kilit Ürünü', $p2['name']);
        $this->assertSame('locked', $p2['approval_status']);
        $this->assertSame(0, (int) $p2['active']);
        $this->assertContains('Kilit Ürünü', $this->request('GET', '/satici-paneli/urunler?durum=locked')->body);
    }

    public function testAppealAcceptedRepublishesRejectedKeepsLock(): void
    {
        [$app, $a, $b, $pid] = $this->seller();
        $locks = $app->container->get('vendor.locks');
        $this->assertSame(null, $locks->lock($pid, 'Görsel başka satıcıya ait'));
        // başka satıcı talep gönderemez, kısa açıklama kabul edilmez
        $this->assertSame('Ürün bulunamadı.', $locks->appeal($pid, $b, str_repeat('a', 30), null));
        $this->assertTrue($locks->appeal($pid, $a, 'kısa', null) !== null);

        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        $this->request('POST', '/satici-paneli/urunler/' . $pid . '/kilit-talebi', ['message' => 'Görselleri kendi çektiğim fotoğraflarla değiştirdim, fatura ekte.'],
            [], '', ['file' => $this->pdf()]);
        $ap = $app->db()->first('SELECT * FROM product_appeals WHERE product_id = ?', [$pid]);
        $this->assertSame('pending', $ap['status']);
        $this->assertTrue($ap['file_path'] !== '');
        $this->assertContains('inceleniyor', $this->request('GET', '/satici-paneli/urunler/' . $pid)->body);
        $this->assertSame('Bu ürün için incelenen bir talebiniz var.', $locks->appeal($pid, $a, str_repeat('ikinci talep ', 3), null));
        $this->assertContains('Kilit açma talebi', implode(' | ', array_column($app->mailer()->sent ?? [], 'subject')));

        // ret: gerekçe zorunlu, kilit kalır
        $this->request('POST', '/cikis');
        $this->loginAsAdmin();
        $list = $this->request('GET', '/yonetim/satici-urunleri/talepler');
        $this->assertContains('Görselleri kendi çektiğim', $list->body);
        $this->assertSame(200, $this->request('GET', '/yonetim/satici-urunleri/talepler/' . $ap['id'] . '/belge')->status);
        $this->request('POST', '/yonetim/satici-urunleri/talepler/' . $ap['id'], ['karar' => 'ret', 'note' => '']);
        $this->assertSame('pending', $app->db()->value('SELECT status FROM product_appeals WHERE id = ?', [$ap['id']]));
        $this->request('POST', '/yonetim/satici-urunleri/talepler/' . $ap['id'], ['karar' => 'ret', 'note' => 'Fatura okunmuyor.']);
        $this->assertSame('rejected', $app->db()->value('SELECT status FROM product_appeals WHERE id = ?', [$ap['id']]));
        $this->assertSame('locked', $app->db()->value('SELECT approval_status FROM products WHERE id = ?', [$pid]));

        // yeni talep, kabul: ürün yeniden yayında
        $this->assertSame(null, $locks->appeal($pid, $a, 'Okunaklı faturayı yeniden yükledim, lütfen tekrar bakın.', null));
        $id2 = (int) $app->db()->value("SELECT id FROM product_appeals WHERE product_id = ? AND status = 'pending'", [$pid]);
        $this->request('POST', '/yonetim/satici-urunleri/talepler/' . $id2, ['karar' => 'kabul', 'note' => '']);
        $p = $app->db()->first('SELECT approval_status, active FROM products WHERE id = ?', [$pid]);
        $this->assertSame('approved', $p['approval_status']);
        $this->assertSame(1, (int) $p['active']);
        $this->assertContains('Ürününüz yeniden yayında', implode(' | ', array_column($app->mailer()->sent ?? [], 'subject')));
        $this->assertSame(1, (int) $app->db()->value("SELECT COUNT(*) FROM vendor_decisions WHERE product_id = ? AND decision = 'unlocked'", [$pid]));
    }

    public function testComplaintRemovalLocksProduct(): void
    {
        [$app, $a, , $pid] = $this->seller();
        $db = $app->db();
        $cid = $db->insert('complaints', ['number' => 'SK-1', 'product_id' => $pid, 'vendor_id' => $a, 'customer_id' => 0, 'reason' => 'ip', 'name' => 'Hak Sahibi', 'email' => 'hak@test.local',
            'detail' => 'Marka hakkı ihlali', 'file_path' => '', 'file_mime' => '', 'status' => 'open', 'seller_response' => '', 'admin_note' => '', 'product_removed' => 0, 'ip' => '',
            'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $err = $app->container->get('vendor.complaints')->decide($cid, true, 'Marka sahibinin belgesi geçerli.', true, 1);
        $this->assertSame(null, $err);
        $p = $db->first('SELECT approval_status, active, reject_reason FROM products WHERE id = ?', [$pid]);
        $this->assertSame('locked', $p['approval_status']);
        $this->assertSame(0, (int) $p['active']);
        $this->assertContains('SK-1', $p['reject_reason']);
    }
}
