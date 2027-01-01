<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\App;

/**
 * Rafi alışveriş asistanı: müşterinin yazdığı isteği (ör. "5000 TL altı robot süpürge") gerçek katalogdan yanıtlar.
 * Katalogda olmayan ürün, fiyat ya da özellik uydurmaz; bulamazsa bunu söyler ve aramaya yönlendirir.
 */
final class RafiTest extends TestCase
{
    private function app(): App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop']);
        $c = $app->container->get('catalog');
        foreach ([['Akıllı Robot Süpürge X1', 4000, 5], ['Akıllı Robot Süpürge Pro', 7000, 3], ['Kablosuz Kulaklık', 1000, 9], ['Robot Süpürge Mini', 3500, 0]] as [$n, $p, $s]) {
            $c->save(['name' => $n, 'price' => $p, 'stock' => $s, 'track_stock' => 1, 'active' => 1]);
        }
        $c->flush();
        return $app;
    }

    private function ask(string $q): array
    {
        $r = $this->request('GET', '/rafi?q=' . rawurlencode($q));
        $this->assertSame(200, $r->status);
        return (array) json_decode($r->body, true);
    }

    public function testBudgetAndProductTypeFromRealCatalog(): void
    {
        $this->app();
        $a = $this->ask('5000 TL altı robot süpürge önerir misin?');
        $this->assertSame(['Akıllı Robot Süpürge X1'], array_column($a['products'], 'name'), 'bütçe içinde, stokta olan');
        $this->assertContains('5.000', $a['reply']);
        $this->assertContains('/urun/', $a['products'][0]['url']);
        $this->assertContains('4.000', $a['products'][0]['price']);
    }

    public function testCheapestAndPluralForms(): void
    {
        $this->app();
        $a = $this->ask('en ucuz robot süpürgeler');
        $this->assertSame('Akıllı Robot Süpürge X1', $a['products'][0]['name']);
        $this->assertSame(2, count($a['products']), 'tükenen ürün önerilmez');
        $b = $this->ask('kulaklık');
        $this->assertSame(['Kablosuz Kulaklık'], array_column($b['products'], 'name'));
    }

    public function testNothingFoundIsSaidPlainly(): void
    {
        $this->app();
        $a = $this->ask('uçan halı');
        $this->assertSame([], $a['products']);
        $this->assertContains('bulamadım', $a['reply']);
        $this->assertContains('/ara?q=', $a['search']);
    }

    public function testWidgetAndSwitch(): void
    {
        $app = $this->app();
        $this->assertContains('data-rafi', $this->request('GET', '/')->body);
        $app->settings()->set('storefront.rafi', '0');
        $this->assertNotContains('data-rafi', $this->request('GET', '/')->body);
        $this->assertSame(404, $this->request('GET', '/rafi?q=kulaklık')->status);
    }

    public function testReadyQuestionsReturnRealProducts(): void
    {
        $app = $this->app();
        $db = $app->db();
        $c = $app->container->get('catalog');
        $x1 = (int) $db->value("SELECT id FROM products WHERE name = 'Akıllı Robot Süpürge X1'");
        $db->update('products', ['compare_price' => 5000], ['id' => $x1]);
        $c->flush();
        $chips = $db->all('SELECT * FROM rafi_chips WHERE active = 1 ORDER BY sort, id');
        $this->assertContains('İndirimli ürünler', implode('|', array_column($chips, 'label')), 'hazır sorular kurulumla gelir');
        $home = $this->request('GET', '/')->body;
        $this->assertContains('data-rafi-chip', $home);
        $this->assertContains('İndirimli ürünler', $home);

        $sale = (int) $db->value("SELECT id FROM rafi_chips WHERE kind = 'discounted'");
        $a = (array) json_decode($this->request('GET', '/rafi?hazir=' . $sale)->body, true);
        $this->assertSame(['Akıllı Robot Süpürge X1'], array_column($a['products'], 'name'), 'yalnız indirimli ve stokta');
        $this->assertContains('/kampanyalar', $a['search']);

        $budget = (int) $db->value("SELECT id FROM rafi_chips WHERE kind = 'budget' ORDER BY CAST(value AS INTEGER) LIMIT 1");
        $db->update('rafi_chips', ['value' => '1500'], ['id' => $budget]);
        $b = (array) json_decode($this->request('GET', '/rafi?hazir=' . $budget)->body, true);
        $this->assertSame(['Kablosuz Kulaklık'], array_column($b['products'], 'name'));

        $db->update('products', ['compare_price' => 0], ['id' => $x1]);
        $c->flush();
        $none = (array) json_decode($this->request('GET', '/rafi?hazir=' . $sale)->body, true);
        $this->assertSame([], $none['products']);
        $this->assertContains('şu an', $none['reply']);

        $db->update('rafi_chips', ['active' => 0], ['id' => $sale]);
        $this->assertSame(404, $this->request('GET', '/rafi?hazir=' . $sale)->status, 'kapalı soru yanıt vermez');
        $this->assertSame(404, $this->request('GET', '/rafi?hazir=99999')->status);
    }

    public function testAdminEditsAndOrdersReadyQuestions(): void
    {
        $app = $this->app();
        $db = $app->db();
        $this->loginAsAdmin();
        $page = $this->request('GET', '/yonetim/rafi');
        $this->assertSame(200, $page->status);
        $this->assertContains('Hazır sorular', $page->body);
        $rows = [];
        foreach ($db->all('SELECT * FROM rafi_chips ORDER BY sort, id') as $i => $ch) {
            $rows[$ch['id']] = ['label' => $ch['label'], 'kind' => $ch['kind'], 'value' => $ch['value'], 'sort' => (string) (100 - $i), 'active' => '1'];
        }
        $first = array_key_first($rows);
        $rows[$first]['delete'] = '1';
        $res = $this->request('POST', '/yonetim/rafi', ['chips' => $rows, 'new' => ['label' => 'Kulaklıklar', 'kind' => 'search', 'value' => 'kulaklık', 'sort' => '0', 'active' => '1']]);
        $this->assertSame(302, $res->status);
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM rafi_chips WHERE id = ?', [$first]));
        $new = $db->first("SELECT * FROM rafi_chips WHERE label = 'Kulaklıklar'");
        $this->assertSame('search', $new['kind']);
        $this->assertSame('Kulaklıklar', (string) $db->value('SELECT label FROM rafi_chips WHERE active = 1 ORDER BY sort, id LIMIT 1'), 'sıralama kaydedilir');
        $a = (array) json_decode($this->request('GET', '/rafi?hazir=' . $new['id'])->body, true);
        $this->assertSame(['Kablosuz Kulaklık'], array_column($a['products'], 'name'));

        $bad = $this->request('POST', '/yonetim/rafi', ['chips' => [], 'new' => ['label' => 'Bütçe', 'kind' => 'budget', 'value' => 'abc', 'active' => '1']]);
        $this->assertSame(0, (int) $db->value("SELECT COUNT(*) FROM rafi_chips WHERE label = 'Bütçe'"), 'geçersiz tutar kaydedilmez');
    }
}
