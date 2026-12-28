<?php
declare(strict_types=1);

namespace Sp\Tests\Support;

require_once __DIR__ . '/TestGateway.php';

use Sp\Core\App;
use Sp\Modules\Shop\Payment\PaymentResult;

/** Pazaryeri testleri için ortak kurulum: onaylı satıcı, satıcı ürünü, test kartıyla ödenmiş sipariş. */
trait MarketHelpers
{
    protected function market(array $extra = []): App
    {
        $app = $this->installedApp(array_merge(['system', 'media', 'catalog', 'storefront', 'shop', 'shipping', 'vendor'], $extra));
        $app->events()->on('shop.payment_gateways', function (array $list) {
            $list[] = new TestGateway();
            return $list;
        });
        $s = $app->settings();
        $s->set('mail.admin_to', 'yonetim@test.local');
        $s->set('vendor.two_factor', '0');
        $s->set('store.free_shipping_limit', '0');
        $s->set('store.shipping_fee', '0');
        return $app;
    }

    protected function pdf(): array
    {
        $p = sys_get_temp_dir() . '/rr-' . bin2hex(random_bytes(4)) . '.pdf';
        file_put_contents($p, "%PDF-1.4\n%%EOF\n");
        return ['name' => 'b.pdf', 'type' => 'application/pdf', 'tmp_name' => $p, 'error' => UPLOAD_ERR_OK, 'size' => filesize($p)];
    }

    protected function vendor(App $app, string $name, string $tax): int
    {
        $v = $app->container->get('vendors');
        $id = $v->apply(['name' => $name, 'type' => 'company', 'legal_name' => $name . ' Ltd. Şti.', 'tax_office' => 'Kadıköy', 'tax_number' => $tax, 'contact_name' => 'Ali Veli',
            'email' => slugify($name) . '@satici.test', 'phone' => '0532 111 22 33', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Depo Sok. 7',
            'iban' => 'TR330006100519786457841326', 'iban_holder' => $name, 'password' => 'satici-sifre-123'], ['tax_plate' => $this->pdf(), 'signature' => $this->pdf()], '127.0.0.1');
        $v->approve($id, 1);
        return $id;
    }

    protected function product(App $app, int $vid, string $name, float $price, int $cat = 0): int
    {
        $id = $app->container->get('catalog')->save(['name' => $name, 'price' => $price, 'stock' => 10, 'track_stock' => 1, 'active' => 1] + ($cat ? ['category_id' => $cat] : []));
        $app->db()->update('products', ['vendor_id' => $vid, 'approval_status' => 'approved'], ['id' => $id]);
        return $id;
    }

    /** @param list<int> $pids */
    protected function order(App $app, array $pids, string $method = 'test'): array
    {
        foreach ($pids as $p) {
            $this->request('POST', '/sepet/ekle', ['product_id' => (string) $p, 'qty' => '1']);
        }
        $this->request('POST', '/odeme', ['email' => 'musteri@test.local', 'bill_same' => '1', 'payment' => 'test', 'accept_terms' => '1',
            'ship' => ['full_name' => 'Ayşe Yılmaz', 'phone' => '0532 000 00 00', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Örnek Mah. Deneme Sok. 5', 'postcode' => '34000']]);
        $o = $app->db()->first('SELECT * FROM orders ORDER BY id DESC LIMIT 1');
        $app->container->get('orders')->applyPayment(new PaymentResult($o['number'], true, 'T1', (float) $o['grand_total']));
        if ($method !== 'test') {
            $app->db()->update('orders', ['payment_method' => $method], ['id' => $o['id']]);
        }
        return $app->container->get('orders')->find((int) $o['id']);
    }

}
