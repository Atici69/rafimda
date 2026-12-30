<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\App;

/**
 * Canlıda Süpürgeci ürünleri gelmedi (Yakup, 29 Aralık): ilk aktarım yalnızca zamanlanmış görevle (cron) başlıyordu,
 * "Şimdi güncelle" düğmesi ilk çalıştırmadan önce görünmüyordu. Artık yönetimde (Pazaryeri › Satıcı aktarımları) ve satıcı
 * panelinde "Şimdi başlat" var; sayfa açıkken aktarım cron beklemeden ilerler, görseller de iner. Kaynak ürün listesi yerine
 * bir web sayfası (ör. sitenin bot doğrulaması) dönerse sebep açık Türkçe yazılır.
 */
final class FeedStartTest extends TestCase
{
    private function app(): App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'shipping', 'vendor', 'importer', 'feeds']);
        $db = $app->db();
        $cat = fn(string $n, int $p) => $db->insert('categories', ['parent_id' => $p, 'name' => $n, 'slug' => $app->container->get('catalog')->uniqueSlug('categories', slugify($n)), 'active' => 1]);
        $el = (int) ($db->value("SELECT id FROM categories WHERE name = 'Elektronik' AND parent_id = 0") ?: $cat('Elektronik', 0));
        $ev = (int) ($db->value("SELECT id FROM categories WHERE name = 'Elektrikli Ev Aletleri' AND parent_id = ?", [$el]) ?: $cat('Elektrikli Ev Aletleri', $el));
        $robot = (int) ($db->value("SELECT id FROM categories WHERE name = 'Robot Süpürge' AND parent_id = ?", [$ev]) ?: $cat('Robot Süpürge', $ev));
        if (!$db->value("SELECT id FROM categories WHERE name = 'Haritalamalı Robot Süpürge'")) {
            $cat('Haritalamalı Robot Süpürge', $robot);
        }
        if (!$db->value("SELECT id FROM categories WHERE name = 'Dikey Süpürge' AND parent_id = ?", [$ev])) {
            $cat('Dikey Süpürge', $ev);
        }
        $app->container->get('catalog')->flush();
        return $app;
    }

    private function feed(): string
    {
        $item = fn(string $id, string $name, string $cat, string $price) => '<product><id>' . $id . '</id><name>' . $name . '</name><url>https://www.supurgeci.com.tr/urun/' . $id . '</url>'
            . '<image>https://www.supurgeci.com.tr/img/' . $id . '.jpg</image><price>' . $price . '</price><currency>TRY</currency><brand>Roborock</brand><category>' . $cat . '</category>'
            . '<barcode>69709957' . substr(md5($id), 0, 5) . '</barcode><stock>3</stock><in_stock>1</in_stock><condition>new</condition><description>' . $name . '</description></product>';
        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n<products>\n" . $item('R1', 'Roborock Q7 Max Robot Süpürge', 'Robot Süpürgeler', '14999.00')
            . $item('D1', 'Roborock H60 Dikey Süpürge', 'Dikey Süpürgeler', '8999.00') . '</products>';
    }

    /** @return array{0: int, 1: int} [satıcı, kaynak] */
    private function supurgeci(App $app): array
    {
        $vid = (int) $app->db()->value("SELECT id FROM vendors WHERE slug = 'supurgeci'");
        return [$vid, (int) $app->db()->value('SELECT id FROM import_sources WHERE vendor_id = ?', [$vid])];
    }

    public function testAdminStartsFirstImportWithoutCron(): void
    {
        $app = $this->app();
        [$vid, $sid] = $this->supurgeci($app);
        $body = $this->feed();
        $app->container->instance('importer.downloader', fn($u, $dest) => file_put_contents($dest, $body));
        $this->loginAsAdmin();
        $page = $this->request('GET', '/yonetim/satici-aktarimlari')->body;
        $this->assertContains('Başlatılmadı', $page);
        $this->assertContains('/yonetim/satici-aktarimlari/' . $sid . '/baslat', $page);
        $r = $this->request('POST', '/yonetim/satici-aktarimlari/' . $sid . '/baslat');
        $this->assertSame(302, $r->status);
        $runId = (int) $app->db()->value('SELECT id FROM import_runs WHERE source_id = ?', [$sid]);
        $this->assertContains('/yonetim/satici-aktarimlari/sonuc/' . $runId, (string) ($r->headers['Location'] ?? ''));
        $this->assertSame(200, $this->request('GET', '/yonetim/satici-aktarimlari/sonuc/' . $runId)->status);
        // sayfa açıkken ilerler (cron yok)
        for ($i = 0; $i < 10; $i++) {
            $j = json_decode($this->request('POST', '/yonetim/satici-aktarimlari/sonuc/' . $runId . '/ilerle')->body, true);
            if (($j['data']['status'] ?? '') === 'done') {
                break;
            }
        }
        $this->assertSame('done', $j['data']['status'] ?? null);
        $this->assertSame(2, (int) $app->db()->value("SELECT COUNT(*) FROM products WHERE vendor_id = ? AND approval_status = 'approved'", [$vid]));
        // görsel işleri de aynı sayfadan ilerler
        $this->assertTrue(array_key_exists('images', $j['data']));
    }

    public function testBotCheckPageIsExplainedInPlainTurkish(): void
    {
        $app = $this->app();
        [, $sid] = $this->supurgeci($app);
        $html = '<!DOCTYPE html><html><head><title>One moment, please...</title></head><body><p>Please wait while your request is being verified...</p></body></html>';
        $app->container->instance('importer.downloader', fn($u, $dest) => file_put_contents($dest, $html));
        $run = $app->container->get('importer')->runNow($sid);
        $this->assertSame('failed', $run['status']);
        $this->assertContains('web sayfası döndü', (string) $run['message']);
        $this->assertContains('bot', (string) $run['message']);
        $this->loginAsAdmin();
        $this->assertContains('web sayfası döndü', $this->request('GET', '/yonetim/satici-aktarimlari')->body);
    }

    public function testSellerPanelOffersStartBeforeFirstRun(): void
    {
        $app = $this->app();
        [$vid, $sid] = $this->supurgeci($app);
        $db = $app->db();
        $db->insert('vendor_users', ['vendor_id' => $vid, 'email' => 'sahip@supurgeci.test', 'password' => password_hash('satici-sifre-123', PASSWORD_DEFAULT), 'name' => 'Sahip', 'role' => 'owner',
            'active' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $app->settings()->set('vendor.two_factor', '0');
        $this->assertSame(302, $this->request('POST', '/satici-paneli/giris', ['email' => 'sahip@supurgeci.test', 'password' => 'satici-sifre-123'])->status);
        $page = $this->request('GET', '/satici-paneli/aktarim')->body;
        $this->assertContains('/satici-paneli/aktarim/' . $sid . '/baslat', $page);
        $this->assertContains('Şimdi başlat', $page);
    }
}
