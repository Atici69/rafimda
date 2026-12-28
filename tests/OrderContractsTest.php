<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';

use Sp\Tests\Support\MarketHelpers;

/** Siparişe özel ön bilgilendirme formu ve mesafeli satış sözleşmesi: paket paket satıcı bilgisi, değişmez kopya, kurumsal fatura. */
final class OrderContractsTest extends TestCase
{
    use MarketHelpers;

    public function testCartAndOrderDocumentsCarrySellerInfo(): void
    {
        $app = $this->market();
        $app->settings()->set('site.company', 'Rafımda Elektronik Ticaret A.Ş.');
        $app->settings()->set('site.mersis', '0123456789012345');
        $db = $app->db();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $b = $this->vendor($app, 'Satıcı B', '3333333333');
        $db->update('vendors', ['mersis' => '0999888777666555'], ['id' => $a]);
        $pa = $this->product($app, $a, 'A Ürünü', 100);
        $pb = $this->product($app, $b, 'B Ürünü', 50);
        $db->query("UPDATE pages SET body = '<p>Genel hüküm metni.</p><script>alert(1)</script>' WHERE slug = 'mesafeli-satis-sozlesmesi'");

        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $pa, 'qty' => '2']);
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $pb, 'qty' => '1']);
        $pre = $this->request('GET', '/odeme/sozlesme/preinfo');
        $this->assertSame(200, $pre->status);
        $this->assertContains('Satıcı A Ltd. Şti.', $pre->body);
        $this->assertContains('Satıcı B Ltd. Şti.', $pre->body);
        $this->assertContains('0999888777666555', $pre->body);
        $this->assertContains('Aracı hizmet sağlayıcı', $pre->body);
        $this->assertContains('Rafımda Elektronik Ticaret A.Ş.', $pre->body);
        $this->assertContains('Cayma hakkı', $pre->body);
        $con = $this->request('GET', '/odeme/sozlesme/contract');
        $this->assertContains('Genel hüküm metni.', $con->body);
        $this->assertNotContains('<script>alert', $con->body, 'yönetim metni temizlenir');
        $this->assertSame(404, $this->request('GET', '/odeme/sozlesme/baska')->status);

        $o = $this->order($app, []);   // sepet zaten dolu
        $docs = $db->all('SELECT kind, hash, html FROM order_documents WHERE order_id = ? ORDER BY kind', [$o['id']]);
        $this->assertSame(['contract', 'preinfo'], array_column($docs, 'kind'), 'sipariş anında iki belge saklanır');
        $this->assertContains($o['number'], $docs[1]['html']);
        $this->assertSame(hash('sha256', $docs[0]['html']), $docs[0]['hash']);
        // satıcı bilgisi sonradan değişse de saklanan metin değişmez
        $db->update('vendors', ['legal_name' => 'Yeni Unvan A.Ş.'], ['id' => $a]);
        $page = $this->request('GET', '/siparis/' . $o['track_token'] . '/belge/preinfo');
        $this->assertContains('Satıcı A Ltd. Şti.', $page->body);
        $this->assertNotContains('Yeni Unvan', $page->body);
        $this->assertContains($docs[1]['hash'], $page->body);
        $this->assertSame(404, $this->request('GET', '/siparis/yanlis-anahtar/belge/preinfo')->status);
        $this->assertContains('/belge/contract', $this->request('GET', '/siparis/' . $o['track_token'])->body);
        $this->assertContains('/belge/preinfo', implode(' ', array_column($app->mailer()->sent, 'html')));
    }

    public function testPlatformOnlyOrderHasNoIntermediaryAndCorporateBillingIsShown(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'shipping']);
        $app->settings()->set('site.company', 'Tek Mağaza Ltd.');
        $pid = (int) $app->container->get('catalog')->save(['name' => 'Tek Ürün', 'price' => 80, 'stock' => 5, 'track_stock' => 1, 'active' => 1]);
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $pid, 'qty' => '1']);
        $pre = $this->request('GET', '/odeme/sozlesme/preinfo');
        $this->assertContains('Tek Mağaza Ltd.', $pre->body);
        $this->assertNotContains('Aracı hizmet sağlayıcı', $pre->body, 'pazaryeri değilse aracı satırı yok');
        $o = ['number' => 'RF-9', 'created_at' => date('Y-m-d H:i:s'), 'customer_name' => 'Ali', 'email' => 'a@b.c', 'phone' => '', 'payment_method' => 'havale',
            'subtotal' => 80, 'discount_total' => 0, 'points_used' => 0, 'shipping_total' => 0, 'fee_total' => 0, 'grand_total' => 80,
            'shipping' => ['address' => 'Deneme Sok. 1', 'district' => 'Kadıköy', 'city' => 'İstanbul'],
            'billing' => ['invoice_type' => 'corporate', 'company' => 'Alıcı Ltd.', 'tax_office' => 'Kadıköy', 'tax_number' => '1234567890', 'address' => 'Fatura Sok. 2', 'district' => 'Kadıköy', 'city' => 'İstanbul'],
            'items' => [['product_id' => $pid, 'name' => 'Tek Ürün', 'variant_label' => '', 'qty' => 1, 'unit_price' => 80, 'line_total' => 80, 'vat_rate' => 20]]];
        $html = $app->container->get('shop.contracts')->fromOrder('contract', $o);
        $this->assertContains('Alıcı Ltd. · Kadıköy / 1234567890', $html);
        $this->assertContains('RF-9', $html);
    }
}
