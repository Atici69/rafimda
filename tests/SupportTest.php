<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

use Sp\Tests\Support\MarketHelpers;

/** Destek: müşteri talebi (üye olmayan, gizli bağlantı, ek), satıcı talebi, ekip yanıtı ve iç not, yanıt süresi, duyurular. */
final class SupportTest extends TestCase
{
    use MarketHelpers;

    public function testCustomerTicketFlow(): void
    {
        $app = $this->market(['support']);
        $db = $app->db();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $o = $this->order($app, [$this->product($app, $a, 'Ütü', 700)]);
        $this->assertContains('/destek?siparis=' . $o['track_token'], $this->request('GET', '/siparis/' . $o['track_token'])->body);
        $form = $this->request('GET', '/destek?siparis=' . $o['track_token'])->body;
        $this->assertContains($o['number'], $form);

        $app->mailer()->sent = [];
        $bad = $this->request('POST', '/destek', ['order_token' => $o['track_token'], 'name' => 'Ayşe', 'email' => 'musteri@test.local', 'category' => 'yok', 'subject' => 'Kargo', 'body' => 'Kargom gelmedi, yardım.']);
        $this->assertSame(422, $bad->status);
        $img = $this->fakeImage(200, 200, 'ekran.png');
        $files = ['files' => ['name' => [$img['name']], 'type' => [$img['type']], 'tmp_name' => [$img['tmp_name']], 'error' => [UPLOAD_ERR_OK], 'size' => [$img['size']]]];
        $r = $this->request('POST', '/destek', ['order_token' => $o['track_token'], 'name' => 'Ayşe Yılmaz', 'email' => 'musteri@test.local', 'category' => 'shipping',
            'subject' => 'Kargom gelmedi', 'body' => 'Siparişim 5 gündür yolda görünüyor.'], [], '', $files);
        $t = $db->first('SELECT * FROM support_tickets');
        $this->assertSame(['customer', (int) $o['id'], 'open'], [$t['kind'], (int) $t['order_id'], $t['status']]);
        $this->assertSame('/destek/' . $t['number'] . '/' . $t['token'], (string) parse_url($r->headers['Location'] ?? '', PHP_URL_PATH));
        $this->assertSame(['musteri@test.local', 'yonetim@test.local'], array_column($app->mailer()->sent, 'to'), 'müşteriye takip bağlantısı, yönetime bildirim');
        $this->assertContains($t['token'], $app->mailer()->sent[0]['html']);
        $this->assertTrue(strtotime((string) $t['due_at']) > time() + 23 * 3600, 'ilk yanıt hedefi 24 saat');

        $url = '/destek/' . $t['number'] . '/' . $t['token'];
        $page = $this->request('GET', $url)->body;
        $this->assertContains('5 gündür yolda', $page);
        $this->assertContains('ekran.png', $page);
        $mid = (int) $db->value('SELECT id FROM support_messages WHERE ticket_id = ?', [$t['id']]);
        $this->assertSame('image/png', $this->request('GET', $url . '/ek/' . $mid . '/0')->headers['Content-Type'] ?? '');
        $this->assertSame(404, $this->request('GET', '/destek/' . $t['number'] . '/' . str_repeat('0', 40))->status, 'yanlış bağlantı');
        $this->assertSame(404, $this->request('GET', '/destek/' . $t['number'] . '/' . str_repeat('0', 40) . '/ek/' . $mid . '/0')->status);

        // ekip: iç not müşteriye gitmez ve görünmez; yanıt gider
        $this->loginAsAdmin();
        $this->assertContains('Kargom gelmedi', $this->request('GET', '/yonetim/destek')->body);
        $sent = count($app->mailer()->sent);
        $this->request('POST', '/yonetim/destek/' . $t['id'], ['body' => 'Kargo firmasına sorduk.', 'internal' => '1']);
        $this->assertSame($sent, count($app->mailer()->sent));
        $this->assertSame(null, $db->value('SELECT first_reply_at FROM support_tickets WHERE id = ?', [$t['id']]), 'iç not yanıt sayılmaz');
        $this->request('POST', '/yonetim/destek/' . $t['id'], ['body' => 'Paketiniz yarın dağıtıma çıkacak.']);
        $row = $db->first('SELECT status, first_reply_at, assigned_to FROM support_tickets WHERE id = ?', [$t['id']]);
        $this->assertSame('answered', $row['status']);
        $this->assertTrue($row['first_reply_at'] !== null && (int) $row['assigned_to'] > 0);
        $this->assertContains('yarın dağıtıma', end($app->mailer()->sent)['html']);
        $page = $this->request('GET', $url)->body;
        $this->assertContains('yarın dağıtıma', $page);
        $this->assertNotContains('Kargo firmasına sorduk', $page, 'iç not müşteriye görünmez');
        $this->request('POST', $url, ['body' => 'Teşekkürler, bekliyorum.']);
        $this->assertSame('open', $db->value('SELECT status FROM support_tickets WHERE id = ?', [$t['id']]), 'müşteri yazınca yeniden yanıt bekler');

        // süresi geçen talep kuyrukta
        $db->insert('support_tickets', ['number' => 'DST-999999', 'token' => str_repeat('a', 40), 'kind' => 'customer', 'customer_id' => 0, 'vendor_id' => 0, 'order_id' => 0,
            'name' => 'Geç', 'email' => 'gec@test.local', 'category' => 'other', 'subject' => 'Eski talep', 'status' => 'open', 'priority' => 'normal', 'assigned_to' => 0,
            'due_at' => date('Y-m-d H:i:s', time() - 3600), 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $late = $this->request('GET', '/yonetim/destek?gecikmis=1')->body;
        $this->assertContains('Eski talep', $late);
        $this->assertNotContains('Kargom gelmedi', $late);
    }

    public function testSellerTicketAndAnnouncements(): void
    {
        $app = $this->market(['support']);
        $db = $app->db();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $b = $this->vendor($app, 'Satıcı B', '3333333333');
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        $this->assertContains('Yeni destek talebi', $this->request('GET', '/satici-paneli/destek')->body);
        $this->request('POST', '/satici-paneli/destek', ['category' => 'finance', 'subject' => 'Hakediş sorusu', 'body' => 'Geçen haftanın ödemesi görünmüyor.']);
        $t = $db->first('SELECT * FROM support_tickets');
        $this->assertSame(['seller', $a], [$t['kind'], (int) $t['vendor_id']]);
        $this->assertContains('ödemesi görünmüyor', $this->request('GET', '/satici-paneli/destek/' . $t['id'])->body);
        $this->request('POST', '/satici-paneli/cikis');
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-b@satici.test', 'password' => 'satici-sifre-123']);
        $this->assertNotContains('ödemesi görünmüyor', $this->request('GET', '/satici-paneli/destek/' . $t['id'])->body, 'başka satıcının talebi açılmaz');

        // duyuru: panelde okunmamış uyarısı, okununca kalkar, e-posta isteğe bağlı
        $this->loginAsAdmin();
        $app->mailer()->sent = [];
        $this->request('POST', '/yonetim/duyurular', ['title' => 'Kargo anlaşması yenilendi', 'body' => 'Yeni desi tablosu 1 Ocak\'ta başlıyor.', 'important' => '1', 'email' => '1']);
        $this->assertSame(2, (int) $db->value('SELECT emailed FROM announcements'));
        $this->assertSame(2, count($app->mailer()->sent));
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-b@satici.test', 'password' => 'satici-sifre-123']);
        $this->assertContains('okunmamış Rafımda duyurusu', $this->request('GET', '/satici-paneli')->body);
        $this->assertContains('desi tablosu', $this->request('GET', '/satici-paneli/duyurular')->body);
        $this->assertNotContains('okunmamış Rafımda duyurusu', $this->request('GET', '/satici-paneli')->body);
        $this->assertSame(1, $app->container->get('support')->unreadCount($a), 'diğer satıcı henüz okumadı');
    }
}
