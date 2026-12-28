<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

use Sp\Modules\Vendor\Worklist;
use Sp\Tests\Support\MarketHelpers;

/** Satıcının günlük iş listesi, kargo süresi dolmadan hatırlatma ve ilk gecikmede puan yerine uyarı. */
final class SellerWorklistTest extends TestCase
{
    use MarketHelpers;

    public function testLeftText(): void
    {
        $now = strtotime('2026-12-28 12:00:00');
        $this->assertSame('3 saat kaldı', Worklist::left('2026-12-28 15:00:00', $now));
        $this->assertSame('45 dakika kaldı', Worklist::left('2026-12-28 12:45:00', $now));
        $this->assertSame('3 gün kaldı', Worklist::left('2026-12-31 12:00:00', $now));
        $this->assertSame('süresi 2 saat önce geçti', Worklist::left('2026-12-28 10:00:00', $now));
        $this->assertSame('', Worklist::left(null, $now));
    }

    public function testWorklistCollectsTasksSortedByDeadline(): void
    {
        $app = $this->market();
        $app->settings()->set('vendor.two_factor', '0');
        $db = $app->db();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $b = $this->vendor($app, 'Satıcı B', '3333333333');
        $pa = $this->product($app, $a, 'A Ürünü', 100);
        $this->product($app, $b, 'B Ürünü', 50);
        $this->order($app, [$pa]);
        $db->update('products', ['stock' => 0], ['id' => $this->product($app, $a, 'Biten Ürün', 10)]);
        $doc = (int) $db->value("SELECT id FROM vendor_documents WHERE vendor_id = ? AND kind = 'tax_plate'", [$a]);
        $db->update('vendor_documents', ['expires_at' => date('Y-m-d', time() + 5 * 86400)], ['id' => $doc]);
        $items = $app->container->get('vendor.worklist')->items($a);
        $kinds = array_column($items, 'kind');
        $this->assertSame('ship', $kinds[0], 'en yakın son tarih önce');
        $this->assertTrue(in_array('document', $kinds, true));
        $this->assertSame('stock', end($kinds), 'tarihsiz işler sonda');
        $this->assertSame([], array_column($app->container->get('vendor.worklist')->items($b), 'kind'), 'başka satıcının işi görünmez');
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        $dash = $this->request('GET', '/satici-paneli');
        $this->assertContains('Yapılacaklar', $dash->body);
        $this->assertContains('Paketi kargoya verin', $dash->body);
        $this->assertContains('Belgeyi yenileyin', $dash->body);
    }

    public function testReminderBeforeDeadlineAndFirstLateIsExcused(): void
    {
        $app = $this->market();
        $db = $app->db();
        $sms = [];
        $app->events()->on('vendor.sms_send', function ($res, array $m) use (&$sms) {
            $sms[] = $m;
            return true;
        });
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $pa = $this->product($app, $a, 'A Ürünü', 100);
        $o1 = $this->order($app, [$pa]);
        $vo1 = (int) $db->value('SELECT id FROM vendor_orders WHERE order_id = ?', [$o1['id']]);
        $db->update('vendor_orders', ['ship_by' => date('Y-m-d H:i:s', time() + 3 * 3600)], ['id' => $vo1]);
        $w = $app->container->get('vendor.worklist');
        $this->assertSame(['reminded' => 1, 'late' => 0], $w->remind());
        $this->assertSame(['reminded' => 0, 'late' => 0], $w->remind(), 'hatırlatma bir kez');
        $this->assertContains('Kargo süresi yaklaşıyor', implode(' / ', array_column($app->mailer()->sent, 'subject')));
        $this->assertSame(1, count($sms));
        $this->assertContains('saat kaldı', $sms[0]['text']);
        $this->assertSame('0532 111 22 33', $sms[0]['phone']);

        // süre geçti: ilk gecikme puana yazılmaz
        $db->update('vendor_orders', ['ship_by' => date('Y-m-d H:i:s', time() - 3600)], ['id' => $vo1]);
        $this->assertSame(['reminded' => 0, 'late' => 1], $w->remind());
        $this->assertSame(1, (int) $db->value('SELECT late_excused FROM vendor_orders WHERE id = ?', [$vo1]));
        $this->assertContains('Uyarı: Kargo süresi geçti', implode(' / ', array_column($app->mailer()->sent, 'subject')));
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM vendor_decisions WHERE vendor_id = ? AND decision = 'warning'", [$a]));
        $this->assertSame(['reminded' => 0, 'late' => 0], $w->remind(), 'gecikme uyarısı bir kez');

        // ikinci gecikme puana yazılır
        $o2 = $this->order($app, [$pa]);
        $vo2 = (int) $db->value('SELECT id FROM vendor_orders WHERE order_id = ?', [$o2['id']]);
        $db->update('vendor_orders', ['ship_by' => date('Y-m-d H:i:s', time() - 60), 'ship_reminded_at' => $db->now()], ['id' => $vo2]);
        $w->remind();
        $this->assertSame(0, (int) $db->value('SELECT late_excused FROM vendor_orders WHERE id = ?', [$vo2]));
        $split = $app->container->get('vendor.split');
        $split->setStatus($vo1, 'shipped', ['tracking_number' => 'K1']);
        $split->setStatus($vo2, 'shipped', ['tracking_number' => 'K2']);
        $p = $app->container->get('vendor.reports')->performance('', '', $a)['rows'][0];
        $this->assertSame([0.0, 1], [$p['on_time_rate'], $p['late']], 'ilk gecikme hesaba katılmaz, ikincisi katılır');
    }

    public function testFirstLateGraceCanBeTurnedOff(): void
    {
        $app = $this->market();
        $app->settings()->set('vendor.first_late_grace', '0');
        $app->settings()->set('vendor.ship_reminder_sms', '0');
        $db = $app->db();
        $sms = 0;
        $app->events()->on('vendor.sms_send', function () use (&$sms) {
            $sms++;
            return true;
        });
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $o = $this->order($app, [$this->product($app, $a, 'A Ürünü', 100)]);
        $db->update('vendor_orders', ['ship_by' => date('Y-m-d H:i:s', time() - 60)], ['order_id' => $o['id']]);
        $app->container->get('vendor.worklist')->remind();
        $this->assertSame(0, (int) $db->value('SELECT late_excused FROM vendor_orders WHERE order_id = ?', [$o['id']]));
        $this->assertSame(0, $sms, 'SMS kapalı');
    }
}
