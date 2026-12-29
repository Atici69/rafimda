<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;
use Sp\Core\Support\Activity;

/**
 * Satıcı cüzdanı. Kayıtlar yalnızca eklenir (değiştirilmez, silinmez); bakiye kayıtların toplamıdır.
 *
 * - Paket teslim edilince: satış (+), müşterinin ödediği kargo (+), komisyon (−), Rafımda anlaşmalı kargo bedeli (−).
 *   Bu kayıtlar teslimden {bekleme süresi} gün sonra ödenebilir olur (varsayılan 15 gün).
 * - Teslimden sonra iade/iptal: ters kayıtlar hemen düşer (kargo bedeli satıcıda kalır).
 * - Ödeme: yönetim, ödenebilir bakiyeden ödeme yapınca (−) kayıt düşer.
 *
 * Ödeme kuruluşundan bağımsızdır; ileride iyzico/PayTR pazaryeri (bölünmüş ödeme) çözümüne geçilirse
 * alt sipariş ve defter aynı kalır, yalnızca ödeme adımı değişir.
 */
final class Ledger
{
    public const TYPES = [
        'sale' => 'Satış', 'shipping_income' => 'Kargo ücreti (müşteriden)', 'commission' => 'Komisyon', 'cargo' => 'Kargo bedeli',
        'refund' => 'İade', 'commission_reversal' => 'Komisyon iadesi', 'shipping_reversal' => 'Kargo ücreti iadesi', 'payout' => 'Ödeme', 'adjustment' => 'Düzeltme', 'invite_reward' => 'Davet payı', 'showcase' => 'Ana sayfa vitrini', 'showcase_refund' => 'Ana sayfa vitrini iadesi',
    ];

    public function __construct(private App $app)
    {
    }

    public static function holdDays(): int
    {
        return max(0, (int) (setting('vendor.payout_hold_days', '15') ?: 15));
    }

    /** Kaydı bir kez yaz (aynı ref ikinci kez yazılmaz). */
    private function add(int $vendorId, string $type, float $amount, string $ref, ?string $availableAt, array $extra = []): bool
    {
        $amount = round($amount, 2);
        if (abs($amount) < 0.005) {
            return false;
        }
        $db = $this->app->db();
        if ($db->value('SELECT id FROM vendor_ledger WHERE ref = ?', [$ref])) {
            return false;
        }
        $db->insert('vendor_ledger', [
            'vendor_id' => $vendorId, 'vendor_order_id' => (int) ($extra['vendor_order_id'] ?? 0), 'order_id' => (int) ($extra['order_id'] ?? 0),
            'type' => $type, 'amount' => $amount, 'available_at' => $availableAt, 'payout_id' => (int) ($extra['payout_id'] ?? 0), 'ref' => $ref,
            'note' => mb_substr((string) ($extra['note'] ?? ''), 0, 255), 'created_by' => (int) ($extra['created_by'] ?? 0), 'created_at' => $db->now(),
        ]);
        return true;
    }

    /** Teslim edilen paketin hakedişini yaz. @param array<string, mixed> $vo */
    public function credit(array $vo): void
    {
        if (!empty($vo['is_platform'])) {
            return;
        }
        $at = $vo['payout_available_at'] ?: date('Y-m-d H:i:s', time() + self::holdDays() * 86400);
        $x = ['vendor_order_id' => (int) $vo['id'], 'order_id' => (int) $vo['order_id'], 'note' => (string) $vo['number']];
        $v = (int) $vo['vendor_id'];
        $id = (int) $vo['id'];
        $this->add($v, 'sale', (float) $vo['items_total'], "vo:$id:sale", $at, $x);
        $this->add($v, 'shipping_income', (float) $vo['shipping_total'], "vo:$id:ship", $at, $x);
        $this->add($v, 'commission', -(float) $vo['commission_total'], "vo:$id:comm", $at, $x);
        $this->add($v, 'cargo', -(float) $vo['cargo_cost'], "vo:$id:cargo", $at, $x);
        // davet payı: davet eden satıcıya bu paketin ürün tutarının yüzdesi (Rafımda'nın komisyonundan, ilk dönem için)
        $vendor = $this->app->container->get('vendors')->find($v);
        $share = $vendor ? Invites::inviterShare($vendor) : null;
        $inviter = $share !== null ? $this->app->container->get('vendors')->find((int) $vendor['invited_by']) : null;
        if ($inviter && !$inviter['is_platform']) {
            $amount = round((float) $vo['items_total'] * $share / 100, 2);
            $this->add((int) $inviter['id'], 'invite_reward', $amount, "inv:vo:$id", $at, ['vendor_order_id' => $id, 'order_id' => (int) $vo['order_id'],
                'note' => sprintf('Davet payı %%%s · %s · %s', rtrim(rtrim(number_format($share, 2, ',', ''), '0'), ','), mb_substr((string) $vendor['name'], 0, 100), $vo['number'])]);
        }
    }

    /** Davet payını iade oranında geri al. */
    private function reverseInviteShare(int $voId, float $ratio, string $ref, int $userId): void
    {
        $db = $this->app->db();
        $row = $db->first('SELECT * FROM vendor_ledger WHERE ref = ?', ["inv:vo:$voId"]);
        if (!$row || $ratio <= 0) {
            return;
        }
        $this->add((int) $row['vendor_id'], 'invite_reward', -round((float) $row['amount'] * min(1.0, $ratio), 2), $ref, $db->now(),
            ['vendor_order_id' => $voId, 'order_id' => (int) $row['order_id'], 'note' => 'Davet payı iadesi', 'created_by' => $userId]);
    }

    /** Teslimden sonra paketin tamamı iade/iptal edildi: kalan tutarlar ters kayıtla düşer. @param array<string, mixed> $vo */
    public function reverse(array $vo, int $userId = 0): void
    {
        if (!empty($vo['is_platform'])) {
            return;
        }
        $db = $this->app->db();
        $id = (int) $vo['id'];
        if (!$db->value('SELECT id FROM vendor_ledger WHERE ref = ?', ["vo:$id:sale"])) {
            return;   // hakediş hiç yazılmamış (teslim öncesi iptal): düşülecek bir şey yok
        }
        // daha önce tek tek iade edilen ürünler tekrar düşülmez
        $done = $db->first("SELECT COALESCE(SUM(CASE WHEN type = 'refund' THEN amount ELSE 0 END), 0) AS r,
            COALESCE(SUM(CASE WHEN type = 'commission_reversal' THEN amount ELSE 0 END), 0) AS c FROM vendor_ledger WHERE vendor_order_id = ? AND ref LIKE 'rr:%'", [$id]);
        $x = ['vendor_order_id' => $id, 'order_id' => (int) $vo['order_id'], 'note' => $vo['number'] . ' iade', 'created_by' => $userId];
        $now = $db->now();
        $v = (int) $vo['vendor_id'];
        $this->add($v, 'refund', -((float) $vo['items_total'] + (float) $done['r']), "vo:$id:refund", $now, $x);
        $this->add($v, 'commission_reversal', (float) $vo['commission_total'] - (float) $done['c'], "vo:$id:commrev", $now, $x);
        $this->add($v, 'shipping_reversal', -(float) $vo['shipping_total'], "vo:$id:shiprev", $now, $x);
        $items = (float) $vo['items_total'];
        $this->reverseInviteShare($id, $items > 0 ? ($items + (float) $done['r']) / $items : 0.0, "inv:vo:$id:rev", $userId);
    }

    /** Teslim edilmiş paketten tek ürün iadesi (iade talebi "iade edildi" olunca). */
    public function refundItem(int $returnId, int $orderItemId, int $qty, int $userId = 0): void
    {
        $db = $this->app->db();
        $it = $db->first('SELECT * FROM order_items WHERE id = ?', [$orderItemId]);
        if (!$it || !(int) $it['vendor_order_id']) {
            return;
        }
        $vo = $this->app->container->get('vendor.split')->find((int) $it['vendor_order_id']);
        if (!$vo || $vo['is_platform'] || !$db->value('SELECT id FROM vendor_ledger WHERE ref = ?', ['vo:' . $vo['id'] . ':sale'])
            || $db->value('SELECT id FROM vendor_ledger WHERE ref = ?', ['vo:' . $vo['id'] . ':refund'])) {
            return;
        }
        $qty = max(1, min((int) $it['qty'], $qty));
        $share = $qty / max(1, (int) $it['qty']);
        $x = ['vendor_order_id' => (int) $vo['id'], 'order_id' => (int) $vo['order_id'], 'note' => $vo['number'] . ' · ' . mb_substr((string) $it['name'], 0, 120) . " ×$qty iade", 'created_by' => $userId];
        $now = $db->now();
        $this->add((int) $vo['vendor_id'], 'refund', -round((float) $it['line_total'] * $share, 2), "rr:$returnId:refund", $now, $x);
        $this->add((int) $vo['vendor_id'], 'commission_reversal', round((float) $it['commission_amount'] * $share, 2), "rr:$returnId:commrev", $now, $x);
        if ((float) $vo['items_total'] > 0) {
            $this->reverseInviteShare((int) $vo['id'], (float) $it['line_total'] * $share / (float) $vo['items_total'], "inv:rr:$returnId", $userId);
        }
    }

    /** @return array{available: float, pending: float, total: float, open: float} */
    public function balance(int $vendorId): array
    {
        $db = $this->app->db();
        $now = $db->now();
        $r = $db->first('SELECT COALESCE(SUM(CASE WHEN available_at <= ? THEN amount ELSE 0 END), 0) AS a,
            COALESCE(SUM(CASE WHEN available_at > ? THEN amount ELSE 0 END), 0) AS p, COALESCE(SUM(amount), 0) AS t FROM vendor_ledger WHERE vendor_id = ?', [$now, $now, $vendorId]);
        // teslim edilmemiş (hazırlanan / kargodaki) paketlerin tahmini hakedişi, bilgi amaçlı
        $open = (float) $db->value("SELECT COALESCE(SUM(net_total), 0) FROM vendor_orders WHERE vendor_id = ? AND status IN ('processing','shipped')", [$vendorId]);
        return ['available' => round((float) $r['a'], 2), 'pending' => round((float) $r['p'], 2), 'total' => round((float) $r['t'], 2), 'open' => round($open, 2)];
    }

    /** @return list<array<string, mixed>> ödenebilir bakiyesi olan satıcılar */
    public function payable(): array
    {
        $db = $this->app->db();
        return $db->all("SELECT v.id, v.name, v.legal_name, v.iban, v.iban_holder, v.status, SUM(l.amount) AS available FROM vendor_ledger l JOIN vendors v ON v.id = l.vendor_id
            WHERE l.available_at <= ? AND v.is_platform = 0 AND v.payout_hold = 0 GROUP BY v.id, v.name, v.legal_name, v.iban, v.iban_holder, v.status HAVING SUM(l.amount) > 0.004 ORDER BY v.name", [$db->now()]);
    }

    /** Satıcıya yapılan ödemeyi kaydet (banka havalesi yönetimce yapılır). */
    public function payout(int $vendorId, float $amount, string $reference, int $userId, string $note = ''): ?string
    {
        $amount = round($amount, 2);
        $v = $this->app->container->get('vendors')->find($vendorId);
        if (!$v || $v['is_platform']) {
            return 'Satıcı bulunamadı.';
        }
        if ($amount <= 0) {
            return 'Ödeme tutarını girin.';
        }
        if (!empty($v['payout_hold'])) {
            return 'Bu satıcının ödemeleri bekletiliyor: ' . $v['payout_hold_reason'] . '. Önce bekletmeyi kaldırın.';
        }
        $available = $this->balance($vendorId)['available'];
        if ($amount > $available + 0.001) {
            return 'Ödeme, ödenebilir bakiyeyi (' . money($available) . ') aşamaz.';
        }
        if (trim($reference) === '') {
            return 'Banka işlem ya da dekont numarasını yazın.';
        }
        $db = $this->app->db();
        $id = $db->transaction(function () use ($db, $v, $amount, $reference, $userId, $note) {
            $pid = $db->insert('vendor_payouts', ['vendor_id' => $v['id'], 'amount' => $amount, 'iban' => (string) $v['iban'], 'iban_holder' => (string) $v['iban_holder'],
                'reference' => mb_substr(trim($reference), 0, 120), 'note' => mb_substr($note, 0, 255), 'created_by' => $userId, 'created_at' => $db->now()]);
            $this->add((int) $v['id'], 'payout', -$amount, "po:$pid", $db->now(), ['payout_id' => $pid, 'note' => 'Ödeme · ' . mb_substr(trim($reference), 0, 100), 'created_by' => $userId]);
            return $pid;
        });
        Activity::log('vendor.payout', 'vendor', $vendorId, ['amount' => $amount, 'payout' => $id]);
        $this->app->container->get('vendor.mail')->send((string) $v['email'], 'Hakediş ödemeniz yapıldı: ' . money($amount), 'payout',
            ['v' => $v, 'amount' => $amount, 'reference' => $reference]);
        return null;
    }

    /** Hemen geçerli, tek seferlik kayıt (ör. ana sayfa vitrini ücreti ve iadesi). Aynı ref ikinci kez yazılmaz. */
    public function record(int $vendorId, string $type, float $amount, string $ref, string $note, int $userId = 0): bool
    {
        if (!isset(self::TYPES[$type])) {
            throw new \InvalidArgumentException("Bilinmeyen kayıt türü: $type");
        }
        return $this->add($vendorId, $type, $amount, $ref, $this->app->db()->now(), ['note' => $note, 'created_by' => $userId]);
    }

    /** Yönetimden elle düzeltme kaydı (ör. ceza, telafi). Hemen geçerli olur. */
    public function adjust(int $vendorId, float $amount, string $note, int $userId): ?string
    {
        if (abs($amount) < 0.01 || trim($note) === '') {
            return 'Tutar ve açıklama zorunlu.';
        }
        $this->add($vendorId, 'adjustment', $amount, 'adj:' . bin2hex(random_bytes(8)), $this->app->db()->now(), ['note' => $note, 'created_by' => $userId]);
        Activity::log('vendor.adjust', 'vendor', $vendorId, ['amount' => $amount, 'note' => $note]);
        return null;
    }
}
