<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\App;

/** Pazaryeri uyumu: silinmeyen karar kaydı, yasaklı kelimeler, kalıcı kapatma, ödeme bekletme, belge süresi ve marka yetkisi. */
final class SellerComplianceTest extends TestCase
{
    private function app(): App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'shipping', 'importer', 'vendor']);
        $app->settings()->set('vendor.two_factor', '0');
        $app->settings()->set('mail.admin_to', 'yonetim@test.local');
        return $app;
    }

    private function pdf(): array
    {
        $p = sys_get_temp_dir() . '/uy-' . bin2hex(random_bytes(4)) . '.pdf';
        file_put_contents($p, "%PDF-1.4\n%%EOF\n");
        return ['name' => 'b.pdf', 'type' => 'application/pdf', 'tmp_name' => $p, 'error' => UPLOAD_ERR_OK, 'size' => filesize($p)];
    }

    /** @return array{0: int, 1: int} [satıcı, yaprak kategori] */
    private function seller(App $app, string $email = 'uyum@satici.test', string $tax = '1234567890'): array
    {
        $vendors = $app->container->get('vendors');
        $id = $vendors->apply(['name' => 'Uyum ' . $tax, 'type' => 'company', 'legal_name' => 'Uyum Ticaret Ltd. Şti.', 'tax_office' => 'Kadıköy', 'tax_number' => $tax,
            'contact_name' => 'Ali Veli', 'email' => $email, 'phone' => '0532 111 22 33', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Deneme Mah. 1',
            'iban' => 'TR330006100519786457841326', 'iban_holder' => 'Uyum Ticaret Ltd. Şti.', 'password' => 'satici-sifre-123'], ['tax_plate' => $this->pdf(), 'signature' => $this->pdf()], '127.0.0.1');
        $this->assertTrue(is_int($id), "başvuru: " . json_encode($id, JSON_UNESCAPED_UNICODE));
        $vendors->approve($id, 1);
        $leaf = (int) $app->db()->value('SELECT c.id FROM categories c WHERE NOT EXISTS (SELECT 1 FROM categories k WHERE k.parent_id = c.id) ORDER BY c.id LIMIT 1');
        return [$id, $leaf];
    }

    private function login(string $email = 'uyum@satici.test'): void
    {
        $this->request('POST', '/satici-paneli/giris', ['email' => $email, 'password' => 'satici-sifre-123']);
    }

    private function product(int $leaf, array $extra = []): array
    {
        return $extra + ['name' => 'Kahve makinesi', 'category_id' => (string) $leaf, 'price' => '1000', 'stock' => '5', 'vat_rate' => '20', 'brand' => 'Markam'];
    }

    private function flash(App $app): string
    {
        return implode(' ', array_column($app->session()->takeFlash(), 'message'));
    }

    public function testDecisionsAreRecordedAndListed(): void
    {
        $app = $this->app();
        [$vid] = $this->seller($app);
        $this->assertSame(1, (int) $app->db()->value("SELECT COUNT(*) FROM vendor_decisions WHERE vendor_id = ? AND kind = 'vendor' AND decision = 'approved'", [$vid]));
        $app->container->get('vendors')->suspend($vid, 'Geç kargo', 1);
        $this->assertSame(1, (int) $app->db()->value("SELECT COUNT(*) FROM vendor_decisions WHERE vendor_id = ? AND decision = 'suspended' AND reason = 'Geç kargo'", [$vid]));
        $this->loginAsAdmin();
        $page = $this->request('GET', '/yonetim/kararlar?satici=' . $vid);
        $this->assertSame(200, $page->status);
        $this->assertContains('Geç kargo', $page->body);
        $csv = $this->request('GET', '/yonetim/kararlar?indir=1');
        $this->assertContains('text/csv', $csv->headers['Content-Type']);
        $this->assertContains('Geç kargo', $csv->body);
        $this->assertSame(200, $this->request('GET', '/yonetim/saticilar/' . $vid)->status);
    }

    public function testBanBlocksReapprovalAndReapplication(): void
    {
        $app = $this->app();
        [$vid, $leaf] = $this->seller($app);
        $pid = $app->container->get('catalog')->save(['name' => 'Ürün', 'price' => 100, 'stock' => 3, 'active' => 1, 'category_id' => $leaf]);
        $app->db()->update('products', ['vendor_id' => $vid, 'approval_status' => 'approved'], ['id' => $pid]);
        $this->loginAsAdmin();
        $this->request('POST', '/yonetim/saticilar/' . $vid . '/kapat', ['reason' => 'Sahte belge', 'confirm' => 'yanlış']);
        $this->assertSame('approved', $app->db()->value('SELECT status FROM vendors WHERE id = ?', [$vid]), 'onay kelimesi olmadan kapanmaz');
        $this->request('POST', '/yonetim/saticilar/' . $vid . '/kapat', ['reason' => 'Sahte belge', 'confirm' => 'KAPAT']);
        $v = $app->db()->first('SELECT * FROM vendors WHERE id = ?', [$vid]);
        $this->assertSame('banned', $v['status']);
        $this->assertSame(1, (int) $v['payout_hold']);
        $this->assertSame(0, (int) $app->db()->value('SELECT active FROM products WHERE id = ?', [$pid]));
        $this->assertContains('Mağazanız kapatıldı', implode(' / ', array_column($app->mailer()->sent, 'subject')));
        $this->assertTrue(null !== $app->container->get('vendors')->approve($vid, 1), 'kapatılan mağaza yeniden onaylanamaz');
        $this->assertSame('banned', $app->db()->value('SELECT status FROM vendors WHERE id = ?', [$vid]));
        $errors = $app->container->get('vendors')->validateApplication(['name' => 'Yeni Ad', 'type' => 'company', 'legal_name' => 'Yeni Ltd.', 'tax_office' => 'Kadıköy', 'tax_number' => '1234567890',
            'contact_name' => 'Ali Veli', 'email' => 'yeni@satici.test', 'phone' => '0532 111 22 33', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Deneme Mah. 1',
            'iban' => 'TR330006100519786457841326', 'iban_holder' => 'Yeni Ltd.', 'password' => 'satici-sifre-123', 'password_confirm' => 'satici-sifre-123', 'contract' => '1'], ['tax_plate' => $this->pdf(), 'signature' => $this->pdf()]);
        $this->assertContains('satış yapılamaz', (string) ($errors['tax_number'] ?? ''), 'kapatılan vergi numarasıyla yeniden başvurulamaz');
        $this->assertSame(1, (int) $app->db()->value("SELECT COUNT(*) FROM vendor_decisions WHERE vendor_id = ? AND decision = 'banned'", [$vid]));
    }

    public function testPayoutHoldExcludesFromPayables(): void
    {
        $app = $this->app();
        [$vid] = $this->seller($app);
        $db = $app->db();
        $db->insert('vendor_ledger', ['vendor_id' => $vid, 'vendor_order_id' => 0, 'order_id' => 0, 'type' => 'sale', 'amount' => 500, 'available_at' => date('Y-m-d H:i:s', time() - 86400),
            'payout_id' => 0, 'ref' => 'test:1', 'note' => 'Satış', 'created_by' => 0, 'created_at' => $db->now()]);
        $ledger = $app->container->get('vendor.ledger');
        $this->assertTrue(in_array($vid, array_map('intval', array_column($ledger->payable(), 'id')), true));
        $this->loginAsAdmin();
        $this->request('POST', '/yonetim/saticilar/' . $vid . '/odeme-bekletme', ['hold' => '1', 'reason' => 'Şüpheli iade']);
        $this->assertFalse(in_array($vid, array_map('intval', array_column($ledger->payable(), 'id')), true));
        $this->assertTrue(null !== $ledger->payout($vid, 100, 'EFT-1', 1), 'bekletilen satıcıya ödeme yapılmaz');
        $this->request('POST', '/yonetim/saticilar/' . $vid . '/odeme-bekletme', ['hold' => '0']);
        $this->assertTrue(in_array($vid, array_map('intval', array_column($ledger->payable(), 'id')), true));
        $this->assertSame(2, (int) $db->value("SELECT COUNT(*) FROM vendor_decisions WHERE vendor_id = ? AND kind = 'payout'", [$vid]));
    }

    public function testBannedWordsBlockSellerProducts(): void
    {
        $app = $this->app();
        $app->settings()->set('vendor.banned_words', "replika\nmuadil");
        [, $leaf] = $this->seller($app);
        $this->login();
        $this->request('POST', '/satici-paneli/urunler/yeni', $this->product($leaf, ['name' => 'Replika saat']));
        $this->assertSame(0, (int) $app->db()->value("SELECT COUNT(*) FROM products WHERE name = 'Replika saat'"));
        $this->assertContains('replika', $this->flash($app));
        $this->request('POST', '/satici-paneli/urunler/yeni', $this->product($leaf, ['name' => 'Saat kayışı']));
        $this->assertSame(1, (int) $app->db()->value("SELECT COUNT(*) FROM products WHERE name = 'Saat kayışı'"), 'kelime parçası (muadilli değil) engellemez');
        $this->assertSame(null, \Sp\Modules\Vendor\Compliance::bannedHit('Replikasyon kiti'), 'kelimenin parçası eşleşmez');
        $this->assertSame('muadil', \Sp\Modules\Vendor\Compliance::bannedHit('MUADİL toner'));
    }

    public function testBulkUploadChecksBannedWordsAndBrands(): void
    {
        $app = $this->app();
        $app->settings()->set('vendor.banned_words', 'replika');
        [, $leaf] = $this->seller($app);
        $db = $app->db();
        $db->insert('brands', ['name' => 'Korumalı', 'slug' => 'korumali', 'description' => '', 'active' => 1, 'restricted' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $this->login();
        $p = sys_get_temp_dir() . '/uyb-' . bin2hex(random_bytes(4)) . '.csv';
        $fh = fopen($p, 'w');
        foreach ([['Model kodu', 'Ürün adı', 'Satıcı stok kodu', 'Barkod', 'Marka', 'Satış fiyatı', 'Stok', 'Desi'],
            ['', 'Replika çanta', 'R-1', '', 'Markam', '100', '1', '1'],
            ['', 'Korumalı ürün', 'K-1', '', 'Korumalı', '100', '1', '1'],
            ['', 'Temiz ürün', 'T-1', '', 'Markam', '100', '1', '1']] as $row) {
            fputcsv($fh, $row, ';');
        }
        fclose($fh);
        $file = ['name' => 'u.csv', 'type' => 'text/csv', 'tmp_name' => $p, 'error' => UPLOAD_ERR_OK, 'size' => filesize($p)];
        $this->request('POST', '/satici-paneli/toplu-islemler', ['tur' => 'urun', 'kategori' => (string) $leaf], [], '', ['file' => $file]);
        $imp = $db->first('SELECT * FROM vendor_imports ORDER BY id DESC LIMIT 1');
        $this->assertSame([3, 1, 2], [(int) $imp['total'], (int) $imp['created'], (int) $imp['failed']]);
        $errs = implode(' ', array_column(json_decode($imp['errors'], true), 'message'));
        $this->assertContains('replika', $errs);
        $this->assertContains('korumalı', mb_strtolower($errs));
    }

    public function testRestrictedBrandNeedsAuthorization(): void
    {
        $app = $this->app();
        [$vid, $leaf] = $this->seller($app);
        $db = $app->db();
        $brand = $db->insert('brands', ['name' => 'Korumalı', 'slug' => 'korumali', 'description' => '', 'active' => 1, 'restricted' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $this->login();
        $this->request('POST', '/satici-paneli/urunler/yeni', $this->product($leaf, ['name' => 'Korumalı ürün', 'brand' => 'Korumalı']));
        $this->assertSame(0, (int) $db->value("SELECT COUNT(*) FROM products WHERE name = 'Korumalı ürün'"));
        $this->assertContains('korumalı', mb_strtolower($this->flash($app)));
        $this->request('POST', '/satici-paneli/belgeler/marka', ['brand' => 'Korumalı', 'role' => 'authorized', 'note' => 'Distribütörüz'], [], '', ['document' => $this->pdf()]);
        $req = $db->first('SELECT * FROM brand_authorizations WHERE vendor_id = ?', [$vid]);
        $this->assertSame('pending', $req['status']);
        $this->assertSame($brand, (int) $req['brand_id']);
        $this->loginAsAdmin();
        $this->assertSame(200, $this->request('GET', '/yonetim/marka-yetkileri')->status);
        $this->assertSame(200, $this->request('GET', '/yonetim/marka-yetkileri/' . $req['id'] . '/belge')->status);
        $this->request('POST', '/yonetim/marka-yetkileri/' . $req['id'], ['decision' => 'reject']);
        $this->assertSame('pending', $db->value('SELECT status FROM brand_authorizations WHERE id = ?', [$req['id']]), 'ret sebebi zorunlu');
        $this->request('POST', '/yonetim/marka-yetkileri/' . $req['id'], ['decision' => 'approve']);
        $this->assertSame('approved', $db->value('SELECT status FROM brand_authorizations WHERE id = ?', [$req['id']]));
        $this->assertContains('Marka yetki başvurunuz: Korumalı', implode(' / ', array_column($app->mailer()->sent, 'subject')));
        $this->login();
        $this->request('POST', '/satici-paneli/urunler/yeni', $this->product($leaf, ['name' => 'Korumalı ürün', 'brand' => 'Korumalı']));
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM products WHERE name = 'Korumalı ürün'"));
        // başka satıcı yetkisiz
        $this->seller($app, 'diger@satici.test', '9876543210');
        $this->login('diger@satici.test');
        $this->request('POST', '/satici-paneli/urunler/yeni', $this->product($leaf, ['name' => 'Yetkisiz ürün', 'brand' => 'Korumalı']));
        $this->assertSame(0, (int) $db->value("SELECT COUNT(*) FROM products WHERE name = 'Yetkisiz ürün'"));
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM vendor_decisions WHERE vendor_id = ? AND kind = 'brand' AND decision = 'approved'", [$vid]));
    }

    public function testExpiredDocumentRestrictsNewProductsUntilRenewed(): void
    {
        $app = $this->app();
        [$vid, $leaf] = $this->seller($app);
        $db = $app->db();
        $doc = (int) $db->value("SELECT id FROM vendor_documents WHERE vendor_id = ? AND kind = 'tax_plate'", [$vid]);
        $this->loginAsAdmin();
        $this->request('POST', "/yonetim/saticilar/$vid/belge/$doc/sure", ['expires_at' => date('Y-m-d', time() + 10 * 86400)]);
        $this->assertSame(1, $app->container->get('vendor.compliance')->scanDocuments(), 'yaklaşan süre için hatırlatma');
        $this->assertSame(0, $app->container->get('vendor.compliance')->scanDocuments(), 'hatırlatma bir kez');
        $this->assertContains('Belgenizin süresi doluyor', implode(' / ', array_column($app->mailer()->sent, 'subject')));
        $db->update('vendor_documents', ['expires_at' => date('Y-m-d', time() - 86400)], ['id' => $doc]);
        $app->container->get('vendor.compliance')->scanDocuments();
        $this->assertSame(1, (int) $db->value('SELECT docs_expired FROM vendors WHERE id = ?', [$vid]));
        $this->login();
        $dash = $this->request('GET', '/satici-paneli');
        $this->assertContains('Süresi geçen belgeniz var', $dash->body);
        $this->request('POST', '/satici-paneli/urunler/yeni', $this->product($leaf));
        $this->assertSame(0, (int) $db->value("SELECT COUNT(*) FROM products WHERE name = 'Kahve makinesi'"));
        $this->assertSame(200, $this->request('GET', '/satici-paneli/belgeler')->status);
        $this->request('POST', '/satici-paneli/belgeler', ['kind' => 'tax_plate'], [], '', ['document' => $this->pdf()]);
        $this->assertSame(0, (int) $db->value('SELECT docs_expired FROM vendors WHERE id = ?', [$vid]), 'yeni belge kısıtı kaldırır');
        $this->assertSame(1, (int) $db->value('SELECT replaced FROM vendor_documents WHERE id = ?', [$doc]));
        $this->assertTrue(in_array('yonetim@test.local', array_column($app->mailer()->sent, 'to'), true));
        $this->request('POST', '/satici-paneli/urunler/yeni', $this->product($leaf));
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM products WHERE name = 'Kahve makinesi'"));
    }
}
