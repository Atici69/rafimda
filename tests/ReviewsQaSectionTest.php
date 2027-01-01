<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

use Sp\Core\App;
use Sp\Core\Http\Client;

/**
 * Ürün sayfasında değerlendirmeler ve soru-cevap: puan özeti, yatay yorum kartları (gizlenmiş ad, hangi satıcıdan alındığı, faydalı),
 * tüm yorumlar sayfası, konu süzgeçli soru-cevap, Gemini anahtarı girilirse günde bir kez yazılan yorum özeti.
 */
final class ReviewsQaSectionTest extends TestCase
{
    use Support\MarketHelpers;

    private function setup3(): array
    {
        $app = $this->market(['marketing', 'growth']);
        $db = $app->db();
        $a = $this->vendor($app, 'Kappa Ev', '1212121212');
        $pid = $this->product($app, $a, 'Kappa Termos', 300);
        $now = $db->now();
        foreach ([['Ayşe Yılmaz', 5, 'Çayı saatlerce sıcak tutuyor, çok memnunum.', '["2026/12/a.jpg"]'], ['Mehmet Kaya', 4, 'Kapağı biraz sıkı ama sızdırmıyor.', '[]'],
            ['Zeynep Ak', 5, '', '[]']] as $i => [$n, $r, $body, $ph]) {   // üçüncüsü yalnız puan
            $db->insert('product_reviews', ['product_id' => $pid, 'customer_id' => 0, 'vendor_id' => $a, 'name' => $n, 'rating' => $r, 'title' => '', 'body' => $body,
                'status' => 'approved', 'verified' => 1, 'reply' => '', 'ip' => '', 'photos' => $ph, 'reports' => 0, 'helpful_count' => $i, 'created_at' => $now, 'updated_at' => $now]);
        }
        $app->container->get('reviews')->refresh($pid);
        foreach ([['Garantisi kaç yıl?', 'İki yıl garantilidir.'], ['Kargo ne zaman çıkar?', 'Aynı gün kargoya veriyoruz.'], ['Bulaşık makinesinde yıkanır mı?', 'Elde yıkamanızı öneririz.']] as [$q, $ans]) {
            $db->insert('product_questions', ['product_id' => $pid, 'customer_id' => 0, 'vendor_id' => $a, 'name' => 'Ali Veli', 'email' => 'a@test.local', 'question' => $q, 'answer' => $ans,
                'public' => 1, 'status' => 'answered', 'ip' => '', 'answered_by' => 'vendor', 'answered_at' => date('Y-m-d H:i:s', time() - 3600), 'created_at' => date('Y-m-d H:i:s', time() - 3 * 3600),
                'updated_at' => $now]);
        }
        $url = (string) parse_url(\Sp\Modules\Catalog\Catalog::productUrl($app->container->get('catalog')->find($pid)), PHP_URL_PATH);
        return [$app, $pid, $a, $url];
    }

    public function testReviewSectionOnProductPage(): void
    {
        [$app, $pid, , $url] = $this->setup3();
        $b = $this->request('GET', $url)->body;
        $this->assertContains('Ürün değerlendirmeleri', $b);
        $this->assertContains('3 değerlendirme', $b);
        $this->assertContains('2 yorum', $b, 'yalnız puan verilenler yorum sayılmaz');
        $this->assertContains('1 fotoğraflı', $b);
        $this->assertContains('A*** Y*****', $b, 'ad gizlenir');
        $this->assertNotContains('Ayşe Yılmaz', $b);
        $this->assertContains('Kappa Ev</a> satıcısından alındı', $b);
        $this->assertContains('Tüm yorumları göster', $b);
        $this->assertNotContains('Değerlendirme özeti', $b, 'anahtar yokken özet yok');

        $all = $this->request('GET', '/urun/' . $pid . '/yorumlar')->body;
        $this->assertContains('Çayı saatlerce', $all);
        $this->assertContains('Kapağı biraz sıkı', $all);
        $four = $this->request('GET', '/urun/' . $pid . '/yorumlar?yildiz=4')->body;
        $this->assertContains('Kapağı biraz sıkı', $four);
        $this->assertNotContains('Çayı saatlerce', $four);
        $photo = $this->request('GET', '/urun/' . $pid . '/yorumlar?fotografli=1')->body;
        $this->assertContains('Çayı saatlerce', $photo);
        $this->assertNotContains('Kapağı biraz sıkı', $photo);
        $this->assertSame(404, $this->request('GET', '/urun/999999/yorumlar')->status);
    }

    public function testHelpfulVoteCountsOncePerVisitor(): void
    {
        [$app, $pid] = $this->setup3();
        $db = $app->db();
        $rid = (int) $db->value("SELECT id FROM product_reviews WHERE name = 'Mehmet Kaya'");
        $before = (int) $db->value('SELECT helpful_count FROM product_reviews WHERE id = ?', [$rid]);
        $this->request('POST', '/yorum/' . $rid . '/faydali');
        $this->request('POST', '/yorum/' . $rid . '/faydali');
        $this->assertSame($before + 1, (int) $db->value('SELECT helpful_count FROM product_reviews WHERE id = ?', [$rid]));
    }

    public function testReviewRecordsSellerItWasBoughtFrom(): void
    {
        [$app, $pid, $a] = $this->setup3();
        $db = $app->db();
        $o = $this->order($app, [$pid]);
        $db->update('orders', ['customer_id' => 77], ['id' => $o['id']]);
        $err = $app->container->get('reviews')->add($pid, ['id' => 77, 'name' => 'Deniz Er', 'email' => 'd@test.local'], ['rating' => 5, 'body' => 'Çok güzel bir termos, tavsiye ederim.']);
        $this->assertSame(null, $err);
        $this->assertSame($a, (int) $db->value('SELECT vendor_id FROM product_reviews WHERE customer_id = 77'));
    }

    public function testQuestionSectionWithTopics(): void
    {
        [$app, $pid, , $url] = $this->setup3();
        $b = $this->request('GET', $url)->body;
        $this->assertContains('Soru &amp; Cevap', $b);
        $this->assertContains('qa-count">3<', $b);
        $this->assertContains('Garanti (1)', $b);
        $this->assertContains('Kargo ve teslimat (1)', $b);
        $this->assertContains('Kappa Ev satıcısının cevabı', $b);
        $this->assertContains('2 saat içinde cevaplandı', $b);
        $this->assertContains('Tüm soruları göster', $b);
        $g = $this->request('GET', '/urun/' . $pid . '/sorular?konu=garanti')->body;
        $this->assertContains('Garantisi kaç yıl?', $g);
        $this->assertNotContains('Kargo ne zaman çıkar?', $g);
        $this->assertContains('Kargo ne zaman çıkar?', $this->request('GET', '/urun/' . $pid . '/sorular')->body);
    }

    public function testGeminiSummaryIsWrittenDailyAndSendsNoNames(): void
    {
        [$app, $pid, $a, $url] = $this->setup3();
        $db = $app->db();
        $db->insert('product_reviews', ['product_id' => $pid, 'customer_id' => 0, 'vendor_id' => $a, 'name' => 'Can Öz', 'rating' => 5, 'title' => '', 'body' => 'Hafif ve şık, işe götürüyorum.',
            'status' => 'approved', 'verified' => 1, 'reply' => '', 'ip' => '', 'photos' => '[]', 'reports' => 0, 'helpful_count' => 0, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $sent = [];
        $status = 200;
        $app->container->instance('http', new Client(function (string $m, string $u, array $h, string $body) use (&$sent, &$status) {
            $sent[] = ['url' => $u, 'headers' => $h, 'body' => $body];
            return ['status' => $status, 'body' => (string) json_encode(['candidates' => [['content' => ['parts' => [['text' => "- Müşteriler ürünün içeceği uzun süre sıcak tuttuğunu söylüyor.\n- Bazı müşteriler kapağın sıkı olduğunu belirtiyor."]]]]]])];
        }));
        $summaries = $app->container->get('review_summaries');
        $this->assertSame(0, $summaries->generateDue(), 'anahtar yokken çağrı yapılmaz');
        $this->assertSame([], $sent);

        $app->settings()->set('marketing.gemini_key', 'deneme-anahtar');
        $status = 429;
        $this->assertSame(0, $summaries->generateDue(), 'sınır aşılınca özet yazılmaz, sonra yeniden denenir');
        $this->assertSame(1, count($sent), 'istek gitti ama özet yazılmadı');
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM review_summaries'));

        $status = 200;
        $sent = [];
        $this->assertSame(1, $summaries->generateDue());
        $this->assertContains('generativelanguage.googleapis.com', $sent[0]['url']);
        $this->assertSame('deneme-anahtar', $sent[0]['headers']['x-goog-api-key'] ?? '');
        $this->assertNotContains('deneme-anahtar', $sent[0]['url'], 'anahtar adreste gitmez');
        $this->assertContains('Çayı saatlerce', $sent[0]['body']);
        $this->assertNotContains('Ayşe', $sent[0]['body'], 'müşteri adı gönderilmez');
        $this->assertSame(0, $summaries->generateDue(), 'yeni yorum yoksa yeniden yazılmaz');

        $b = $this->request('GET', $url)->body;
        $this->assertContains('Değerlendirme özeti', $b);
        $this->assertContains('uzun süre sıcak tuttuğunu', $b);
        $this->assertContains('Bu özeti faydalı buldunuz mu?', $b);
        $this->request('POST', '/urun/' . $pid . '/yorum-ozeti', ['oy' => 'evet']);
        $this->request('POST', '/urun/' . $pid . '/yorum-ozeti', ['oy' => 'evet']);
        $this->assertSame(1, (int) $db->value('SELECT helpful_yes FROM review_summaries WHERE product_id = ?', [$pid]));

        $app->settings()->set('marketing.gemini_key', '');
        $this->assertNotContains('Değerlendirme özeti', $this->request('GET', $url)->body, 'anahtar kaldırılınca özet gizlenir');
    }
}
