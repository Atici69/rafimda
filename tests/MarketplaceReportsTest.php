<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

use Sp\Modules\Vendor\Reports;
use Sp\Tests\Support\MarketHelpers;

/** Pazaryeri raporları: ciro ve komisyon (satıcı, kategori), satıcı performansı ve satıcının satış raporu. */
final class MarketplaceReportsTest extends TestCase
{
    use MarketHelpers;

    public function testRangeIsSafe(): void
    {
        [$f, $t] = Reports::range('2026-12-10', '2026-12-01');
        $this->assertSame(['2026-12-01', '2026-12-10'], [$f, $t], 'ters tarih düzelir');
        [$f, $t] = Reports::range('kötü', '2026-12-31');
        $this->assertSame(['2026-12-02', '2026-12-31'], [$f, $t], 'varsayılan 30 gün');
        [$f] = Reports::range('2020-01-01', '2026-12-31');
        $this->assertSame('2025-12-30', $f, 'en çok bir yıl');
    }

    public function testMarketplaceRevenueAndPerformance(): void
    {
        $app = $this->market();
        $app->settings()->set('vendor.two_factor', '0');
        $db = $app->db();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $b = $this->vendor($app, 'Satıcı B', '3333333333');
        $root = (int) $db->value("SELECT id FROM categories WHERE parent_id = 0 ORDER BY id LIMIT 1");
        $child = (int) $db->value('SELECT id FROM categories WHERE parent_id = ? ORDER BY id LIMIT 1', [$root]);
        $pa = $this->product($app, $a, 'A Ürünü', 100, $child);
        $pb = $this->product($app, $b, 'B Ürünü', 50, $child);
        $split = $app->container->get('vendor.split');
        $vosOf = function (int $orderId) use ($db): array {
            $out = [];
            foreach ($db->all('SELECT id, vendor_id FROM vendor_orders WHERE order_id = ?', [$orderId]) as $vo) {
                $out[(int) $vo['vendor_id']] = (int) $vo['id'];
            }
            return $out;
        };
        $o1 = $this->order($app, [$pa, $pb]);
        $v1 = $vosOf((int) $o1['id']);
        $split->setStatus($v1[$a], 'shipped', ['tracking_number' => 'K1']);
        $split->setStatus($v1[$a], 'delivered');
        // B geç kargolar: son kargolama saati geçmişte
        $db->update('vendor_orders', ['ship_by' => date('Y-m-d H:i:s', time() - 3600)], ['id' => $v1[$b]]);
        $split->setStatus($v1[$b], 'shipped', ['tracking_number' => 'K2']);
        $o2 = $this->order($app, [$pb]);
        $v2 = $vosOf((int) $o2['id']);
        $split->setStatus($v2[$b], 'cancelled', ['by' => 'seller', 'reason' => 'Stok yok']);

        $rep = $app->container->get('vendor.reports');
        $m = $rep->marketplace('', '');
        $this->assertSame(2, (int) $m['totals']['packages'], 'iptal edilen paket ciroya girmez');
        $this->assertSame(1, $m['orders']);
        $this->assertSame(150.0, (float) $m['totals']['gmv']);
        $this->assertSame(1, $m['totals']['cancelled']);
        $this->assertSame(15.0, round((float) $m['totals']['commission'], 2), 'varsayılan %10 komisyon');
        $this->assertSame(10.0, $m['totals']['take_rate']);
        $this->assertSame(['Satıcı A', 'Satıcı B'], array_column($m['sellers'], 'name'));
        $this->assertSame(1, count($m['categories']), 'alt kategori ana kategoride toplanır');
        $this->assertSame($root, $m['categories'][0]['id']);
        $this->assertSame(2, $m['categories'][0]['qty']);

        $p = $rep->performance('', '');
        $byName = array_column($p['rows'], null, 'name');
        $this->assertSame(100.0, $byName['Satıcı A']['on_time_rate']);
        $this->assertSame(0.0, $byName['Satıcı B']['on_time_rate']);
        $this->assertSame([1, 1, 2], [$byName['Satıcı B']['late'], $byName['Satıcı B']['seller_cancel'], $byName['Satıcı B']['packages']]);
        $this->assertSame(50.0, $byName['Satıcı B']['cancel_rate']);

        $this->loginAsAdmin();
        $page = $this->request('GET', '/yonetim/pazaryeri-raporlari');
        $this->assertSame(200, $page->status);
        $this->assertContains('Satıcı B', $page->body);
        $perf = $this->request('GET', '/yonetim/pazaryeri-raporlari?rapor=performans');
        $this->assertContains('Dikkat', $perf->body, 'iptal oranı yüksek satıcı işaretlenir');
        $x = $this->request('GET', '/yonetim/pazaryeri-raporlari?indir=1');
        $this->assertSame('PK', substr($x->body, 0, 2));
        $this->assertContains('pazaryeri-geliri-', $x->headers['Content-Disposition']);
        $this->assertSame('PK', substr($this->request('GET', '/yonetim/pazaryeri-raporlari?rapor=performans&indir=1')->body, 0, 2));
    }

    public function testSellerSalesReportShowsOnlyOwnSales(): void
    {
        $app = $this->market();
        $app->settings()->set('vendor.two_factor', '0');
        $db = $app->db();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $b = $this->vendor($app, 'Satıcı B', '3333333333');
        $pa = $this->product($app, $a, 'Kendi Ürünüm', 100);
        $pb = $this->product($app, $b, 'Rakip Ürün', 70);
        $this->order($app, [$pa, $pb]);
        $s = $app->container->get('vendor.reports')->seller($a, '', '');
        $this->assertSame(100.0, (float) $s['totals']['gmv']);
        $this->assertSame(['Kendi Ürünüm'], array_column($s['products'], 'name'));
        $this->assertSame(30, count($s['days']));
        $this->assertSame(1, array_sum(array_column($s['days'], 'packages')));
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        $page = $this->request('GET', '/satici-paneli/raporlar');
        $this->assertSame(200, $page->status);
        $this->assertContains('Kendi Ürünüm', $page->body);
        $this->assertNotContains('Rakip Ürün', $page->body);
        $x = $this->request('GET', '/satici-paneli/raporlar?indir=1');
        $this->assertSame('PK', substr($x->body, 0, 2));
        $this->assertContains('Kendi Ürünüm', $this->unzipSheet($x->body));
        $this->assertNotContains('Rakip', $this->unzipSheet($x->body));
    }

    private function unzipSheet(string $body): string
    {
        $p = tempnam(sys_get_temp_dir(), 'rp');
        file_put_contents($p, $body);
        $z = new \ZipArchive();
        $z->open($p);
        $out = '';
        for ($i = 0; $i < $z->numFiles; $i++) {
            $out .= (string) $z->getFromIndex($i);
        }
        $z->close();
        return $out;
    }
}
