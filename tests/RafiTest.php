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
}
