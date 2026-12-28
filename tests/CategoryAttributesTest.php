<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\App;

final class CategoryAttributesTest extends TestCase
{
    private function app(array $extra = []): App
    {
        return $this->installedApp(array_merge(['system', 'media', 'catalog', 'storefront', 'shop'], $extra));
    }

    /** @return array{0: int, 1: int, 2: int} ana kategori, iki alt kategori */
    private function tree(App $app): array
    {
        $root = (int) $app->db()->value("SELECT id FROM categories WHERE name = 'Küçük Ev Aletleri'");
        $kids = array_map('intval', array_column($app->db()->all('SELECT id FROM categories WHERE parent_id = ? ORDER BY id', [$root]), 'id'));
        return [$root, $kids[0], $kids[1]];
    }

    public function testInheritanceValidationAndSpecs(): void
    {
        $app = $this->app();
        [$root, $air, $purifier] = $this->tree($app);
        $attrs = $app->container->get('catalog.attributes');
        $renk = $attrs->save(['category_id' => $root, 'name' => 'Renk', 'type' => 'select', 'options' => "Siyah\nBeyaz\nKırmızı", 'required' => '1', 'variant' => '1', 'filterable' => '1']);
        $this->assertTrue(is_int($renk));
        $kap = $attrs->save(['category_id' => $air, 'name' => 'Kapasite', 'type' => 'number', 'unit' => 'L', 'filterable' => '1', 'sort' => '2']);
        $this->assertSame('Listeden seçimli özellikte en az bir değer yazın.', $attrs->save(['category_id' => $air, 'name' => 'Boş', 'type' => 'select', 'options' => '']));
        $this->assertSame('Bu kategoride aynı adlı bir özellik zaten var.', $attrs->save(['category_id' => $root, 'name' => 'renk', 'type' => 'text']));

        $list = $attrs->forCategory($air);
        $this->assertSame(['Renk', 'Kapasite'], array_column($list, 'name'));
        $this->assertTrue($list[0]['inherited']);
        $this->assertSame(['Renk'], array_column($attrs->forCategory($purifier), 'name'), 'kardeş kategoriye geçmez');
        // alt kategori aynı adlı özelliği yeniden tanımlarsa alttaki geçerli
        $attrs->save(['category_id' => $purifier, 'name' => 'Renk', 'type' => 'select', 'options' => "Gri\nBeyaz", 'filterable' => '1']);
        $this->assertSame(['Gri', 'Beyaz'], $attrs->forCategory($purifier)[0]['options']);

        [$vals, $errors] = $attrs->validate($air, [$kap => '5,5']);
        $this->assertSame(['Renk zorunlu.'], $errors);
        [$vals, $errors] = $attrs->validate($air, [$renk => 'Mor', $kap => '5,5']);
        $this->assertContains('listede olmayan', implode(' ', $errors));
        [$vals, $errors] = $attrs->validate($air, [$renk => 'Siyah', $kap => '5.50']);
        $this->assertSame([], $errors);
        $this->assertSame([$renk => ['Siyah'], $kap => ['5,5']], $vals);

        $this->assertFalse($attrs->isLeaf($root));
        $this->assertTrue($attrs->isLeaf($air));

        $pid = $app->container->get('catalog')->save(['name' => 'Airfryer A', 'price' => 2000, 'stock' => 3, 'category_id' => $air, 'active' => 1,
            'specs' => [['k' => 'Garanti', 'v' => '2 yıl'], ['k' => 'Renk', 'v' => 'eski']]]);
        $attrs->saveValues($pid, $air, $vals);
        $specs = $app->container->get('catalog')->find($pid)['specs'];
        $this->assertSame([['k' => 'Renk', 'v' => 'Siyah'], ['k' => 'Kapasite', 'v' => '5,5 L'], ['k' => 'Garanti', 'v' => '2 yıl']], $specs);
        $page = $this->request('GET', '/urun/' . $app->db()->value('SELECT slug FROM products WHERE id = ?', [$pid]));
        $this->assertContains('5,5 L', $page->body);
    }

    public function testListingFacetsAndFilter(): void
    {
        $app = $this->app();
        [$root, $air] = $this->tree($app);
        $attrs = $app->container->get('catalog.attributes');
        $renk = $attrs->save(['category_id' => $root, 'name' => 'Renk', 'type' => 'select', 'options' => "Siyah\nKırmızı", 'filterable' => '1']);
        $gizli = $attrs->save(['category_id' => $root, 'name' => 'İç kod', 'type' => 'text']);   // filtrede görünmez
        $catalog = $app->container->get('catalog');
        $a = $catalog->save(['name' => 'Siyah Fritöz', 'price' => 1000, 'stock' => 2, 'category_id' => $air, 'active' => 1]);
        $b = $catalog->save(['name' => 'Kırmızı Fritöz', 'price' => 1100, 'stock' => 2, 'category_id' => $air, 'active' => 1]);
        $attrs->saveValues($a, $air, [$renk => ['Siyah'], $gizli => ['X1']]);
        $attrs->saveValues($b, $air, [$renk => ['Kırmızı']]);

        $facets = $attrs->facets($root);
        $this->assertSame(1, count($facets));
        $this->assertSame([['value' => 'Siyah', 'slug' => 'siyah', 'count' => 1], ['value' => 'Kırmızı', 'slug' => 'kirmizi', 'count' => 1]], $facets[0]['values']);

        $slug = $app->db()->value('SELECT slug FROM categories WHERE id = ?', [$root]);
        $page = $this->request('GET', '/kategori/' . $slug);
        $this->assertContains('name="oz[renk][]"', $page->body);
        $this->assertNotContains('İç kod', $page->body);
        $filtered = $this->request('GET', '/kategori/' . $slug . '?oz[renk][]=kirmizi&sirala=ucuz');
        $this->assertSame(200, $filtered->status);
        $this->assertContains('Kırmızı Fritöz', $filtered->body);
        $this->assertNotContains('Siyah Fritöz', $filtered->body);
        $this->assertContains('name="oz[renk][]" value="kirmizi"', $filtered->body, 'sıralama formu filtreyi taşır');
        // bilinmeyen özellik ya da değer yok sayılmaz, sonuç boş döner; bilinmeyen özellik adı yok sayılır
        $this->assertContains('Siyah Fritöz', $this->request('GET', '/kategori/' . $slug . '?oz[yok][]=x')->body);
    }

    public function testAdminScreensAndProductForm(): void
    {
        $app = $this->app();
        [$root, $air] = $this->tree($app);
        $this->loginAsAdmin();
        $this->assertSame(200, $this->request('GET', '/yonetim/kategori-ozellikleri')->status);
        $this->request('POST', '/yonetim/kategori-ozellikleri', ['category_id' => (string) $root, 'name' => 'Renk', 'type' => 'select', 'options' => "Siyah\r\nBeyaz", 'required' => '1', 'filterable' => '1']);
        $aid = (int) $app->db()->value("SELECT id FROM category_attributes WHERE slug = 'renk'");
        $this->assertTrue($aid > 0);
        $this->assertContains('üst kategoriden geliyor', $this->request('GET', '/yonetim/kategori-ozellikleri?kategori=' . $air)->body);
        $fields = $this->request('GET', '/yonetim/kategori-ozellikleri/alanlar/' . $air);
        $this->assertContains('name="attr[' . $aid . ']"', $fields->body);

        // ürün yalnızca en alt kategoriye
        $r = $this->request('POST', '/yonetim/urunler/yeni', ['name' => 'Kök Ürün', 'price' => '100', 'category_id' => (string) $root]);
        $this->assertContains('en alt kategoriyi', implode(' ', array_column($app->session()->takeFlash(), 'message')));
        $this->assertSame(0, (int) $app->db()->value("SELECT COUNT(*) FROM products WHERE name = 'Kök Ürün'"));

        $this->request('POST', '/yonetim/urunler/yeni', ['name' => 'Fritöz B', 'price' => '100', 'stock' => '3', 'category_id' => (string) $air, 'attr_present' => '1', 'attr' => [$aid => 'Beyaz']]);
        $pid = (int) $app->db()->value("SELECT id FROM products WHERE name = 'Fritöz B'");
        $this->assertSame(['Beyaz'], $app->container->get('catalog.attributes')->valuesFor($pid)[$aid] ?? []);
        $this->assertContains('Kategori özellikleri', $this->request('GET', '/yonetim/urunler/' . $pid)->body);

        $this->request('POST', '/yonetim/kategori-ozellikleri/' . $aid . '/sil');
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM product_attribute_values'));
    }

    public function testSellerFormRequiresLeafAndAttributes(): void
    {
        $app = $this->app(['shipping', 'vendor']);
        [$root, $air] = $this->tree($app);
        $aid = $app->container->get('catalog.attributes')->save(['category_id' => $root, 'name' => 'Renk', 'type' => 'select', 'options' => "Siyah\nBeyaz", 'required' => '1', 'filterable' => '1']);
        $vendors = $app->container->get('vendors');
        $pdf = function () {
            $p = sys_get_temp_dir() . '/ca-' . bin2hex(random_bytes(4)) . '.pdf';
            file_put_contents($p, "%PDF-1.4\n%%EOF\n");
            return ['name' => 'b.pdf', 'type' => 'application/pdf', 'tmp_name' => $p, 'error' => UPLOAD_ERR_OK, 'size' => filesize($p)];
        };
        $vid = $vendors->apply(['name' => 'Ev Dükkanı', 'type' => 'sole', 'legal_name' => 'Ali Veli', 'tax_office' => 'Kadıköy', 'tax_number' => '12345678901',
            'contact_name' => 'Ali Veli', 'email' => 'ev@satici.test', 'phone' => '0532', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'A',
            'iban' => 'TR330006100519786457841326', 'iban_holder' => 'Ali Veli', 'password' => 'satici-sifre-123'], ['tax_plate' => $pdf(), 'signature' => $pdf()], '127.0.0.1');
        $vendors->approve($vid, 1);
        $app->settings()->set('vendor.two_factor', '0');
        $this->request('POST', '/satici-paneli/giris', ['email' => 'ev@satici.test', 'password' => 'satici-sifre-123']);
        $form = $this->request('GET', '/satici-paneli/urunler/yeni');
        $this->assertContains('value="' . $root . '"  disabled', $form->body);
        $this->assertContains('name="attr[' . $aid . ']"', $this->request('GET', '/satici-paneli/urunler/ozellikler/' . $air)->body);

        $post = ['name' => 'Fritöz S', 'price' => '900', 'stock' => '2', 'category_id' => (string) $root];
        $this->request('POST', '/satici-paneli/urunler/yeni', $post);
        $this->assertSame(0, (int) $app->db()->value("SELECT COUNT(*) FROM products WHERE name = 'Fritöz S'"), 'üst kategoriye eklenemez');
        $this->request('POST', '/satici-paneli/urunler/yeni', ['category_id' => (string) $air] + $post);
        $this->assertSame(0, (int) $app->db()->value("SELECT COUNT(*) FROM products WHERE name = 'Fritöz S'"), 'zorunlu özellik boş');
        $this->assertContains('Renk zorunlu', implode(' ', array_column($app->session()->takeFlash(), 'message')));
        $this->request('POST', '/satici-paneli/urunler/yeni', ['category_id' => (string) $air, 'attr' => [$aid => 'Siyah']] + $post);
        $pid = (int) $app->db()->value("SELECT id FROM products WHERE name = 'Fritöz S'");
        $this->assertTrue($pid > 0);
        $this->assertSame(['Siyah'], $app->container->get('catalog.attributes')->valuesFor($pid)[$aid]);
        $this->assertContains('value="Siyah" selected', $this->request('GET', '/satici-paneli/urunler/' . $pid)->body);
    }
}
