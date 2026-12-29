<?php
declare(strict_types=1);

namespace Sp\Modules\Shop;

use Sp\Core\App;

/**
 * Ön bilgilendirme formu ve mesafeli satış sözleşmesi: sepete ya da siparişe özel, satıcı bilgileriyle.
 * Pazaryerinde her paketin satıcısı ayrı yazılır (kancası: shop.contract_sellers); site sahibi aracı hizmet sağlayıcıdır.
 * Yönetimdeki "Mesafeli Satış Sözleşmesi" / "Ön Bilgilendirme Formu" sayfa metinleri genel hükümler olarak sona eklenir.
 * Metinler taslaktır; yürürlüğe almadan önce hukukçu kontrolü gerekir.
 */
final class Contracts
{
    public const KINDS = ['preinfo' => 'Ön Bilgilendirme Formu', 'contract' => 'Mesafeli Satış Sözleşmesi'];
    public const PAGES = ['preinfo' => 'on-bilgilendirme-formu', 'contract' => 'mesafeli-satis-sozlesmesi'];

    public function __construct(private App $app)
    {
    }

    /** Sepetten (sipariş öncesi). */
    public function fromCart(string $kind, string $paymentCode = ''): string
    {
        $cart = $this->app->container->get('cart');
        $customer = $this->app->container->get('customers')->current();
        $items = array_values(array_filter($cart->items(), fn($i) => $i['problem'] === ''));
        $t = $cart->totals(null, $paymentCode ?: null, $customer);
        $rows = array_map(fn($i) => ['product_id' => (int) ($i['product']['id'] ?? 0), 'name' => $i['name'], 'variant' => $i['variant_label'], 'qty' => $i['qty'],
            'unit' => (float) $i['price'], 'line' => (float) $i['line'], 'vat' => (int) $i['vat_rate']], $items);
        $buyer = $customer ? ['name' => trim($customer['first_name'] . ' ' . $customer['last_name']), 'email' => (string) $customer['email'], 'phone' => (string) $customer['phone'], 'address' => '', 'bill' => ''] : null;
        return $this->render($kind, ['number' => '', 'date' => date('Y-m-d H:i'), 'buyer' => $buyer, 'items' => $rows,
            'totals' => ['subtotal' => $t['subtotal'], 'discount' => $t['discount_total'] + $t['points'], 'shipping' => $t['shipping'], 'fee' => $t['payment_fee'], 'grand' => $t['grand']],
            'payment' => $this->paymentLabel($paymentCode)]);
    }

    /** Herkese açık sayfa için genel örnek: sepet, alıcı, tutar ve tarih içermez. */
    public function sample(string $kind): string
    {
        return $this->render($kind, ['number' => '', 'date' => '', 'buyer' => null, 'items' => [],
            'totals' => ['subtotal' => 0.0, 'discount' => 0.0, 'shipping' => 0.0, 'fee' => 0.0, 'grand' => 0.0], 'payment' => $this->paymentLabel('')]);
    }

    /** Siparişten (sipariş anında saklanır). */
    public function fromOrder(string $kind, array $o): string
    {
        $rows = array_map(fn($i) => ['product_id' => (int) $i['product_id'], 'name' => $i['name'], 'variant' => $i['variant_label'], 'qty' => (int) $i['qty'],
            'unit' => (float) $i['unit_price'], 'line' => (float) $i['line_total'], 'vat' => (int) $i['vat_rate'], 'vendor_id' => (int) ($i['vendor_id'] ?? 0)],
            array_values(array_filter($o['items'], fn($i) => empty($i['cancelled']))));
        $bill = $o['billing'] ?: $o['shipping'];
        $billLine = (($bill['invoice_type'] ?? '') === 'corporate' ? ($bill['company'] ?? '') . ' · ' . ($bill['tax_office'] ?? '') . ' / ' . ($bill['tax_number'] ?? '') . ' · ' : '') . Address::oneLine($bill);
        return $this->render($kind, ['number' => (string) $o['number'], 'date' => date('Y-m-d H:i', strtotime((string) $o['created_at'])),
            'buyer' => ['name' => (string) $o['customer_name'], 'email' => (string) $o['email'], 'phone' => (string) $o['phone'], 'address' => Address::oneLine($o['shipping']), 'bill' => $billLine],
            'items' => $rows, 'totals' => ['subtotal' => (float) $o['subtotal'], 'discount' => (float) $o['discount_total'] + (float) ($o['points_used'] ?? 0),
                'shipping' => (float) $o['shipping_total'], 'fee' => (float) $o['fee_total'], 'grand' => (float) $o['grand_total']],
            'payment' => $this->paymentLabel((string) $o['payment_method'])]);
    }

    /** Sipariş oluşunca iki metni değişmez kopya olarak saklar. */
    public function snapshot(int $orderId): void
    {
        $db = $this->app->db();
        $o = $this->app->container->get('orders')->find($orderId);
        if (!$o) {
            return;
        }
        foreach (array_keys(self::KINDS) as $kind) {
            if ($db->value('SELECT id FROM order_documents WHERE order_id = ? AND kind = ?', [$orderId, $kind])) {
                continue;
            }
            $html = $this->fromOrder($kind, $o);
            $db->insert('order_documents', ['order_id' => $orderId, 'kind' => $kind, 'html' => $html, 'hash' => hash('sha256', $html), 'created_at' => $db->now()]);
        }
    }

    public function stored(int $orderId, string $kind): ?array
    {
        return $this->app->db()->first('SELECT * FROM order_documents WHERE order_id = ? AND kind = ?', [$orderId, $kind]);
    }

    /** @param array<string, mixed> $ctx */
    private function render(string $kind, array $ctx): string
    {
        $platform = ['name' => setting('site.company', setting('site.name', 'Rafımda')), 'brand' => setting('site.name', 'Rafımda'), 'address' => setting('site.address'),
            'phone' => setting('site.phone'), 'email' => setting('site.email'), 'mersis' => setting('site.mersis'), 'tax' => setting('site.tax'), 'kep' => setting('site.kep'),
            'web' => preg_replace('~^https?://~', '', rtrim(url('/'), '/'))];
        // varsayılan: tek satıcı (site sahibi); pazaryeri modülü paket paket satıcıları verir
        $sellers = (array) $this->app->events()->filter('shop.contract_sellers', [['key' => 0, 'seller' => $platform + ['legal_name' => $platform['name']], 'items' => $ctx['items']]], $ctx);
        $noReturn = $this->noReturnNames($ctx['items']);
        $page = $this->app->db()->tableExists('pages') ? (string) $this->app->db()->value('SELECT body FROM pages WHERE slug = ? AND active = 1', [self::PAGES[$kind]]) : '';
        return $this->app->view()->render('shop::contracts/' . $kind, $ctx + ['platform' => $platform, 'sellers' => $sellers, 'marketplace' => count($sellers) > 1 || !empty($sellers[0]['key']),
            'noReturn' => $noReturn, 'days' => (int) setting_float('store.exchange_days', 14), 'general' => trim(strip_tags($page)) !== '' ? clean_html($page) : '', 'title' => self::KINDS[$kind]]);
    }

    /** @return list<string> cayma hakkı olmayan ürünler (kategori: hijyen, kişiye özel) */
    private function noReturnNames(array $items): array
    {
        $db = $this->app->db();
        if (!$db->tableExists('categories')) {
            return [];
        }
        $out = [];
        foreach ($items as $i) {
            if ($i['product_id'] && $db->value('SELECT c.no_return FROM products p JOIN categories c ON c.id = p.category_id WHERE p.id = ?', [$i['product_id']])) {
                $out[] = (string) $i['name'];
            }
        }
        return array_values(array_unique($out));
    }

    private function paymentLabel(string $code): string
    {
        $g = $code !== '' ? $this->app->container->get('payments')->get($code) : null;
        return $g ? $g->label() : 'Ödeme adımında seçtiğiniz yöntem';
    }
}
