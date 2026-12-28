<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

final class CustomerListsTest extends TestCase
{
    use Support\MarketHelpers;

    private function login(): void
    {
        $this->request('POST', '/hesabim/kayit', ['first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'email' => 'ayse@test.local',
            'password' => 'gizli-sifre-1', 'password_confirm' => 'gizli-sifre-1', 'accept_kvkk' => '1']);
    }

    public function testCardHeartShowsSavedFavorite(): void
    {
        $app = $this->market();
        $a = $this->vendor($app, 'Satıcı A', '1111111111');
        $pid = $this->product($app, $a, 'Kalp Ürünü', 100);
        $this->login();
        $this->assertNotContains('class="fav is-on"', $this->request('GET', '/ara?q=Kalp')->body);
        $this->request('POST', '/favoriler/' . $pid);
        $body = $this->request('GET', '/ara?q=Kalp')->body;
        $this->assertContains('class="fav is-on"', $body);
        $this->assertContains('aria-pressed="true"', $body);
    }

    public function testListsCreateAddShareAndPrivacy(): void
    {
        $app = $this->market();
        $a = $this->vendor($app, 'Satıcı A', '1111111111');
        $p1 = $this->product($app, $a, 'Liste Ürünü Bir', 100);
        $p2 = $this->product($app, $a, 'Liste Ürünü İki', 120);
        // giriş yapmayan liste oluşturamaz, ürün sayfası girişe yönlendirir
        $this->request('POST', '/hesabim/listelerim', ['name' => 'Ev']);
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM customer_lists'));
        $this->login();
        $url = (string) parse_url(\Sp\Modules\Catalog\Catalog::productUrl($app->container->get('catalog')->find($p1)), PHP_URL_PATH);
        $this->assertContains('Listeye ekle', $this->request('GET', $url)->body);
        // ürün sayfasından oluştur ve ekle
        $this->request('POST', '/hesabim/listelerim', ['name' => 'Ev için', 'product_id' => (string) $p1]);
        $lid = (int) $app->db()->value('SELECT id FROM customer_lists');
        $this->request('POST', '/hesabim/listelerim/' . $lid . '/ekle', ['product_id' => (string) $p2]);
        $this->request('POST', '/hesabim/listelerim/' . $lid . '/ekle', ['product_id' => (string) $p2]);
        $this->assertSame(2, (int) $app->db()->value('SELECT COUNT(*) FROM customer_list_items WHERE list_id = ?', [$lid]), 'aynı ürün bir kez');
        $page = $this->request('GET', '/hesabim/listelerim/' . $lid);
        $this->assertContains('Liste Ürünü Bir', $page->body);
        $this->assertContains('Liste Ürünü İki', $page->body);
        $this->assertContains('Ev için', $this->request('GET', '/hesabim/listelerim')->body);

        // paylaşım kapalıyken bağlantı açılmaz; açınca salt okunur görünür
        $token = (string) $app->db()->value('SELECT share_token FROM customer_lists WHERE id = ?', [$lid]);
        $this->assertSame(404, $this->request('GET', '/liste/' . $token)->status);
        $this->request('POST', '/hesabim/listelerim/' . $lid, ['name' => 'Ev için', 'is_public' => '1']);
        $this->request('POST', '/hesabim/listelerim/' . $lid . '/cikar/' . $p2);
        $this->request('POST', '/hesabim/cikis');
        $shared = $this->request('GET', '/liste/' . $token);
        $this->assertSame(200, $shared->status);
        $this->assertContains('Liste Ürünü Bir', $shared->body);
        $this->assertNotContains('Liste Ürünü İki', $shared->body);
        $this->assertNotContains('Listeden çıkar', $shared->body);
        $this->assertContains('noindex', $shared->body);

        // başka müşteri bu listeye ekleyemez, silemez
        $this->request('POST', '/hesabim/kayit', ['first_name' => 'Can', 'last_name' => 'Demir', 'email' => 'can@test.local',
            'password' => 'gizli-sifre-2', 'password_confirm' => 'gizli-sifre-2', 'accept_kvkk' => '1']);
        $this->request('POST', '/hesabim/listelerim/' . $lid . '/ekle', ['product_id' => (string) $p2]);
        $this->request('POST', '/hesabim/listelerim/' . $lid . '/sil');
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM customer_lists WHERE id = ?', [$lid]));
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM customer_list_items WHERE list_id = ?', [$lid]));
        $this->assertSame(302, $this->request('GET', '/hesabim/listelerim/' . $lid)->status);
    }
}
