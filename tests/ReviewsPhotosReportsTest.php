<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Modules\Marketing\Reviews;

/** Yorum fotoğrafı, yıldız dağılımı, yorumu bildirme ve yalnızca satın alanın yorumu. */
final class ReviewsPhotosReportsTest extends TestCase
{
    public function testPhotosDistributionAndReports(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'marketing']);
        $db = $app->db();
        $catalog = $app->container->get('catalog');
        $pid = $catalog->save(['name' => 'Kahve makinesi', 'price' => 1500, 'stock' => 5, 'track_stock' => 1, 'active' => 1]);
        $customers = $app->container->get('customers');
        $cid = $customers->register(['name' => 'Ayşe Kaya', 'first_name' => 'Ayşe', 'last_name' => 'Kaya', 'email' => 'ayse@test.local', 'password' => 'gizli-sifre-123', 'phone' => '']);
        $customers->login($customers->find($cid));
        $now = $db->now();
        $oid = $db->insert('orders', ['number' => 'SPG900002', 'track_token' => str_repeat('e', 40), 'customer_id' => $cid, 'email' => 'ayse@test.local', 'customer_name' => 'Ayşe Kaya',
            'status' => 'delivered', 'payment_status' => 'paid', 'subtotal' => 1500, 'grand_total' => 1500, 'shipping_address' => '{}', 'billing_address' => '{}',
            'payment_data' => '', 'customer_note' => '', 'admin_note' => '', 'created_at' => $now, 'updated_at' => $now]);
        $db->insert('order_items', ['order_id' => $oid, 'product_id' => $pid, 'variant_id' => 0, 'sku' => 'K1', 'name' => 'Kahve makinesi', 'variant_label' => '',
            'unit_price' => 1500, 'qty' => 1, 'vat_rate' => 20, 'line_total' => 1500, 'image' => '']);

        $four = [$this->fakeImage(300, 300, 'a.png'), $this->fakeImage(300, 300, 'b.png'), $this->fakeImage(300, 300, 'c.png'), $this->fakeImage(300, 300, 'd.png')];
        $this->assertSame('En çok 3 fotoğraf ekleyebilirsiniz.', $app->container->get('reviews')->add($pid, $customers->current(), ['rating' => 5, 'body' => 'Harika kahve yapıyor.'], '', $four));
        // formdan çoklu dosya (photos[]) PHP'nin alan alan biçimiyle gelir
        $img = $this->fakeImage(400, 300, 'kahve.png');
        $files = ['photos' => ['name' => [$img['name']], 'type' => [$img['type']], 'tmp_name' => [$img['tmp_name']], 'error' => [UPLOAD_ERR_OK], 'size' => [$img['size']]]];
        $this->request('POST', '/urun/' . $pid . '/yorum', ['rating' => '4', 'title' => 'Güzel', 'body' => 'Köpüğü çok iyi, sessiz çalışıyor.'], [], '', $files);
        $rv = $db->first('SELECT * FROM product_reviews');
        $this->assertSame('pending', $rv['status'], 'fotoğraflı yorum onaydan geçer');
        $this->assertSame(1, count(Reviews::photos($rv)));
        $app->container->get('reviews')->setStatus((int) $rv['id'], 'approved');
        // ikinci müşterinin puanı (doğrudan) dağılım için
        $db->insert('product_reviews', ['product_id' => $pid, 'customer_id' => 0, 'name' => 'M', 'rating' => 2, 'title' => '', 'body' => 'Beklediğim gibi değil.', 'status' => 'approved',
            'verified' => 1, 'reply' => '', 'ip' => '', 'photos' => '[]', 'reports' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $app->container->get('reviews')->refresh($pid);
        $this->assertSame([5 => 0, 4 => 1, 3 => 0, 2 => 1, 1 => 0], $app->container->get('reviews')->distribution($pid));
        $page = $this->request('GET', (string) parse_url(\Sp\Modules\Catalog\Catalog::productUrl($catalog->find($pid)), PHP_URL_PATH))->body;
        $this->assertContains('class="rv-dist"', $page);
        $this->assertContains('alt="Müşteri fotoğrafı"', $page);
        $this->assertContains('Yorumu bildir', $page);

        // bildirim: sebep zorunlu, aynı kişi bir kez, 3 bildirimde yayından kalkar
        $reviews = $app->container->get('reviews');
        $rid = (int) $rv['id'];
        $this->assertSame('Bildirme sebebini seçin.', $reviews->report($rid, 'c9', 'yok'));
        $this->request('POST', '/yorum/' . $rid . '/bildir', ['reason' => 'offensive']);
        $this->request('POST', '/yorum/' . $rid . '/bildir', ['reason' => 'fake']);
        $this->assertSame(1, (int) $db->value('SELECT reports FROM product_reviews WHERE id = ?', [$rid]), 'aynı kişinin ikinci bildirimi sayılmaz');
        $reviews->report($rid, 'c100', 'ad');
        $this->assertSame('approved', $db->value('SELECT status FROM product_reviews WHERE id = ?', [$rid]));
        $reviews->report($rid, 'c101', 'unrelated');
        $this->assertSame('pending', $db->value('SELECT status FROM product_reviews WHERE id = ?', [$rid]), '3 bildirimde yönetim yeniden inceler');
        $this->assertSame(1, (int) $catalog->find($pid)['review_count'], 'yayından kalkan yorum puana sayılmaz');
        $this->loginAsAdmin();
        $adm = $this->request('GET', '/yonetim/yorumlar?durum=reported')->body;
        $this->assertContains('3 bildirim', $adm);
        $this->assertContains('Köpüğü çok iyi', $adm);
    }
}
