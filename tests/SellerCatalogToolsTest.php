<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\App;
use Sp\Modules\Importer\Reader\XlsxSource;

/** Satıcı ürün araçları: varyant, yeniden onay, arşiv ve silme, ürün güvenliği bilgisi, tatil modu, Excel ile toplu yükleme ve fiyat-stok. */
final class SellerCatalogToolsTest extends TestCase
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
        $p = sys_get_temp_dir() . '/ct-' . bin2hex(random_bytes(4)) . '.pdf';
        file_put_contents($p, "%PDF-1.4\n%%EOF\n");
        return ['name' => 'b.pdf', 'type' => 'application/pdf', 'tmp_name' => $p, 'error' => UPLOAD_ERR_OK, 'size' => filesize($p)];
    }

    /** Onaylı satıcı, giriş yapmış; varyantlı yaprak kategori. @return array{0: int, 1: int, 2: int} [satıcı, yaprak kategori, renk özelliği] */
    private function seller(App $app): array
    {
        $vendors = $app->container->get('vendors');
        $id = $vendors->apply(['name' => 'Araç Mağaza', 'type' => 'company', 'legal_name' => 'Araç Ticaret Ltd. Şti.', 'tax_office' => 'Kadıköy', 'tax_number' => '1234567890',
            'contact_name' => 'Ali Veli', 'email' => 'arac@satici.test', 'phone' => '0532 111 22 33', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Deneme Mah. 1',
            'iban' => 'TR330006100519786457841326', 'iban_holder' => 'Araç Ticaret Ltd. Şti.', 'password' => 'satici-sifre-123'], ['tax_plate' => $this->pdf(), 'signature' => $this->pdf()], '127.0.0.1');
        $vendors->approve($id, 1);
        $root = (int) $app->db()->value("SELECT id FROM categories WHERE name = 'Küçük Ev Aletleri'");
        $leaf = (int) $app->db()->value('SELECT id FROM categories WHERE parent_id = ? ORDER BY id LIMIT 1', [$root]);
        $attrs = $app->container->get('catalog.attributes');
        $renk = (int) $attrs->save(['category_id' => $leaf, 'name' => 'Renk', 'type' => 'select', 'options' => "Siyah\nBeyaz\nKırmızı", 'required' => '1', 'variant' => '1', 'filterable' => '1']);
        $attrs->save(['category_id' => $leaf, 'name' => 'Güç', 'type' => 'number', 'unit' => 'W', 'filterable' => '1']);
        $this->request('POST', '/satici-paneli/giris', ['email' => 'arac@satici.test', 'password' => 'satici-sifre-123']);
        return [$id, $leaf, $renk];
    }

    private function approve(App $app, int $pid): void
    {
        $this->loginAsAdmin();
        $this->request('POST', '/yonetim/satici-urunleri/' . $pid . '/onayla');
        $this->request('POST', '/satici-paneli/giris', ['email' => 'arac@satici.test', 'password' => 'satici-sifre-123']);
    }

    private function base(int $leaf, array $extra = []): array
    {
        return $extra + ['name' => 'Fritöz', 'category_id' => (string) $leaf, 'price' => '1000', 'stock' => '5', 'vat_rate' => '20', 'brand' => 'Markam'];
    }

    public function testSellerVariantProduct(): void
    {
        $app = $this->app();
        [, $leaf, $renk] = $this->seller($app);
        $bad = $this->request('POST', '/satici-paneli/urunler/yeni', $this->base($leaf, ['options' => [['name' => 'Renk', 'values' => 'Siyah, Mor']], 'generate_variants' => '1']));
        $this->assertSame(302, $bad->status);
        $this->assertSame(0, (int) $app->db()->value("SELECT COUNT(*) FROM products WHERE name = 'Fritöz'"), 'listede olmayan varyant değeri');
        $this->assertContains('listede olmayan', implode(' ', array_column($app->session()->takeFlash(), 'message')));

        $this->request('POST', '/satici-paneli/urunler/yeni', $this->base($leaf, ['options' => [['name' => 'Renk', 'values' => 'Siyah, Beyaz']], 'generate_variants' => '1']));
        $pid = (int) $app->db()->value("SELECT id FROM products WHERE name = 'Fritöz'");
        $p = $app->container->get('catalog')->find($pid);
        $this->assertSame(['Siyah', 'Beyaz'], array_column(array_column($p['variants'], 'options'), 'Renk'));
        $this->assertSame(['Siyah', 'Beyaz'], $app->container->get('catalog.attributes')->valuesFor($pid)[$renk], 'renk filtresi için iki değer');
        $form = $this->request('GET', '/satici-paneli/urunler/' . $pid);
        $this->assertContains('variants[1][stock]', $form->body);
        $this->assertContains('varyant oluşturan özellikler', $form->body);
        $vars = [];
        foreach ($p['variants'] as $i => $v) {
            $vars[] = ['id' => (string) $v['id'], 'options' => json_encode($v['options'], JSON_UNESCAPED_UNICODE), 'barcode' => '869000000' . (100 + $i), 'price' => $i ? '1100' : '', 'stock' => (string) (3 + $i), 'active' => '1'];
        }
        $this->request('POST', '/satici-paneli/urunler/' . $pid, $this->base($leaf, ['options' => [['name' => 'Renk', 'values' => 'Siyah, Beyaz']], 'variants' => $vars]));
        $p = $app->container->get('catalog')->find($pid);
        $this->assertSame(7, (int) $p['stock'], 'toplam stok varyantlardan');
        $this->assertSame(1100.0, (float) $p['variants'][1]['price']);
        // seçenekten çıkarılan değerin varyantı silinir
        $this->request('POST', '/satici-paneli/urunler/' . $pid, $this->base($leaf, ['options' => [['name' => 'Renk', 'values' => 'Siyah']], 'variants' => $vars]));
        $this->assertSame(1, count($app->container->get('catalog')->find($pid)['variants']));
    }

    public function testReapprovalArchiveDeleteAndSafetyInfo(): void
    {
        $app = $this->app();
        [, $leaf] = $this->seller($app);
        $this->request('POST', '/satici-paneli/urunler/yeni', $this->base($leaf, ['attr' => [], 'options' => [['name' => 'Renk', 'values' => 'Siyah']], 'origin' => 'Türkiye',
            'manufacturer' => 'Üretici A.Ş., İstanbul', 'safety_info' => 'Çocukların ulaşamayacağı yerde saklayın.']));
        $pid = (int) $app->db()->value("SELECT id FROM products WHERE name = 'Fritöz'");
        $this->approve($app, $pid);
        $p = $app->db()->first('SELECT * FROM products WHERE id = ?', [$pid]);
        $this->assertSame(1, (int) $p['active']);
        $this->assertTrue($p['approved_at'] !== null);
        $page = $this->request('GET', '/urun/' . $p['slug']);
        $this->assertContains('Ürün güvenliği bilgileri', $page->body);
        $this->assertContains('Çocukların ulaşamayacağı yerde saklayın.', $page->body);

        // yalnız fiyat değişti: onaya gitmez
        $keep = ['options' => [['name' => 'Renk', 'values' => 'Siyah']], 'active' => '1', 'origin' => 'Türkiye', 'manufacturer' => 'Üretici A.Ş., İstanbul'];
        $this->request('POST', '/satici-paneli/urunler/' . $pid, $this->base($leaf, $keep + ['price' => '990']));
        $this->assertSame('approved', $app->db()->value('SELECT approval_status FROM products WHERE id = ?', [$pid]));
        // ad değişti: düzenleme onaya gider, ürün satışta kalır
        $this->request('POST', '/satici-paneli/urunler/' . $pid, $this->base($leaf, $keep + ['name' => 'Yağsız Fritöz', 'price' => '990']));
        $p = $app->db()->first('SELECT * FROM products WHERE id = ?', [$pid]);
        $this->assertSame('pending', $p['approval_status']);
        $this->assertSame(1, (int) $p['active']);
        $this->loginAsAdmin();
        $this->assertContains('Düzenleme, yayında', $this->request('GET', '/yonetim/satici-urunleri?durum=pending')->body);
        $this->request('POST', '/satici-paneli/giris', ['email' => 'arac@satici.test', 'password' => 'satici-sifre-123']);

        // arşiv
        $this->request('POST', '/satici-paneli/urunler/' . $pid . '/arsiv');
        $p = $app->db()->first('SELECT * FROM products WHERE id = ?', [$pid]);
        $this->assertSame([1, 0], [(int) $p['vendor_archived'], (int) $p['active']]);
        $this->assertFalse(str_contains($this->request('GET', '/satici-paneli/urunler')->body, 'Yağsız Fritöz'), 'arşivdeki ürün ana listede yok');
        $this->assertContains('Yağsız Fritöz', $this->request('GET', '/satici-paneli/urunler?durum=arsiv')->body);
        $this->request('POST', '/satici-paneli/urunler/' . $pid . '/arsiv');
        $this->assertSame(0, (int) $app->db()->value('SELECT vendor_archived FROM products WHERE id = ?', [$pid]));
        // siparişi olan ürün silinmez
        $app->db()->insert('order_items', ['order_id' => 999, 'product_id' => $pid, 'name' => 'x', 'qty' => 1, 'unit_price' => 1, 'line_total' => 1]);
        $this->request('POST', '/satici-paneli/urunler/' . $pid . '/sil');
        $this->assertTrue((bool) $app->db()->value('SELECT id FROM products WHERE id = ?', [$pid]));
        $app->db()->delete('order_items', ['product_id' => $pid]);
        $this->request('POST', '/satici-paneli/urunler/' . $pid . '/sil');
        $this->assertFalse((bool) $app->db()->value('SELECT id FROM products WHERE id = ?', [$pid]));
    }

    public function testVacationMode(): void
    {
        $app = $this->app();
        [$vid, $leaf] = $this->seller($app);
        $this->request('POST', '/satici-paneli/urunler/yeni', $this->base($leaf, ['options' => [['name' => 'Renk', 'values' => 'Siyah']]]));
        $pid = (int) $app->db()->value("SELECT id FROM products WHERE name = 'Fritöz'");
        $this->approve($app, $pid);
        $until = date('Y-m-d', strtotime('+3 days'));
        $this->request('POST', '/satici-paneli/magaza', ['vacation' => '1', 'vacation_until' => $until, 'vacation_note' => 'Yıllık izindeyiz', 'ship_days' => '2']);
        $p = $app->db()->first('SELECT active, vacation_hidden FROM products WHERE id = ?', [$pid]);
        $this->assertSame([0, 1], [(int) $p['active'], (int) $p['vacation_hidden']]);
        $slug = (string) $app->db()->value('SELECT slug FROM vendors WHERE id = ?', [$vid]);
        $this->assertContains('Yıllık izindeyiz', $this->request('GET', '/magaza/' . $slug)->body);
        // süre geçince kendiliğinden biter
        $app->db()->update('vendors', ['vacation_until' => date('Y-m-d', strtotime('-1 day'))], ['id' => $vid]);
        $this->assertSame(1, $app->container->get('vendors')->endExpiredVacations());
        $p = $app->db()->first('SELECT active, vacation_hidden FROM products WHERE id = ?', [$pid]);
        $this->assertSame([1, 0], [(int) $p['active'], (int) $p['vacation_hidden']]);
        $this->assertSame('Tatil en fazla 60 gün olabilir.', $app->container->get('vendors')->setVacation($vid, date('Y-m-d', strtotime('+90 days'))));
    }

    private function csv(array $rows): array
    {
        $p = sys_get_temp_dir() . '/bulk-' . bin2hex(random_bytes(4)) . '.csv';
        $fh = fopen($p, 'w');
        foreach ($rows as $r) {
            fputcsv($fh, $r, ';');
        }
        fclose($fh);
        return ['name' => 'urunler.csv', 'type' => 'text/csv', 'tmp_name' => $p, 'error' => UPLOAD_ERR_OK, 'size' => filesize($p)];
    }

    public function testBulkUploadAndPriceStock(): void
    {
        $app = $this->app();
        [$vid, $leaf] = $this->seller($app);
        $tpl = $this->request('GET', '/satici-paneli/toplu-islemler/sablon?kategori=' . $leaf);
        $this->assertSame(200, $tpl->status);
        $this->assertSame('PK', substr($tpl->body, 0, 2), 'xlsx dosyası');
        $tmp = sys_get_temp_dir() . '/tpl-' . bin2hex(random_bytes(4)) . '.xlsx';
        file_put_contents($tmp, $tpl->body);
        $header = array_keys(iterator_to_array((new XlsxSource($tmp))->items(), false)[0]);
        $this->assertContains('Renk [varyant] *', implode('|', $header));
        $this->assertContains('Güç (W)', implode('|', $header));

        $h = ['Model kodu', 'Ürün adı', 'Satıcı stok kodu', 'Barkod', 'Marka', 'Satış fiyatı', 'Stok', 'Desi', 'Renk [varyant] *', 'Güç (W)'];
        $file = $this->csv([$h,
            ['FR-1', 'Toplu Fritöz', 'FR1-S', '8690000000101', 'Markam', '1500', '4', '5', 'Siyah', '1500'],
            ['FR-1', 'Toplu Fritöz', 'FR1-B', '8690000000102', 'Markam', '1600', '2', '5', 'Beyaz', '1500'],
            ['', 'Tek Ürün', 'TEK-1', '8690000000103', 'Markam', '300', '9', '1', 'Kırmızı', ''],
            ['', 'Fiyatsız', 'BOS-1', '', 'Markam', '', '1', '1', 'Siyah', ''],
            ['', 'Renksiz', 'RNK-1', '', 'Markam', '100', '1', '1', '', ''],
        ]);
        $up = $this->request('POST', '/satici-paneli/toplu-islemler', ['tur' => 'urun', 'kategori' => (string) $leaf], [], '', ['file' => $file]);
        $this->assertSame(302, $up->status);
        $imp = $app->db()->first('SELECT * FROM vendor_imports ORDER BY id DESC LIMIT 1');
        $this->assertSame([5, 2, 0, 2], [(int) $imp['total'], (int) $imp['created'], (int) $imp['updated'], (int) $imp['failed']]);
        $errs = implode(' ', array_column(json_decode($imp['errors'], true), 'message'));
        $this->assertContains('Satış fiyatı', $errs);
        $this->assertContains('Renk zorunlu', $errs);
        $pid = (int) $app->db()->value("SELECT id FROM products WHERE name = 'Toplu Fritöz' AND vendor_id = ?", [$vid]);
        $p = $app->container->get('catalog')->find($pid);
        $this->assertSame(2, count($p['variants']));
        $this->assertSame(6, (int) $p['stock']);
        $this->assertSame(1600.0, (float) $p['variants'][1]['price']);
        $this->assertSame('pending', $app->db()->value('SELECT approval_status FROM products WHERE id = ?', [$pid]));
        $this->assertContains('Fiyatsız', $this->request('GET', '/satici-paneli/toplu-islemler?rapor=' . $imp['id'])->body);

        // aynı model koduyla yeniden yükleme günceller (yeni ürün açmaz)
        $file = $this->csv([$h, ['FR-1', 'Toplu Fritöz', 'FR1-S', '8690000000101', 'Markam', '1450', '10', '5', 'Siyah', '1500'],
            ['FR-1', 'Toplu Fritöz', 'FR1-B', '8690000000102', 'Markam', '1450', '1', '5', 'Beyaz', '1500']]);
        $this->request('POST', '/satici-paneli/toplu-islemler', ['tur' => 'urun', 'kategori' => (string) $leaf], [], '', ['file' => $file]);
        $this->assertSame(1, (int) $app->db()->value("SELECT COUNT(*) FROM products WHERE name = 'Toplu Fritöz'"));
        $this->assertSame(11, (int) $app->db()->value('SELECT stock FROM products WHERE id = ?', [$pid]));

        // fiyat-stok listesi
        $list = $this->request('GET', '/satici-paneli/toplu-islemler/fiyat-stok');
        $this->assertSame('PK', substr($list->body, 0, 2));
        file_put_contents($tmp, $list->body);
        $rows = iterator_to_array((new XlsxSource($tmp))->items(), false);
        $this->assertSame(3, count($rows), 'iki varyant + tek ürün');
        $tek = (int) $app->db()->value("SELECT id FROM products WHERE name = 'Tek Ürün'");
        $v2 = (int) $p['variants'][1]['id'];
        $other = (int) $app->container->get('catalog')->save(['name' => 'Başkasının', 'price' => 5, 'stock' => 1, 'active' => 1]);
        $file = $this->csv([['Ürün no', 'Varyant no', 'Satıcı stok kodu', 'Barkod', 'Ürün adı', 'Varyant', 'Satış fiyatı', 'Stok'],
            [(string) $tek, '', 'TEK-1', '', 'Tek Ürün', '', '275,50', '20'],
            [(string) $pid, (string) $v2, '', '', 'Toplu Fritöz', 'Beyaz', '1500', '7'],
            [(string) $other, '', '', '', 'Başkasının', '', '1', '1']]);
        $file['name'] = 'fiyat.csv';
        $this->request('POST', '/satici-paneli/toplu-islemler', ['tur' => 'fiyat'], [], '', ['file' => $file]);
        $this->assertSame([275.5, 20], [(float) $app->db()->value('SELECT price FROM products WHERE id = ?', [$tek]), (int) $app->db()->value('SELECT stock FROM products WHERE id = ?', [$tek])]);
        $this->assertSame(7, (int) $app->db()->value('SELECT stock FROM product_variants WHERE id = ?', [$v2]));
        $this->assertSame(17, (int) $app->db()->value('SELECT stock FROM products WHERE id = ?', [$pid]));
        $this->assertSame(5.0, (float) $app->db()->value('SELECT price FROM products WHERE id = ?', [$other]), 'başka satıcının ürünü değişmez');
        $imp = $app->db()->first('SELECT * FROM vendor_imports ORDER BY id DESC LIMIT 1');
        $this->assertSame([3, 2, 1], [(int) $imp['total'], (int) $imp['updated'], (int) $imp['failed']]);
    }
}
