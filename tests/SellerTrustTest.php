<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

use Sp\Modules\Vendor\SellerQuestions;
use Sp\Modules\Vendor\SellerReviews;
use Sp\Tests\Support\MarketHelpers;

/** Satıcıya sor, satıcı değerlendirmesi, mağaza takibi ve satıcı puanı. */
final class SellerTrustTest extends TestCase
{
    use MarketHelpers;

    private function sellerLogin(string $name): void
    {
        $this->request('POST', '/satici-paneli/cikis');
        $this->request('POST', '/satici-paneli/giris', ['email' => slugify($name) . '@satici.test', 'password' => 'satici-sifre-123']);
    }

    public function testQuestionsGoToSellerAndContactInfoIsBlocked(): void
    {
        $app = $this->market(['growth']);
        $db = $app->db();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $pa = $this->product($app, $a, 'Blender', 900);
        $pp = $this->product($app, $app->container->get('vendors')->platformId(), 'Rafımda ürünü', 100);
        $app->mailer()->sent = [];
        $this->request('POST', '/urun/' . $pa . '/soru', ['name' => 'Ali Veli', 'email' => 'ali@test.local', 'question' => 'Kutusunda yedek bıçak var mı?']);
        $q = $db->first('SELECT * FROM product_questions');
        $this->assertSame($a, (int) $q['vendor_id']);
        $to = array_column($app->mailer()->sent, 'to');
        $this->assertSame(['satici-a@satici.test'], $to, 'satıcının ürün sorusu yönetime değil satıcıya gider');
        $this->request('POST', '/urun/' . $pp . '/soru', ['name' => 'Ali', 'email' => 'ali@test.local', 'question' => 'Rafımda ürünü ne zaman gelir?']);
        $this->assertSame('yonetim@test.local', end($app->mailer()->sent)['to'], 'Rafımda\'nın kendi ürünü yönetime gider');

        $this->sellerLogin('Satıcı A');
        $list = $this->request('GET', '/satici-paneli/sorular');
        $this->assertContains('yedek bıçak', $list->body);
        $this->assertNotContains('ali@test.local', $list->body, 'soranın e-postası satıcıya gösterilmez');
        $this->assertNotContains('Rafımda ürünü ne zaman', $list->body, 'başka satıcının sorusu görünmez');
        $this->request('POST', '/satici-paneli/sorular/' . $q['id'], ['answer' => 'Var, bize 0532 111 22 33 numaradan ulaşın.']);
        $this->assertSame('new', $db->value('SELECT status FROM product_questions WHERE id = ?', [$q['id']]));
        $other = (int) $db->value('SELECT id FROM product_questions WHERE product_id = ?', [$pp]);
        $this->assertSame('Soru bulunamadı.', $app->container->get('vendor.questions')->answer($a, $other, 'Yarın gelir.'));
        $this->request('POST', '/satici-paneli/sorular/' . $q['id'], ['answer' => 'Evet, kutuda bir yedek bıçak var.']);
        $row = $db->first('SELECT status, answered_by FROM product_questions WHERE id = ?', [$q['id']]);
        $this->assertSame(['answered', 'seller'], [$row['status'], $row['answered_by']]);
        $this->assertSame('ali@test.local', end($app->mailer()->sent)['to']);
        $slug = (string) $db->value('SELECT slug FROM products WHERE id = ?', [$pa]);
        $page = $this->request('GET', '/urun/' . $slug)->body;
        $this->assertContains('Satıcı A satıcısının cevabı', $page);
        $this->assertContains('yedek bıçak var', $page);
        $this->assertSame(null, SellerQuestions::contactInfo('Ölçüsü 120 x 60 cm, 1500 W.'));
        $this->assertSame('Cevapta internet adresi paylaşılamaz.', SellerQuestions::contactInfo('Detay www.ornek.com.tr adresinde'));
    }

    public function testSellerReviewsModerationAndReply(): void
    {
        $app = $this->market();
        $db = $app->db();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $b = $this->vendor($app, 'Satıcı B', '3333333333');
        $o = $this->order($app, [$this->product($app, $a, 'A Ürünü', 100), $this->product($app, $b, 'B Ürünü', 50)]);
        $vos = [];
        foreach ($db->all('SELECT id, vendor_id FROM vendor_orders WHERE order_id = ?', [$o['id']]) as $vo) {
            $vos[(int) $vo['vendor_id']] = (int) $vo['id'];
        }
        $url = '/siparis/' . $o['track_token'];
        $this->assertNotContains('Satıcıyı değerlendirin', $this->request('GET', $url)->body, 'teslimden önce değerlendirme yok');
        $this->request('POST', $url . '/satici-degerlendir', ['vendor_order_id' => (string) $vos[$a], 'rating' => '5']);
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM vendor_reviews'));
        $split = $app->container->get('vendor.split');
        foreach ($vos as $id) {
            $split->setStatus($id, 'shipped', ['tracking_number' => 'K' . $id]);
            $split->setStatus($id, 'delivered');
        }
        $this->assertContains('Satıcıyı değerlendirin', $this->request('GET', $url)->body);
        $this->request('POST', $url . '/satici-degerlendir', ['vendor_order_id' => (string) $vos[$a], 'rating' => '4', 'comment' => 'Hızlı kargo, özenli paket.']);
        $this->request('POST', $url . '/satici-degerlendir', ['vendor_order_id' => (string) $vos[$a], 'rating' => '1']);
        $this->request('POST', $url . '/satici-degerlendir', ['vendor_order_id' => (string) $vos[$b], 'rating' => '9']);
        $this->request('POST', $url . '/satici-degerlendir', ['vendor_order_id' => (string) $vos[$b], 'rating' => '3']);
        $this->assertSame(2, (int) $db->value('SELECT COUNT(*) FROM vendor_reviews'), 'paket başına bir değerlendirme, puan 1-5');
        $ra = $db->first('SELECT * FROM vendor_reviews WHERE vendor_id = ?', [$a]);
        $this->assertSame(['pending', 4, 'Ayşe Y.'], [$ra['status'], (int) $ra['rating'], $ra['name']]);
        $this->assertSame('approved', $db->value('SELECT status FROM vendor_reviews WHERE vendor_id = ?', [$b]), 'yorumsuz puan hemen sayılır');
        $this->assertNotContains('Satıcıyı değerlendirin', $this->request('GET', $url)->body);

        $store = '/magaza/' . $db->value('SELECT slug FROM vendors WHERE id = ?', [$a]);
        $this->assertNotContains('özenli paket', $this->request('GET', $store)->body, 'onaysız yorum görünmez');
        $this->loginAsAdmin();
        $this->assertContains('özenli paket', $this->request('GET', '/yonetim/satici-degerlendirmeleri')->body);
        $this->request('POST', '/yonetim/satici-degerlendirmeleri/' . $ra['id'], ['status' => 'approved']);
        $this->sellerLogin('Satıcı A');
        $this->request('POST', '/satici-paneli/degerlendirmeler/' . $ra['id'] . '/cevap', ['reply' => 'Teşekkürler! Bize info@a.com adresinden yazın.']);
        $this->assertSame('', $db->value('SELECT reply FROM vendor_reviews WHERE id = ?', [$ra['id']]));
        $this->request('POST', '/satici-paneli/degerlendirmeler/' . $ra['id'] . '/cevap', ['reply' => 'Teşekkür ederiz, yine bekleriz.']);
        $this->assertContains('yine bekleriz', $this->request('GET', '/satici-paneli/degerlendirmeler')->body);
        $page = $this->request('GET', $store)->body;
        $this->assertContains('özenli paket', $page);
        $this->assertContains('yine bekleriz', $page);
        $this->assertContains('Müşteri puanı 4 / 5 (1 değerlendirme)', $page);
        $this->assertSame('Müşteri', SellerReviews::maskName(' '));
        $this->assertSame('Ali K.', SellerReviews::maskName('Ali Veli Kaya'));
    }

    public function testFollowStore(): void
    {
        $app = $this->market();
        $db = $app->db();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $slug = (string) $db->value('SELECT slug FROM vendors WHERE id = ?', [$a]);
        $r = $this->request('POST', '/magaza/' . $slug . '/takip');
        $this->assertContains('/hesabim/giris?next=', $r->headers['Location'] ?? '');
        $this->request('POST', '/hesabim/kayit', ['first_name' => 'Ayşe', 'last_name' => 'Kaya', 'email' => 'ayse@test.local', 'phone' => '05321234567', 'accept_kvkk' => '1',
            'password' => 'gizli-sifre-123', 'password_confirm' => 'gizli-sifre-123', 'accept_terms' => '1']);
        $this->request('POST', '/magaza/' . $slug . '/takip');
        $this->assertSame(1, (int) $db->value('SELECT follower_count FROM vendors WHERE id = ?', [$a]));
        $page = $this->request('GET', '/magaza/' . $slug)->body;
        $this->assertContains('Takip ediliyor', $page);
        $this->assertContains('1 takipçi', $page);
        $this->assertContains('Takip ettiğim mağazalar', $this->request('GET', '/hesabim')->body);
        $this->request('POST', '/magaza/' . $slug . '/takip');
        $this->assertSame(0, (int) $db->value('SELECT follower_count FROM vendors WHERE id = ?', [$a]));
        $this->assertContains('>Takip et<', $this->request('GET', '/magaza/' . $slug)->body);
    }

    public function testSellerScore(): void
    {
        $app = $this->market(['growth']);
        $db = $app->db();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $scores = $app->container->get('vendor.scores');
        $this->assertSame(null, $scores->compute($a)['score'], 'paketi az olan satıcı: Yeni satıcı');

        // satıcı panelinden paket iptali "satıcı iptali" olarak yazılır
        $o = $this->order($app, [$this->product($app, $a, 'Ürün', 100)]);
        $vo = (int) $db->value('SELECT id FROM vendor_orders WHERE order_id = ?', [$o['id']]);
        $this->sellerLogin('Satıcı A');
        $this->request('POST', '/satici-paneli/siparisler/' . $vo, ['action' => 'cancel', 'note' => 'Stokta kalmadı']);
        $this->assertSame(['cancelled', 'seller'], array_values($db->first('SELECT status, cancelled_by FROM vendor_orders WHERE id = ?', [$vo])));
        $db->update('vendor_orders', ['ship_by' => date('Y-m-d H:i:s', time() - 3600)], ['id' => $vo]);

        // 5 paket daha: 4'ü zamanında, 1'i geç kargoda
        $past = fn(int $h) => date('Y-m-d H:i:s', time() - $h * 3600);
        for ($i = 1; $i <= 5; $i++) {
            $db->insert('vendor_orders', ['order_id' => (int) $o['id'], 'vendor_id' => $a, 'number' => 'T-' . $i, 'status' => 'delivered', 'ship_by' => $past(100),
                'shipped_at' => $i === 5 ? $past(90) : $past(110), 'created_at' => $past(120), 'updated_at' => $past(120)]);
        }
        $c = $scores->compute($a);
        $this->assertSame(6, $c['packages']);
        $this->assertSame('%67', $c['parts']['on_time']['value']);
        $this->assertSame('%16.7', $c['parts']['cancel']['value']);
        $this->assertSame(3.9, $c['score'], '10 × (0,35 × 0,667 + 0,25 × 0) / 0,60');

        // 3 müşteri değerlendirmesi (5 puan) ve 24 saatte cevaplanan 3 soru
        for ($i = 1; $i <= 3; $i++) {
            $db->insert('vendor_reviews', ['vendor_order_id' => 1000 + $i, 'vendor_id' => $a, 'order_id' => 1, 'customer_id' => 0, 'name' => 'M', 'rating' => 5,
                'comment' => '', 'status' => 'approved', 'reply' => '', 'ip' => '', 'created_at' => $past(5), 'updated_at' => $past(5)]);
            $db->insert('product_questions', ['product_id' => 1, 'customer_id' => 0, 'vendor_id' => $a, 'name' => 'M', 'email' => 'm@test.local', 'question' => 'Soru ' . $i,
                'answer' => 'Cevap', 'public' => 1, 'status' => 'answered', 'ip' => '', 'answered_at' => $past(47), 'created_at' => $past(48), 'updated_at' => $past(47)]);
        }
        $this->assertSame(6.3, $scores->compute($a)['score'], '10 × (0,233 + 0 + 0,15 + 0,25)');
        $this->assertSame(1, $scores->refreshAll());
        $this->assertSame(6.3, (float) $db->value('SELECT score FROM vendors WHERE id = ?', [$a]));
        $this->assertContains('Satıcı puanı <strong>6,3</strong>', $this->request('GET', '/magaza/' . $db->value('SELECT slug FROM vendors WHERE id = ?', [$a]))->body);
        $this->assertContains('6,3', $this->request('GET', '/satici-paneli/degerlendirmeler')->body);
    }
}
