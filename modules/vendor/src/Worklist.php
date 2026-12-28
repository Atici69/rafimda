<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;

/**
 * Satıcının günlük iş listesi: kargolanacak paket, cevaplanacak soru, iade kararı, şikâyet yanıtı, biten stok,
 * süresi dolan belge ve eksik fatura tek listede, son tarihine göre sıralı.
 * Cezadan önce uyarı: kargo süresi dolmadan e-posta ve SMS hatırlatması; ilk gecikme puana yazılmaz, yalnızca uyarı gider.
 */
final class Worklist
{
    public function __construct(private App $app)
    {
    }

    /** @return list<array{kind: string, title: string, detail: string, url: string, due: ?string, overdue: bool, count: int}> */
    public function items(int $vendorId): array
    {
        $db = $this->app->db();
        $now = $db->now();
        $out = [];
        $add = function (string $kind, string $title, string $detail, string $url, ?string $due, int $count = 1) use (&$out, $now) {
            $out[] = ['kind' => $kind, 'title' => $title, 'detail' => $detail, 'url' => $url, 'due' => $due, 'overdue' => $due !== null && $due < $now, 'count' => $count];
        };
        foreach ($db->all("SELECT id, number, ship_by, items_total FROM vendor_orders WHERE vendor_id = ? AND status = 'processing' ORDER BY ship_by LIMIT 100", [$vendorId]) as $o) {
            $add('ship', 'Paketi kargoya verin: ' . $o['number'], money((float) $o['items_total']), '/satici-paneli/siparisler/' . $o['id'], $o['ship_by'] ? (string) $o['ship_by'] : null);
        }
        if ($db->tableExists('product_questions')) {
            foreach ($db->all("SELECT q.id, q.created_at, p.name FROM product_questions q LEFT JOIN products p ON p.id = q.product_id WHERE q.vendor_id = ? AND q.answered_at IS NULL
                AND q.status NOT IN ('hidden', 'reported') ORDER BY q.id LIMIT 50", [$vendorId]) as $q) {
                $add('question', 'Soruyu cevaplayın', (string) $q['name'], '/satici-paneli/sorular', date('Y-m-d H:i:s', strtotime((string) $q['created_at']) + 86400));
            }
        }
        $hours = Panel\ReturnsController::autoHours();
        foreach ($db->all("SELECT rr.id, rr.created_at, oi.name, rr.type FROM return_requests rr JOIN order_items oi ON oi.id = rr.order_item_id
            WHERE oi.vendor_id = ? AND rr.status = 'requested' ORDER BY rr.id LIMIT 50", [$vendorId]) as $rr) {
            $add('return', ($rr['type'] === 'exchange' ? 'Değişim' : 'İade') . ' talebine karar verin', (string) $rr['name'] . ' · süre dolunca talep kendiliğinden onaylanır',
                '/satici-paneli/iadeler', date('Y-m-d H:i:s', strtotime((string) $rr['created_at']) + $hours * 3600));
        }
        if ($db->tableExists('complaints')) {
            foreach ($db->all("SELECT c.id, c.number, c.seller_due_at FROM complaints c WHERE c.vendor_id = ? AND c.status = 'forwarded' ORDER BY c.seller_due_at LIMIT 20", [$vendorId]) as $c) {
                $add('complaint', 'Şikâyeti yanıtlayın: ' . $c['number'], 'Yanıt vermezseniz Rafımda ürünü yayından kaldırabilir', '/satici-paneli/sikayetler', $c['seller_due_at'] ? (string) $c['seller_due_at'] : null);
            }
        }
        $soon = date('Y-m-d', time() + 30 * 86400);
        foreach ($db->all('SELECT kind, expires_at FROM vendor_documents WHERE vendor_id = ? AND replaced = 0 AND expires_at IS NOT NULL AND expires_at <= ? ORDER BY expires_at', [$vendorId, $soon]) as $d) {
            $add('document', 'Belgeyi yenileyin: ' . (Vendors::DOCUMENTS[$d['kind']] ?? $d['kind']), 'Süresi geçince yeni ürün açılamaz', '/satici-paneli/belgeler', $d['expires_at'] . ' 23:59:59');
        }
        $missing = count($this->app->container->get('vendor.finance')->missingInvoices($vendorId, 100));
        if ($missing) {
            $add('invoice', 'Faturaları yükleyin', $missing . ' kargolanan paketin faturası eksik', '/satici-paneli/siparisler?fatura=eksik', null, $missing);
        }
        $out_ = (int) $db->value('SELECT COUNT(*) FROM products WHERE vendor_id = ? AND active = 1 AND vendor_archived = 0 AND track_stock = 1 AND stock <= 0', [$vendorId]);
        if ($out_) {
            $add('stock', 'Stok girin', $out_ . ' yayındaki ürünün stoğu bitti; satışta görünmüyor', '/satici-paneli/urunler?durum=stoksuz', null, $out_);
        }
        usort($out, fn($a, $b) => [$a['due'] === null, $a['due'] ?? ''] <=> [$b['due'] === null, $b['due'] ?? '']);
        return $out;
    }

    /** "3 saat kaldı", "2 gün kaldı", "süresi 5 saat önce geçti" */
    public static function left(?string $due, ?int $now = null): string
    {
        if ($due === null) {
            return '';
        }
        $s = strtotime($due) - ($now ?? time());
        $abs = abs($s);
        $txt = $abs < 3600 ? max(1, (int) floor($abs / 60)) . ' dakika' : ($abs < 172800 ? (int) floor($abs / 3600) . ' saat' : (int) floor($abs / 86400) . ' gün');
        return $s >= 0 ? $txt . ' kaldı' : 'süresi ' . $txt . ' önce geçti';
    }

    /** Saatlik: kargo süresi yaklaşan paketlere bir kez hatırlatma; süresi geçenlere bir kez uyarı (satıcının ilk gecikmesi puana yazılmaz). */
    public function remind(?int $now = null): array
    {
        $db = $this->app->db();
        $now ??= time();
        $nowS = date('Y-m-d H:i:s', $now);
        $hours = max(1, (int) (setting('vendor.ship_reminder_hours') ?: 6));
        $mail = $this->app->container->get('vendor.mail');
        $sent = ['reminded' => 0, 'late' => 0];
        foreach ($db->all("SELECT vo.id, vo.number, vo.ship_by, v.email, v.phone, v.name FROM vendor_orders vo JOIN vendors v ON v.id = vo.vendor_id
            WHERE vo.status = 'processing' AND v.is_platform = 0 AND vo.ship_reminded_at IS NULL AND vo.ship_by IS NOT NULL AND vo.ship_by > ? AND vo.ship_by <= ? LIMIT 500",
            [$nowS, date('Y-m-d H:i:s', $now + $hours * 3600)]) as $o) {
            $left = self::left((string) $o['ship_by'], $now);
            $mail->send((string) $o['email'], 'Kargo süresi yaklaşıyor: ' . $o['number'], 'ship-reminder', ['o' => $o, 'left' => $left]);
            $this->sms((string) $o['phone'], 'Rafımda: ' . $o['number'] . ' numaralı paketin kargoya verilmesi için ' . $left . '. Gecikme mağaza puanınızı düşürür.');
            $db->update('vendor_orders', ['ship_reminded_at' => $nowS], ['id' => $o['id']]);
            $sent['reminded']++;
        }
        $grace = (string) (setting('vendor.first_late_grace') ?? '1') !== '0';
        foreach ($db->all("SELECT vo.id, vo.number, vo.ship_by, vo.vendor_id, v.email, v.phone, v.name, v.late_grace_used FROM vendor_orders vo JOIN vendors v ON v.id = vo.vendor_id
            WHERE vo.status = 'processing' AND v.is_platform = 0 AND vo.late_notified_at IS NULL AND vo.ship_by IS NOT NULL AND vo.ship_by < ? ORDER BY vo.ship_by LIMIT 500", [$nowS]) as $o) {
            $first = $grace && !(int) $o['late_grace_used'];
            if ($first) {
                $db->update('vendors', ['late_grace_used' => 1], ['id' => $o['vendor_id']]);
                $db->update('vendor_orders', ['late_excused' => 1], ['id' => $o['id']]);
                $this->app->container->get('vendor.compliance')->record((int) $o['vendor_id'], 'vendor', 'warning', 'İlk gecikme: ' . $o['number'] . ' (puana yazılmadı)', 0, 'vo:' . $o['id'], 0);
            }
            $mail->send((string) $o['email'], ($first ? 'Uyarı: ' : '') . 'Kargo süresi geçti: ' . $o['number'], 'ship-late', ['o' => $o, 'first' => $first]);
            $this->sms((string) $o['phone'], 'Rafımda: ' . $o['number'] . ' numaralı paketin kargo süresi geçti. Lütfen bugün kargoya verin.' . ($first ? ' Bu ilk gecikmeniz puanınıza yazılmadı.' : ''));
            $db->update('vendor_orders', ['late_notified_at' => $nowS], ['id' => $o['id']]);
            $sent['late']++;
        }
        return $sent;
    }

    private function sms(string $phone, string $text): void
    {
        if ($phone !== '' && (string) (setting('vendor.ship_reminder_sms') ?? '1') !== '0') {
            $this->app->events()->filter('vendor.sms_send', null, ['phone' => $phone, 'text' => $text]);
        }
    }
}
