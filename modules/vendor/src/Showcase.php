<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;
use Sp\Core\Support\Activity;

/**
 * Ücretli vitrin. Satıcı sabit ücretli bir paket alır (yönetimde düzenlenir), paket süresince bütün ürünleri ana sayfadaki
 * tek bir "Öne çıkan mağaza ürünleri" bandında (home) ya da seçtiği kategorinin liste sayfasındaki "Sponsorlu ürünler"
 * bandında (category; alt kategorileri de kapsar) "Sponsorlu" etiketiyle sırayla gösterilir. Kategori paketinin fiyatı,
 * paket fiyatı × kategori çarpanıdır (çarpanı olmayan kategori üst kategorininkini kullanır, hiçbiri yoksa 1):
 *
 * - Bant her açılışta sıradaki ürünleri gösterir; süre içinde satıcının bütün ürünleri döner, sayfa hep aynı görünmez.
 * - Birden çok satıcı varsa bant satıcılar arasında sırayla, eşit paylaşılır. Aynı anda gösterilen satıcı sayısı
 *   sınırlıdır (vendor.showcase_max_active); sıra doluysa kampanya ilk boşalan zamana planlanır.
 * - Diğer bölümler (çok satanlar, yeni gelenler, kategori vitrinleri) organik kalır. İsteğe bağlı olarak organik
 *   vitrinlerde her 6 kartta en çok 1 sponsorlu kart gösterilebilir (vendor.showcase_mix, varsayılan kapalı).
 * - Etkin kampanya yoksa bant görünmez.
 *
 * Ödeme: satıcı bakiyesinden (kayıt hemen düşer, ret ya da iptalde iade edilir) ya da havale/EFT (yönetim ödemeyi
 * aldığını işaretleyince başlar). Gösterim, tıklama ve vitrinden gelen sipariş kampanya başına sayılır.
 */
final class Showcase
{
    public const STATUSES = [
        'awaiting_payment' => 'Ödeme bekleniyor', 'pending' => 'Onay bekliyor', 'approved' => 'Onaylandı',
        'ended' => 'Süresi doldu', 'cancelled' => 'İptal edildi', 'rejected' => 'Reddedildi',
    ];
    public const PAY = ['balance' => 'Satıcı bakiyesinden', 'bank' => 'Havale / EFT'];
    public const PLACES = ['home' => 'Ana sayfa', 'category' => 'Kategori'];
    private const SESSION = 'showcase_clicks';
    private const ATTRIBUTION_DAYS = 7;

    public function __construct(private App $app)
    {
    }

    public static function enabled(): bool
    {
        return (string) setting('vendor.showcase', '1') !== '0';
    }

    /** Aynı anda gösterilen en çok satıcı: ana sayfada toplam, kategoride her kategori için. */
    public static function maxActive(string $placement = 'home'): int
    {
        return $placement === 'category'
            ? max(1, (int) (setting('vendor.showcase_category_max', '5') ?: 5))
            : max(1, (int) (setting('vendor.showcase_max_active', '10') ?: 10));
    }

    /** @return list<array<string, mixed>> */
    public function packages(string $placement = '', bool $activeOnly = true): array
    {
        $where = [];
        $vars = [];
        if ($placement !== '') {
            $where[] = 'placement = ?';
            $vars[] = $placement;
        }
        if ($activeOnly) {
            $where[] = 'active = 1';
        }
        return $this->app->db()->all('SELECT * FROM showcase_packages' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY placement = \'home\' DESC, sort, days, id', $vars);
    }

    /** Kategorinin fiyat çarpanı: kendisinde yoksa en yakın üst kategorininki, hiçbirinde yoksa 1. */
    public function multiplier(int $categoryId): float
    {
        $rates = [];
        foreach ($this->app->db()->all('SELECT category_id, multiplier FROM showcase_category_rates') as $r) {
            $rates[(int) $r['category_id']] = (float) $r['multiplier'];
        }
        foreach (array_reverse($this->app->container->get('catalog')->categoryPath($categoryId)) as $c) {
            if (isset($rates[(int) $c['id']])) {
                return $rates[(int) $c['id']];
            }
        }
        return 1.0;
    }

    /** Paketin bu yer için fiyatı. @param array<string, mixed> $pk */
    public function priceFor(array $pk, int $categoryId = 0): float
    {
        return $pk['placement'] === 'category' ? round((float) $pk['price'] * $this->multiplier($categoryId), 2) : round((float) $pk['price'], 2);
    }

    /** @return array<string, mixed>|null */
    public function find(int $id, int $vendorId = 0): ?array
    {
        $c = $this->app->db()->first('SELECT c.*, v.name AS vendor_name, v.email AS vendor_email, v.slug AS vendor_slug FROM showcase_campaigns c JOIN vendors v ON v.id = c.vendor_id WHERE c.id = ?', [$id]);
        return $c && (!$vendorId || (int) $c['vendor_id'] === $vendorId) ? $c : null;
    }

    /** @return list<array<string, mixed>> */
    public function forVendor(int $vendorId): array
    {
        return $this->app->db()->all('SELECT * FROM showcase_campaigns WHERE vendor_id = ? ORDER BY id DESC LIMIT 100', [$vendorId]);
    }

    /** Satıcının yayındaki (onaylı, stokta) ürün sayısı; kategori verilirse o kategoride (alt kategorileriyle). */
    public function liveProducts(int $vendorId, int $categoryId = 0): int
    {
        return (int) $this->app->container->get('catalog')->query(['vendor' => $vendorId, 'in_stock' => true] + ($categoryId ? ['category' => $categoryId] : []), 1, 1)['total'];
    }

    /** Kampanyanın gösterildiği yer, ör. "Ana sayfa" ya da "Kategori: Kahve Makinesi". @param array<string, mixed> $c */
    public function placeLabel(array $c): string
    {
        if (($c['placement'] ?? 'home') !== 'category') {
            return 'Ana sayfa';
        }
        $cat = $this->app->container->get('catalog')->categories()[(int) $c['category_id']] ?? null;
        return 'Kategori: ' . ($cat ? $cat['name'] : '#' . (int) $c['category_id']);
    }

    /** Satıcı paket alır. @return string|null hata */
    public function purchase(int $vendorId, int $packageId, string $pay, int $userId = 0, int $categoryId = 0): ?string
    {
        if (!self::enabled()) {
            return 'Ana sayfa vitrini şu an satışa kapalı.';
        }
        $db = $this->app->db();
        $v = $this->app->container->get('vendors')->find($vendorId);
        if (!$v || $v['status'] !== 'approved' || !empty($v['is_platform'])) {
            return 'Ana sayfa vitrini yalnızca onaylı satıcı mağazalarına açıktır.';
        }
        $pk = $db->first('SELECT * FROM showcase_packages WHERE id = ? AND active = 1', [$packageId]);
        if (!$pk) {
            return 'Bir paket seçin.';
        }
        if (!isset(self::PAY[$pay])) {
            return 'Ödeme şeklini seçin.';
        }
        $placement = (string) $pk['placement'];
        if ($placement === 'category') {
            $cat = $this->app->container->get('catalog')->categories()[$categoryId] ?? null;
            if (!$cat || !$cat['active']) {
                return 'Sponsorluk için bir kategori seçin.';
            }
        } else {
            $categoryId = 0;
        }
        if ($this->liveProducts($vendorId, $categoryId) < 1) {
            return $categoryId ? 'Bu kategoride yayında ve stokta ürününüz yok. Önce bu kategoriye ürün ekleyin.' : 'Vitrinde gösterilecek, yayında ve stokta ürününüz yok. Önce ürün ekleyin.';
        }
        $open = $db->value("SELECT id FROM showcase_campaigns WHERE vendor_id = ? AND placement = ? AND category_id = ? AND (status IN ('awaiting_payment','pending') OR (status = 'approved' AND ends_at > ?))",
            [$vendorId, $placement, $categoryId, $db->now()]);
        if ($open) {
            return 'Bu yerde süren ya da bekleyen bir kampanyanız var. O bitince yenisini alabilirsiniz.';
        }
        $price = $this->priceFor($pk, $categoryId);
        if ($pay === 'balance' && $this->app->container->get('vendor.ledger')->balance($vendorId)['available'] + 0.001 < $price) {
            return 'Ödenebilir bakiyeniz bu paket için yetmiyor. Havale ile ödeyebilir ya da bakiyeniz oluşunca alabilirsiniz.';
        }
        $id = $db->transaction(function () use ($db, $vendorId, $pk, $pay, $price, $userId, $placement, $categoryId) {
            $id = $db->insert('showcase_campaigns', ['vendor_id' => $vendorId, 'package_id' => (int) $pk['id'], 'placement' => $placement, 'category_id' => $categoryId,
                'package_name' => (string) $pk['name'], 'days' => (int) $pk['days'],
                'price' => $price, 'pay_method' => $pay, 'payment_ref' => '', 'status' => $pay === 'balance' ? 'pending' : 'awaiting_payment', 'note' => '',
                'created_by' => $userId, 'decided_by' => 0, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
            if ($pay === 'balance') {
                $this->app->container->get('vendor.ledger')->record($vendorId, 'showcase', -$price, "sc:$id", 'Vitrin · ' . $pk['name'], $userId);
                $db->update('showcase_campaigns', ['payment_ref' => "Bakiye sc:$id"], ['id' => $id]);
            }
            return $id;
        });
        Activity::log('vendor.showcase_purchase', 'vendor', $vendorId, ['campaign' => $id, 'price' => $price, 'pay' => $pay]);
        if ($admin = setting('mail.admin_to') ?: setting('site.email')) {
            $this->app->container->get('vendor.mail')->send((string) $admin, 'Vitrin talebi: ' . $v['name'], 'showcase-admin',
                ['vendor' => (string) $v['name'], 'package' => (string) $pk['name'], 'place' => $this->placeLabel(['placement' => $placement, 'category_id' => $categoryId]),
                 'price' => $price, 'pay' => self::PAY[$pay]]);
        }
        return null;
    }

    /** Havale/EFT ile ödenen kampanya: ödeme alındı, kampanya başlar (onay da verilmiş sayılır). */
    public function markPaid(int $id, string $reference, int $userId): ?string
    {
        $c = $this->find($id);
        if (!$c || $c['status'] !== 'awaiting_payment') {
            return 'Bu kampanya ödeme beklemiyor.';
        }
        if (trim($reference) === '') {
            return 'Dekont ya da banka işlem numarasını yazın.';
        }
        $this->app->db()->update('showcase_campaigns', ['payment_ref' => mb_substr(trim($reference), 0, 120)], ['id' => $id]);
        return $this->approve($id, $userId, true);
    }

    /** Onay: kampanya, sıra müsaitse hemen, değilse ilk boşalan zamanda başlar. */
    public function approve(int $id, int $userId, bool $paid = false): ?string
    {
        $c = $this->find($id);
        if (!$c || ($c['status'] !== 'pending' && !($paid && $c['status'] === 'awaiting_payment'))) {
            return 'Bu kampanya onay beklemiyor.';
        }
        $db = $this->app->db();
        $start = $this->nextSlot(time(), (int) $c['days'], (string) $c['placement'], (int) $c['category_id']);
        $db->update('showcase_campaigns', ['status' => 'approved', 'starts_at' => date('Y-m-d H:i:s', $start), 'ends_at' => date('Y-m-d H:i:s', $start + (int) $c['days'] * 86400),
            'decided_by' => $userId, 'decided_at' => $db->now(), 'updated_at' => $db->now()], ['id' => $id]);
        Activity::log('vendor.showcase_approve', 'vendor', (int) $c['vendor_id'], ['campaign' => $id]);
        $this->app->container->get('vendor.mail')->send((string) $c['vendor_email'], 'Vitrin kampanyanız onaylandı', 'showcase-approved',
            ['package' => (string) $c['package_name'], 'place' => $this->placeLabel($c), 'starts' => date('d.m.Y H:i', $start), 'ends' => date('d.m.Y H:i', $start + (int) $c['days'] * 86400)]);
        return null;
    }

    /**
     * Aynı yerde (ana sayfa ya da aynı kategori) en çok {maxActive} kampanya aynı anda gösterilir. İstenen başlangıçta yer
     * yoksa, süren ya da planlı kampanyalardan ilk bitenin bitiş anı denenir.
     */
    public function nextSlot(int $from, int $days, string $placement = 'home', int $categoryId = 0): int
    {
        $rows = $this->app->db()->all("SELECT starts_at, ends_at FROM showcase_campaigns WHERE status = 'approved' AND placement = ? AND category_id = ? AND ends_at > ?",
            [$placement, $categoryId, date('Y-m-d H:i:s', $from)]);
        $max = self::maxActive($placement);
        $spans = array_map(fn($r) => [strtotime((string) $r['starts_at']), strtotime((string) $r['ends_at'])], $rows);
        $candidates = array_unique(array_merge([$from], array_map(fn($s) => max($from, $s[1]), $spans)));
        sort($candidates);
        $len = $days * 86400;
        foreach ($candidates as $t) {
            // [t, t+len) aralığındaki her anda örtüşen kampanya sayısı sınırın altında mı? (değişim noktaları: başlangıçlar)
            $points = [$t];
            foreach ($spans as [$s, $e]) {
                if ($s > $t && $s < $t + $len) {
                    $points[] = $s;
                }
            }
            $ok = true;
            foreach ($points as $p) {
                $n = 0;
                foreach ($spans as [$s, $e]) {
                    if ($s <= $p && $e > $p) {
                        $n++;
                    }
                }
                if ($n >= $max) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                return $t;
            }
        }
        return end($candidates) ?: $from;
    }

    /** Onay bekleyen ya da ödemesi beklenen kampanyayı reddet; bakiyeden ödenmişse tamamı iade. */
    public function reject(int $id, string $reason, int $userId): ?string
    {
        $c = $this->find($id);
        if (!$c || !in_array($c['status'], ['pending', 'awaiting_payment'], true)) {
            return 'Bu kampanya reddedilemez.';
        }
        if (trim($reason) === '') {
            return 'Ret gerekçesini yazın.';
        }
        $refund = $c['pay_method'] === 'balance' ? (float) $c['price'] : 0.0;
        $this->close($c, 'rejected', $refund, $reason, $userId);
        $this->app->container->get('vendor.mail')->send((string) $c['vendor_email'], 'Vitrin talebiniz reddedildi', 'showcase-result',
            ['package' => (string) $c['package_name'], 'status' => 'reddedildi', 'reason' => $reason, 'refund' => $refund]);
        return null;
    }

    /** Onaylı (planlı ya da süren) kampanyanın, kullanılmayan günlerine düşen ücret. */
    public function suggestedRefund(array $c): float
    {
        if ($c['status'] !== 'approved' || $c['pay_method'] !== 'balance') {
            return $c['status'] === 'pending' && $c['pay_method'] === 'balance' ? (float) $c['price'] : 0.0;
        }
        $s = strtotime((string) $c['starts_at']);
        $e = strtotime((string) $c['ends_at']);
        $left = max(0, min($e - $s, $e - max(time(), $s)));
        return round((float) $c['price'] * $left / max(1, $e - $s), 2);
    }

    /** Onaylı kampanyayı iptal et; iade tutarı yönetimce belirlenir, ödenen ücreti aşamaz. */
    public function cancel(int $id, float $refund, string $reason, int $userId): ?string
    {
        $c = $this->find($id);
        if (!$c || $c['status'] !== 'approved' || strtotime((string) $c['ends_at']) <= time()) {
            return 'Yalnızca planlı ya da süren kampanya iptal edilebilir.';
        }
        if (trim($reason) === '') {
            return 'İptal gerekçesini yazın.';
        }
        $refund = round(max(0.0, $refund), 2);
        if ($refund > (float) $c['price'] + 0.001) {
            return 'İade, ödenen ücreti (' . money((float) $c['price']) . ') aşamaz.';
        }
        // havale ile ödenmiş kampanyanın iadesi de satıcı bakiyesine yazılır, sonraki hakediş ödemesiyle satıcıya geçer
        $this->close($c, 'cancelled', $refund, $reason, $userId);
        $this->app->container->get('vendor.mail')->send((string) $c['vendor_email'], 'Vitrin kampanyanız iptal edildi', 'showcase-result',
            ['package' => (string) $c['package_name'], 'status' => 'iptal edildi', 'reason' => $reason, 'refund' => $refund]);
        return null;
    }

    private function close(array $c, string $status, float $refund, string $reason, int $userId): void
    {
        $db = $this->app->db();
        $db->transaction(function () use ($db, $c, $status, $refund, $reason, $userId) {
            $db->update('showcase_campaigns', ['status' => $status, 'refunded' => $refund, 'note' => mb_substr(trim($reason), 0, 255), 'decided_by' => $userId,
                'decided_at' => $db->now(), 'updated_at' => $db->now()] + ($status === 'cancelled' ? ['ends_at' => $db->now()] : []), ['id' => $c['id']]);
            if ($refund > 0) {
                $this->app->container->get('vendor.ledger')->record((int) $c['vendor_id'], 'showcase_refund', $refund, 'sc-r:' . $c['id'], 'Vitrin iadesi · ' . $c['package_name'], $userId);
            }
        });
        Activity::log('vendor.showcase_' . $status, 'vendor', (int) $c['vendor_id'], ['campaign' => (int) $c['id'], 'refund' => $refund, 'reason' => $reason]);
    }

    /** Süresi dolan kampanyalar. @return int kapatılan */
    public function expire(): int
    {
        $db = $this->app->db();
        $rows = $db->all("SELECT c.id, c.package_name, v.email FROM showcase_campaigns c JOIN vendors v ON v.id = c.vendor_id WHERE c.status = 'approved' AND c.ends_at <= ?", [$db->now()]);
        foreach ($rows as $r) {
            $db->update('showcase_campaigns', ['status' => 'ended', 'updated_at' => $db->now()], ['id' => $r['id']]);
            $c = $this->find((int) $r['id']);
            $this->app->container->get('vendor.mail')->send((string) $r['email'], 'Vitrin kampanyanız sona erdi', 'showcase-ended',
                ['package' => (string) $r['package_name'], 'impressions' => (int) $c['impressions'], 'clicks' => (int) $c['clicks'], 'sales' => (int) $c['sales_count']]);
        }
        return count($rows);
    }

    /**
     * Şu an gösterilen kampanyalar (onaylı, süresi içinde, satıcısı onaylı). Kategori sayfasında: o kategori ya da üst
     * kategorilerinden biri için alınmış kampanyalar.
     * @return list<array<string, mixed>>
     */
    public function running(string $placement = 'home', int $categoryId = 0): array
    {
        if (!self::enabled()) {
            return [];
        }
        $db = $this->app->db();
        $now = $db->now();
        $where = "c.placement = 'home'";
        if ($placement === 'category') {
            $ids = array_map(fn($c) => (int) $c['id'], $this->app->container->get('catalog')->categoryPath($categoryId)) ?: [-1];
            $where = "c.placement = 'category' AND c.category_id IN (" . implode(',', $ids) . ')';
        }
        return $db->all("SELECT c.* FROM showcase_campaigns c JOIN vendors v ON v.id = c.vendor_id
            WHERE $where AND c.status = 'approved' AND c.starts_at <= ? AND c.ends_at > ? AND v.status = 'approved' ORDER BY c.starts_at, c.id", [$now, $now]);
    }

    /**
     * Ana sayfa bandı: satıcılar arasında sırayla, her satıcının ürünlerinden sıradaki ({next_index}) ürünler.
     * Her çağrı imleci ilerletir ve gösterim sayar; böylece her açılışta farklı ürünler görünür.
     * @return list<array<string, mixed>> ürün satırları (_campaign ile)
     */
    public function band(int $limit, string $placement = 'home', int $categoryId = 0): array
    {
        $campaigns = $this->running($placement, $categoryId);
        if (!$campaigns || $limit < 1) {
            return [];
        }
        // başlangıç satıcısı da her açılışta döner (ilk sırada hep aynı satıcı olmasın)
        $shift = (int) array_sum(array_column($campaigns, 'impressions')) % count($campaigns);
        $campaigns = array_merge(array_slice($campaigns, $shift), array_slice($campaigns, 0, $shift));
        $catalog = $this->app->container->get('catalog');
        $lists = [];
        foreach ($campaigns as $c) {
            // kategori sayfasında satıcının yalnızca o kategorideki ürünleri (üst kategori için alınmış kampanyada da)
            $f = ['vendor' => (int) $c['vendor_id'], 'in_stock' => true, 'sort' => 'yeni'] + ($placement === 'category' ? ['category' => $categoryId] : ['no_supplies' => true]);
            $rows = $catalog->query($f, 1, 500)['rows'];
            if ($rows) {
                usort($rows, fn($a, $b) => (int) $a['id'] <=> (int) $b['id']);
                $lists[(int) $c['id']] = ['c' => $c, 'rows' => $rows, 'taken' => 0];
            }
        }
        if (!$lists) {
            return [];
        }
        $out = [];
        $total = array_sum(array_map(fn($l) => count($l['rows']), $lists));
        while (count($out) < min($limit, $total)) {
            foreach ($lists as $cid => &$l) {
                if (count($out) >= $limit) {
                    break;
                }
                $n = count($l['rows']);
                if ($l['taken'] >= $n) {
                    continue;
                }
                $p = $l['rows'][((int) $l['c']['next_index'] + $l['taken']) % $n];
                $l['taken']++;
                $p['_campaign'] = $cid;
                $out[] = $p;
            }
            unset($l);
        }
        $db = $this->app->db();
        foreach ($lists as $cid => $l) {
            if ($l['taken']) {
                $db->query('UPDATE showcase_campaigns SET next_index = ?, impressions = impressions + ? WHERE id = ?',
                    [((int) $l['c']['next_index'] + $l['taken']) % count($l['rows']), $l['taken'], $cid]);
            }
        }
        return $out;
    }

    /**
     * Organik vitrinlere karıştırma (ayar açıksa): her 6 kartın 6.'sı sponsorlu karttır, en çok 1/6. Ana sayfa vitrinlerinde
     * ana sayfa kampanyaları, kategori sayfasında o kategorinin kampanyaları kullanılır.
     * @param list<array<string, mixed>> $rows
     */
    public function mix(array $rows, string $placement = 'home', int $categoryId = 0): array
    {
        if ((string) setting('vendor.showcase_mix', '0') !== '1' || count($rows) < 6) {
            return $rows;
        }
        $slots = intdiv(count($rows), 6);
        $have = array_flip(array_map(fn($r) => (int) $r['id'], $rows));
        $extra = array_values(array_filter($this->band($slots * 2, $placement, $categoryId), fn($p) => !isset($have[(int) $p['id']])));
        $out = [];
        $k = 0;
        foreach ($rows as $i => $r) {
            if (($i + 1) % 6 === 0 && isset($extra[$k])) {
                $out[] = $extra[$k++];
            } else {
                $out[] = $r;
            }
        }
        return $out;
    }

    /** Vitrinden tıklama: oturumda bir kez sayılır, sipariş eşleştirmesi için ürün hatırlanır. */
    public function click(int $campaignId, int $productId): ?string
    {
        $c = $this->find($campaignId);
        if (!$c) {
            return null;
        }
        $p = $this->app->db()->first('SELECT id, vendor_id FROM products WHERE id = ?', [$productId]);
        if (!$p || (int) $p['vendor_id'] !== (int) $c['vendor_id']) {
            return null;
        }
        $session = $this->app->session();
        $map = (array) $session->get(self::SESSION, []);
        if (!isset($map[$productId]) || (int) $map[$productId][0] !== $campaignId) {
            $this->app->db()->query('UPDATE showcase_campaigns SET clicks = clicks + 1 WHERE id = ?', [$campaignId]);
        }
        $map[$productId] = [$campaignId, time()];
        $session->set(self::SESSION, array_slice($map, -50, null, true));
        return (string) $p['id'];
    }

    /** Sipariş oluşunca vitrinden tıklanıp alınan ürünleri kampanyaya yaz. */
    public function attribute(int $orderId): void
    {
        $map = (array) $this->app->session()->get(self::SESSION, []);
        if (!$map) {
            return;
        }
        $db = $this->app->db();
        foreach ($db->all('SELECT product_id, vendor_id, qty, line_total FROM order_items WHERE order_id = ?', [$orderId]) as $it) {
            [$cid, $at] = $map[(int) $it['product_id']] ?? [0, 0];
            if (!$cid || $at < time() - self::ATTRIBUTION_DAYS * 86400) {
                continue;
            }
            $db->query('UPDATE showcase_campaigns SET sales_count = sales_count + ?, sales_amount = sales_amount + ? WHERE id = ? AND vendor_id = ?',
                [(int) $it['qty'], round((float) $it['line_total'], 2), (int) $cid, (int) $it['vendor_id']]);
        }
    }
}
