<?php
declare(strict_types=1);

namespace Sp\Modules\Shop;

use Sp\Core\App;

/**
 * Sipariş bilgilendirme SMS'leri (ticari ileti değil, İYS izni gerekmez): sipariş alındı, kargoya verildi, teslim edildi,
 * teslim edilemedi, iptal ve para iadesi. Her biri yönetimden kapatılabilir; üye müşteri hesabından SMS'i kapatabilir.
 * Gönderim "sms.send" kancasıyla açık SMS firmasına gider (CRM modülü); firma yoksa hiçbir şey olmaz.
 */
final class OrderSms
{
    public const EVENTS = ['paid' => 'Sipariş alındı', 'shipped' => 'Kargoya verildi', 'delivered' => 'Teslim edildi', 'undelivered' => 'Teslim edilemedi',
        'cancelled' => 'İptal edildi', 'refund' => 'Para iadesi başlatıldı'];

    public function __construct(private App $app)
    {
    }

    public static function enabled(string $kind): bool
    {
        return isset(self::EVENTS[$kind]) && setting('shop.sms_' . $kind, '1') === '1';
    }

    /** @param array<string, string> $vars @return bool gönderildi mi */
    public function send(int $orderId, string $kind, array $vars = []): bool
    {
        if (!self::enabled($kind)) {
            return false;
        }
        $o = $this->app->db()->first('SELECT id, number, phone, customer_id, track_token FROM orders WHERE id = ?', [$orderId]);
        if (!$o || trim((string) $o['phone']) === '') {
            return false;
        }
        if ((int) $o['customer_id'] > 0 && !(int) $this->app->db()->value('SELECT notify_order_sms FROM customers WHERE id = ?', [$o['customer_id']])) {
            return false;
        }
        $text = $this->text($kind, ['number' => (string) $o['number'], 'url' => url('/siparis/' . $o['track_token'])] + $vars);
        return $this->app->events()->filter('sms.send', null, ['phone' => (string) $o['phone'], 'text' => $text, 'commercial' => false, 'kind' => 'order']) === true;
    }

    /** @param array<string, string> $v */
    public function text(string $kind, array $v): string
    {
        $site = setting('site.name', 'Rafımda');
        $no = $v['package'] ?? $v['number'];
        $t = match ($kind) {
            'paid' => "{$v['number']} numaralı siparişiniz alındı. Sipariş durumunu buradan izleyebilirsiniz: {$v['url']}",
            'shipped' => "$no numaralı paketiniz" . (($v['carrier'] ?? '') !== '' ? " {$v['carrier']} ile" : '') . ' kargoya verildi.'
                . (($v['tracking'] ?? '') !== '' ? " Takip no: {$v['tracking']}." : '') . " {$v['url']}",
            'delivered' => "$no numaralı paketiniz teslim edildi. Ürünü değerlendirmek için: {$v['url']}",
            'undelivered' => "$no numaralı paketiniz teslim edilemedi ve satıcıya geri dönüyor. Paket satıcıya ulaşınca ödemeniz iade edilir. {$v['url']}",
            'cancelled' => "$no numaralı " . (isset($v['package']) ? 'paketiniz' : 'siparişiniz') . ' iptal edildi. Ödeme yaptıysanız tutar kartınıza ya da hesabınıza iade edilir.',
            'refund' => "{$v['number']} numaralı siparişiniz için " . ($v['amount'] ?? '') . " iade başlatıldı. Bankanıza göre hesabınıza geçmesi birkaç iş günü sürebilir.",
            default => '',
        };
        return "$site: $t";
    }
}
