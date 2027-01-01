<?php
declare(strict_types=1);

namespace Sp\Modules\Shop;

use Sp\Core\App;
use Sp\Core\Support\Activity;

/**
 * Yönetimden müşteri ekleme ve tamamen silme (Yakup, 1 Oca 2027: "Tamamen silinsin").
 * Silme: hesap, adresler, sepet, favoriler, puanlar, yorum ve sorular, destek talepleri ve siparişler (kalemler, paketler, iade talepleri,
 * kargo ve fatura kayıtları dahil). Satıcının cüzdan defteri ve hakediş ödemeleri Rafımda'nın para kaydı olduğu için kalır; siparişle bağı kesilir.
 * Açık sipariş, sonuçlanmamış iade ya da satıcıya henüz ödenmemiş hakediş varken silinmez: önce bunlar kapanmalı (satıcı parası kaybolmasın).
 */
final class CustomerRemoval
{
    /** Siparişle bağı kesilip kalan tablolar (para kaydı) */
    private const KEEP_ORDER_TABLES = ['vendor_ledger', 'vendor_payouts', 'commission_invoices'];
    /** Müşteriye ait kayıtların silinmesiyle boşa düşen alt kayıtlar: alt sütun => üst tablo */
    private const CHILDREN = ['cart_id' => 'carts', 'ticket_id' => 'support_tickets', 'review_id' => 'product_reviews', 'question_id' => 'product_questions',
        'order_item_id' => 'order_items', 'return_request_id' => 'return_requests', 'vendor_order_id' => 'vendor_orders'];

    public function __construct(private App $app)
    {
    }

    /**
     * Yönetimden müşteri ekle. Şifre girilmezse rastgele bir şifre konur ve istenirse müşteriye "şifreni belirle" bağlantısı gider.
     * Pazarlama izni yönetimden verilmez (müşteri kendisi verir).
     * @param array<string, mixed> $d
     * @return int|string müşteri no ya da hata
     */
    public function add(array $d, int $userId): int|string
    {
        $pass = (string) ($d['password'] ?? '');
        $auto = $pass === '';
        $res = $this->app->container->get('customers')->register(['email' => (string) ($d['email'] ?? ''), 'first_name' => (string) ($d['first_name'] ?? ''),
            'last_name' => (string) ($d['last_name'] ?? ''), 'phone' => (string) ($d['phone'] ?? ''), 'password' => $auto ? bin2hex(random_bytes(16)) : $pass]);
        if (is_string($res)) {
            return str_replace('Giriş yapabilir ya da şifrenizi yenileyebilirsiniz.', '', $res);
        }
        if (!empty($d['send_link'])) {
            $this->app->container->get('customers')->sendReset(mb_strtolower(trim((string) $d['email'])));
        }
        Activity::log('customer.created', 'customer', $res, ['by' => $userId, 'link' => !empty($d['send_link'])]);
        return $res;
    }

    /** @return array{blockers: list<string>, records: array<string, int>} */
    public function plan(int $id): array
    {
        $db = $this->app->db();
        $orders = $this->orderIds($id);
        $in = $orders ? implode(',', $orders) : '0';
        $records = array_filter([
            'sipariş' => count($orders),
            'adres' => (int) $db->value('SELECT COUNT(*) FROM customer_addresses WHERE customer_id = ?', [$id]),
            'favori' => (int) $db->value('SELECT COUNT(*) FROM favorites WHERE customer_id = ?', [$id]),
            'yorum' => $db->tableExists('product_reviews') ? (int) $db->value('SELECT COUNT(*) FROM product_reviews WHERE customer_id = ?', [$id]) : 0,
            'soru' => $db->tableExists('product_questions') ? (int) $db->value('SELECT COUNT(*) FROM product_questions WHERE customer_id = ?', [$id]) : 0,
            'destek talebi' => $db->tableExists('support_tickets') ? (int) $db->value('SELECT COUNT(*) FROM support_tickets WHERE customer_id = ?', [$id]) : 0,
        ]);
        $blockers = [];
        $open = (int) $db->value("SELECT COUNT(*) FROM orders WHERE id IN ($in) AND (status IN ('processing','shipped') OR (status = 'pending' AND payment_status = 'paid'))");
        if ($open) {
            $blockers[] = "$open açık sipariş var (hazırlanıyor ya da kargoda). Önce teslim edilmeli ya da iptal edilmeli.";
        }
        if ($db->value("SELECT COUNT(*) FROM return_requests WHERE order_id IN ($in) AND status IN ('requested','approved','received')")) {
            $blockers[] = 'Sonuçlanmamış iade talebi var. Önce iade sonuçlanmalı.';
        }
        if ($db->tableExists('refunds') && $db->value("SELECT COUNT(*) FROM refunds WHERE order_id IN ($in) AND status <> 'done'")) {
            $blockers[] = 'Müşteriye yapılacak, henüz tamamlanmamış para iadesi var. Önce para iadesi yapılmalı.';
        }
        if ($db->tableExists('vendor_ledger')) {
            $due = (float) $db->value("SELECT COALESCE(SUM(amount), 0) FROM vendor_ledger WHERE order_id IN ($in) AND payout_id = 0");
            if ($due >= 0.01) {
                $blockers[] = 'Bu müşterinin siparişlerinden satıcılara henüz ödenmemiş ' . money($due) . ' hakediş var. Hakediş ödenince silinebilir.';
            }
        }
        return ['blockers' => $blockers, 'records' => $records];
    }

    /** @return string|null hata */
    public function remove(int $id, string $reason, int $userId): ?string
    {
        $db = $this->app->db();
        $c = $this->app->container->get('customers')->find($id);
        if (!$c) {
            return 'Müşteri bulunamadı.';
        }
        $plan = $this->plan($id);
        if ($plan['blockers']) {
            return implode(' ', $plan['blockers']);
        }
        $orders = $this->orderIds($id);
        $in = $orders ? implode(',', $orders) : '0';
        $products = $db->tableExists('product_reviews') ? array_map(fn($r) => (int) $r['product_id'], $db->all('SELECT DISTINCT product_id FROM product_reviews WHERE customer_id = ?', [$id])) : [];
        foreach ($db->all("SELECT photos, seller_photos FROM return_requests WHERE order_id IN ($in)") as $rr) {   // iade fotoğrafları (gizli klasör)
            foreach (array_merge((array) json_decode((string) $rr['photos'], true), (array) json_decode((string) ($rr['seller_photos'] ?? ''), true)) as $rel) {
                if (is_string($rel) && ($p = Returns::photoPath($this->app, $rel))) {
                    @unlink($p);
                }
            }
        }
        $db->transaction(function () use ($db, $id, $in) {
            // önce silinecek üst kayıtların numaraları (alt kayıtlar için)
            $parents = [];
            foreach (array_unique(self::CHILDREN) as $table) {
                if (!$db->tableExists($table)) {
                    continue;
                }
                $cols = $this->columns($table);
                $w = [];
                if (in_array('customer_id', $cols, true)) { $w[] = 'customer_id = ' . $id; }
                if (in_array('order_id', $cols, true)) { $w[] = "order_id IN ($in)"; }
                $parents[$table] = $w ? array_map(fn($r) => (int) $r['id'], $db->all('SELECT id FROM ' . $db->ident($table) . ' WHERE ' . implode(' OR ', $w))) : [];
            }
            foreach (self::CHILDREN as $col => $parent) {
                $ids = $parents[$parent] ?? [];
                if (!$ids) {
                    continue;
                }
                foreach ($this->tablesWithColumn($col) as $t) {
                    if ($t === $parent) {
                        continue;
                    }
                    $list = implode(',', $ids);
                    if (in_array($t, self::KEEP_ORDER_TABLES, true)) {
                        $db->query('UPDATE ' . $db->ident($t) . ' SET ' . $db->ident($col) . " = 0 WHERE " . $db->ident($col) . " IN ($list)");
                    } else {
                        $db->query('DELETE FROM ' . $db->ident($t) . ' WHERE ' . $db->ident($col) . " IN ($list)");
                    }
                }
            }
            foreach ($this->tablesWithColumn('order_id') as $t) {
                if (in_array($t, self::KEEP_ORDER_TABLES, true)) {
                    $db->query('UPDATE ' . $db->ident($t) . " SET order_id = 0 WHERE order_id IN ($in)");
                } elseif ($t !== 'orders') {
                    $db->query('DELETE FROM ' . $db->ident($t) . " WHERE order_id IN ($in)");
                }
            }
            foreach ($this->tablesWithColumn('customer_id') as $t) {
                if (!in_array($t, self::KEEP_ORDER_TABLES, true)) {
                    $db->query('DELETE FROM ' . $db->ident($t) . ' WHERE customer_id = ?', [$id]);
                }
            }
            $db->query("DELETE FROM orders WHERE id IN ($in)");
            $db->delete('customers', ['id' => $id]);
        });
        if ($products && $this->app->container->has('reviews')) {
            foreach ($products as $pid) {
                $this->app->container->get('reviews')->refresh($pid);
            }
        }
        // kayıtta kişisel bilgi tutulmaz: yalnızca müşteri numarası, sayılar ve sebep
        Activity::log('customer.deleted', 'customer', $id, ['reason' => mb_substr(trim($reason), 0, 500), 'records' => $plan['records'], 'by' => $userId]);
        return null;
    }

    /** @return list<int> */
    private function orderIds(int $id): array
    {
        return array_map(fn($r) => (int) $r['id'], $this->app->db()->all('SELECT id FROM orders WHERE customer_id = ?', [$id]));
    }

    /** @return list<string> */
    private function columns(string $table): array
    {
        $db = $this->app->db();
        if ($db->driver() === 'sqlite') {
            return array_map(fn($c) => (string) $c['name'], $db->all('PRAGMA table_info(' . $db->ident($table) . ')'));
        }
        return array_map(fn($r) => (string) $r['c'], $db->all('SELECT COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]));
    }

    /** @return list<string> */
    private function tablesWithColumn(string $column): array
    {
        $db = $this->app->db();
        if ($db->driver() === 'sqlite') {
            $out = [];
            foreach ($db->all("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'") as $t) {
                if (in_array($column, $this->columns((string) $t['name']), true)) {
                    $out[] = (string) $t['name'];
                }
            }
            return $out;
        }
        return array_map(fn($r) => (string) $r['t'], $db->all('SELECT TABLE_NAME AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = ?', [$column]));
    }
}
