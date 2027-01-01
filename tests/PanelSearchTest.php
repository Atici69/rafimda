<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

/**
 * Panel araması (Yakup, 1 Ocak: "yönetim paneline arama alanı koymak lazım mesela rafi yazdığımda bulunması kolay olabilir").
 * Yönetim: sayfalar, ayar kutuları, ürün, sipariş, müşteri, satıcı; Türkçe harf duyarsız. Satıcı: yalnızca kendi ürün ve siparişleri.
 */
final class PanelSearchTest extends TestCase
{
    use Support\MarketHelpers;

    public function testAdminFindsSettingBoxPagesAndRecords(): void
    {
        $app = $this->market();
        $vid = $this->vendor($app, 'Evim Dekor', '1111111111');
        $pid = $this->product($app, $vid, 'MIOJI Mio 8 Plus', 2076.9);
        $order = $this->order($app, [$pid]);
        $this->loginAsAdmin();

        $json = function (string $q) {
            $r = $this->request('GET', '/yonetim/ara?json=1&q=' . rawurlencode($q));
            $d = json_decode($r->body, true);
            $this->assertSame(200, $r->status, $q);
            return $d;
        };
        $find = function (array $res, string $group): array {
            foreach ($res['groups'] as $g) {
                if ($g['title'] === $group) {
                    return $g['items'];
                }
            }
            return [];
        };

        // "rafi" Ayarlar'daki kutuyu bulur; bağlantı kutuyu işaret eder
        $items = $find($json('rafi'), 'Ayarlar');
        $this->assertTrue((bool) $items, 'Rafi ayar kutusu bulunmalı');
        $this->assertContains('Rafi alışveriş asistanı', $items[0]['label']);
        $this->assertContains('/yonetim/ayarlar#ayar-storefront__rafi', $items[0]['url']);
        $this->assertContains('id="ayar-storefront__rafi"', $this->request('GET', '/yonetim/ayarlar')->body);

        // Türkçe harf duyarsız menü araması
        $this->assertContains('Siparişler', implode('|', array_column($find($json('siparis'), 'Sayfalar'), 'label')));
        // kayıtlar: i ile ı aynı
        $this->assertSame('MIOJI Mio 8 Plus', $find($json('mioji'), 'Ürünler')[0]['label'] ?? null);
        $this->assertContains((string) $order['number'], $find($json((string) $order['number']), 'Siparişler')[0]['label'] ?? '');
        $this->assertSame('Evim Dekor', $find($json('evim'), 'Satıcılar')[0]['label'] ?? null);
        $this->assertContains('Ayşe Yılmaz', $find($json('ayşe'), 'Siparişler')[0]['label'] ?? '', 'müşteri adıyla sipariş bulunur');

        // tam sayfa ve üst çubuk
        $page = $this->request('GET', '/yonetim/ara?q=rafi')->body;
        $this->assertContains('Rafi alışveriş asistanı', $page);
        $this->assertContains('data-panel-search', $page);
        $this->assertSame([], $json('x')['groups'], 'tek harfle aranmaz');
    }

    public function testSellerSearchesOnlyOwnRecords(): void
    {
        $app = $this->market();
        $app->settings()->set('vendor.two_factor', '0');
        $a = $this->vendor($app, 'Evim Dekor', '1111111111');
        $b = $this->vendor($app, 'Komsu Magaza', '2222222222');
        $this->product($app, $a, 'Çelik Termos Mavi', 300);
        $this->product($app, $b, 'Çelik Termos Kırmızı', 310);
        $email = (string) $app->db()->value('SELECT email FROM vendor_users WHERE vendor_id = ?', [$a]);
        $this->assertSame(302, $this->request('POST', '/satici-paneli/giris', ['email' => $email, 'password' => 'satici-sifre-123'])->status);

        $res = json_decode($this->request('GET', '/satici-paneli/ara?json=1&q=termos')->body, true);
        $labels = [];
        foreach ($res['groups'] as $g) {
            foreach ($g['items'] as $it) {
                $labels[] = $it['label'];
            }
        }
        $this->assertContains('Çelik Termos Mavi', implode('|', $labels));
        $this->assertNotContains('Kırmızı', implode('|', $labels), 'başka satıcının ürünü gelmez');
        $pages = json_decode($this->request('GET', '/satici-paneli/ara?json=1&q=urunler')->body, true);
        $this->assertSame('Sayfalar', $pages['groups'][0]['title'] ?? null);
        $this->assertContains('data-panel-search', $this->request('GET', '/satici-paneli')->body);
    }
}
