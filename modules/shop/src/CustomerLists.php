<?php
declare(strict_types=1);

namespace Sp\Modules\Shop;

use Sp\Core\App;

/** Müşterinin adlandırılmış ürün listeleri (ör. "Ev için", "Hediye fikirleri"); paylaşıma açılan liste bağlantıyla salt okunur görünür. */
final class CustomerLists
{
    public const MAX_LISTS = 30;
    public const MAX_ITEMS = 300;

    public function __construct(private App $app)
    {
    }

    /** @return list<array> müşterinin listeleri, ürün sayısıyla */
    public function forCustomer(int $customerId): array
    {
        return $this->app->db()->all('SELECT l.*, (SELECT COUNT(*) FROM customer_list_items i WHERE i.list_id = l.id) AS item_count
            FROM customer_lists l WHERE l.customer_id = ? ORDER BY l.updated_at DESC, l.id DESC', [$customerId]);
    }

    public function own(int $customerId, int $listId): ?array
    {
        return $this->app->db()->first('SELECT * FROM customer_lists WHERE id = ? AND customer_id = ?', [$listId, $customerId]);
    }

    /** @return int|string liste no ya da hata */
    public function create(int $customerId, string $name): int|string
    {
        $name = mb_substr(trim(strip_tags($name)), 0, 80);
        if ($name === '') {
            return 'Liste adını yazın.';
        }
        $db = $this->app->db();
        if ((int) $db->value('SELECT COUNT(*) FROM customer_lists WHERE customer_id = ?', [$customerId]) >= self::MAX_LISTS) {
            return 'En fazla ' . self::MAX_LISTS . ' liste oluşturabilirsiniz.';
        }
        return (int) $db->insert('customer_lists', ['customer_id' => $customerId, 'name' => $name, 'is_public' => 0, 'share_token' => bin2hex(random_bytes(16)),
            'created_at' => $db->now(), 'updated_at' => $db->now()]);
    }

    public function update(int $customerId, int $listId, string $name, bool $public): ?string
    {
        $name = mb_substr(trim(strip_tags($name)), 0, 80);
        if (!$this->own($customerId, $listId)) {
            return 'Liste bulunamadı.';
        }
        if ($name === '') {
            return 'Liste adını yazın.';
        }
        $db = $this->app->db();
        $db->update('customer_lists', ['name' => $name, 'is_public' => $public ? 1 : 0, 'updated_at' => $db->now()], ['id' => $listId]);
        return null;
    }

    public function delete(int $customerId, int $listId): void
    {
        if ($this->own($customerId, $listId)) {
            $this->app->db()->delete('customer_list_items', ['list_id' => $listId]);
            $this->app->db()->delete('customer_lists', ['id' => $listId]);
        }
    }

    public function add(int $customerId, int $listId, int $productId): ?string
    {
        $db = $this->app->db();
        if (!$this->own($customerId, $listId)) {
            return 'Liste bulunamadı.';
        }
        if (!$db->value('SELECT id FROM products WHERE id = ? AND active = 1', [$productId])) {
            return 'Ürün bulunamadı.';
        }
        if ((int) $db->value('SELECT COUNT(*) FROM customer_list_items WHERE list_id = ?', [$listId]) >= self::MAX_ITEMS) {
            return 'Bir listeye en fazla ' . self::MAX_ITEMS . ' ürün ekleyebilirsiniz.';
        }
        if (!$db->value('SELECT id FROM customer_list_items WHERE list_id = ? AND product_id = ?', [$listId, $productId])) {
            $db->insert('customer_list_items', ['list_id' => $listId, 'product_id' => $productId, 'created_at' => $db->now()]);
            $db->update('customer_lists', ['updated_at' => $db->now()], ['id' => $listId]);
        }
        return null;
    }

    public function remove(int $customerId, int $listId, int $productId): void
    {
        if ($this->own($customerId, $listId)) {
            $this->app->db()->delete('customer_list_items', ['list_id' => $listId, 'product_id' => $productId]);
        }
    }

    /** @return list<int> listedeki ürünler (yeniden eskiye) */
    public function productIds(int $listId): array
    {
        return array_map('intval', array_column($this->app->db()->all('SELECT product_id FROM customer_list_items WHERE list_id = ? ORDER BY id DESC', [$listId]), 'product_id'));
    }

    public function byToken(string $token): ?array
    {
        return preg_match('/^[a-f0-9]{32}$/', $token) ? $this->app->db()->first('SELECT * FROM customer_lists WHERE share_token = ? AND is_public = 1', [$token]) : null;
    }
}
