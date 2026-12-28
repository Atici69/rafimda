<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;

/**
 * Satıcı puanı (0-10), son 90 günün paketlerinden her gün hesaplanır. Kurallar mağaza sayfasında ve
 * "Sıralama kuralları" sayfasında yazılıdır:
 *  - zamanında kargo (%35): son kargo tarihinden önce kargoya verilen paketlerin oranı
 *  - satıcı iptali (%25): satıcının iptal ettiği paket ya da ürünlerin oranı; %10 ve üstü bu kalemde 0 puan
 *  - soru cevaplama (%15): 24 saat içinde cevaplanan soruların oranı (en az 3 soru varsa)
 *  - müşteri puanı (%25): yayındaki satıcı değerlendirmelerinin ortalaması (en az 3 değerlendirme varsa)
 * En az 5 paketi olmayan satıcının puanı yoktur ("Yeni satıcı"). Eksik kalemler hesaba katılmaz, ağırlıklar yeniden dağıtılır.
 */
final class Scores
{
    public const WEIGHTS = ['on_time' => 0.35, 'cancel' => 0.25, 'questions' => 0.15, 'rating' => 0.25];
    public const LABELS = ['on_time' => 'Zamanında kargo', 'cancel' => 'Satıcı iptali', 'questions' => '24 saatte soru cevaplama', 'rating' => 'Müşteri puanı'];
    public const MIN_PACKAGES = 5;
    public const DAYS = 90;

    public function __construct(private App $app)
    {
    }

    /** @return array{score: ?float, packages: int, parts: array<string, array{value: string, points: float}>} */
    public function compute(int $vendorId, ?int $now = null): array
    {
        $db = $this->app->db();
        $now ??= time();
        $since = date('Y-m-d H:i:s', $now - self::DAYS * 86400);
        $nowS = date('Y-m-d H:i:s', $now);
        $rows = $db->all("SELECT id, status, ship_by, shipped_at, cancelled_by, late_excused FROM vendor_orders WHERE vendor_id = ? AND created_at >= ? AND status <> 'pending'", [$vendorId, $since]);
        $packages = count($rows);
        $parts = [];
        if ($packages >= self::MIN_PACKAGES) {
            $ok = $due = 0;
            foreach ($rows as $r) {
                if (!$r['ship_by'] || !empty($r['late_excused']) || (in_array($r['status'], ['cancelled', 'refunded'], true) && $r['cancelled_by'] !== 'seller' && !$r['shipped_at'])) {
                    continue;   // müşterinin ya da Rafımda'nın iptal ettiği paket satıcıya yazılmaz
                }
                if ($r['shipped_at']) {
                    $due++;
                    $ok += $r['shipped_at'] <= $r['ship_by'] ? 1 : 0;
                } elseif ($r['ship_by'] < $nowS) {
                    $due++;     // süresi geçmiş, hâlâ kargoda değil ya da satıcı iptal etti
                }
            }
            if ($due > 0) {
                $parts['on_time'] = ['value' => '%' . round(100 * $ok / $due), 'points' => $ok / $due];
            }
            $ids = array_column($rows, 'id');
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $cancelled = (int) $db->value("SELECT COUNT(*) FROM vendor_orders WHERE id IN ($marks) AND cancelled_by = 'seller'", $ids)
                + (int) $db->value("SELECT COUNT(DISTINCT oi.order_id) FROM order_items oi JOIN vendor_orders vo ON vo.order_id = oi.order_id AND vo.vendor_id = oi.vendor_id
                    WHERE vo.id IN ($marks) AND oi.cancelled_by = 'seller' AND vo.cancelled_by <> 'seller'", $ids);
            $rate = $cancelled / $packages;
            $parts['cancel'] = ['value' => '%' . round(100 * $rate, 1), 'points' => max(0.0, 1 - $rate * 10)];
        }
        // soru başına 24 saat: en az bir gün önce sorulmuş sorular sayılır
        $qs = !$db->tableExists('product_questions') ? [] : $db->all("SELECT created_at, answered_at FROM product_questions WHERE vendor_id = ? AND created_at >= ? AND created_at <= ? AND status NOT IN ('hidden', 'reported')",
            [$vendorId, $since, date('Y-m-d H:i:s', $now - 86400)]);
        if (count($qs) >= 3) {
            $fast = 0;
            foreach ($qs as $row) {
                $fast += $row['answered_at'] && strtotime((string) $row['answered_at']) - strtotime((string) $row['created_at']) <= 86400 ? 1 : 0;
            }
            $parts['questions'] = ['value' => '%' . round(100 * $fast / count($qs)), 'points' => $fast / count($qs)];
        }
        $rv = $this->app->container->get('vendor.reviews')->summary($vendorId);
        if ($rv['count'] >= 3) {
            $parts['rating'] = ['value' => str_replace('.', ',', (string) $rv['avg']) . ' / 5', 'points' => ($rv['avg'] - 1) / 4];
        }
        $score = null;
        if (isset($parts['on_time']) || isset($parts['cancel'])) {
            $w = $sum = 0.0;
            foreach ($parts as $k => $p) {
                $w += self::WEIGHTS[$k];
                $sum += self::WEIGHTS[$k] * $p['points'];
            }
            $score = round(10 * $sum / $w, 1);
        }
        return ['score' => $score, 'packages' => $packages, 'parts' => $parts];
    }

    public function refresh(int $vendorId): ?float
    {
        $c = $this->compute($vendorId);
        $db = $this->app->db();
        $db->update('vendors', ['score' => $c['score'], 'score_data' => json_encode($c, JSON_UNESCAPED_UNICODE), 'score_updated_at' => $db->now()], ['id' => $vendorId]);
        return $c['score'];
    }

    public function refreshAll(): int
    {
        $n = 0;
        foreach (array_column($this->app->db()->all("SELECT id FROM vendors WHERE status = 'approved' AND is_platform = 0"), 'id') as $id) {
            $this->refresh((int) $id);
            $n++;
        }
        return $n;
    }

    public static function format(?float $score): string
    {
        return $score === null ? 'Yeni satıcı' : str_replace('.', ',', number_format($score, 1));
    }
}
