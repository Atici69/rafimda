<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;

/**
 * Komisyon oranı: ürüne özel oran > en yakın kategori kuralı (alt kategoriden ana kategoriye doğru) > varsayılan oran (%10).
 * Komisyon KDV dahil satır tutarı üzerinden hesaplanır. Kargo ücretine varsayılan olarak komisyon uygulanmaz.
 * Rafımda'nın kendi mağazasından komisyon alınmaz.
 */
final class Commission
{
    /** @var array<int, float>|null */
    private ?array $rules = null;

    public function __construct(private App $app)
    {
    }

    public static function defaultRate(): float
    {
        $v = parse_number(setting('vendor.commission_default', '10'));
        return $v === null ? 10.0 : max(0.0, min(100.0, $v));
    }

    public static function onShipping(): bool
    {
        return setting('vendor.commission_on_shipping', '0') === '1';
    }

    /** @return array<int, float> kategori id => oran */
    public function rules(): array
    {
        if ($this->rules === null) {
            $this->rules = [];
            foreach ($this->app->db()->all('SELECT category_id, rate FROM vendor_commission_rules') as $r) {
                $this->rules[(int) $r['category_id']] = (float) $r['rate'];
            }
        }
        return $this->rules;
    }

    public function setRule(int $categoryId, ?float $rate): void
    {
        $db = $this->app->db();
        $db->delete('vendor_commission_rules', ['category_id' => $categoryId]);
        if ($rate !== null && $categoryId > 0) {
            $db->insert('vendor_commission_rules', ['category_id' => $categoryId, 'rate' => max(0.0, min(100.0, round($rate, 2))),
                'created_at' => $db->now(), 'updated_at' => $db->now()]);
        }
        $this->rules = null;
    }

    /** Kategori için geçerli oran (ürün özel oranı hariç). */
    public function rateForCategory(int $categoryId): float
    {
        $rules = $this->rules();
        if ($rules && $categoryId > 0) {
            $path = $this->app->container->get('catalog')->categoryPath($categoryId);   // ana → alt
            foreach (array_reverse($path) as $c) {
                if (isset($rules[(int) $c['id']])) {
                    return $rules[(int) $c['id']];
                }
            }
        }
        return self::defaultRate();
    }

    /** @param array<string, mixed> $product */
    public function rateFor(array $product): float
    {
        $platform = $this->app->container->get('vendors')->platformId();
        if ((int) ($product['vendor_id'] ?? 0) === 0 || (int) $product['vendor_id'] === $platform) {
            return 0.0;
        }
        $rate = isset($product['commission_rate']) && (float) $product['commission_rate'] >= 0
            ? (float) $product['commission_rate'] : $this->rateForCategory((int) ($product['category_id'] ?? 0));
        // davetle gelen satıcı: ilk dönemde komisyondan puan indirimi (ör. %10 → %8)
        $v = $this->app->container->get('vendors')->find((int) $product['vendor_id']);
        return $v ? max(0.0, round($rate - Invites::invitedDiscount($v), 2)) : $rate;
    }

    public static function amount(float $base, float $rate): float
    {
        return round($base * $rate / 100, 2);
    }
}
