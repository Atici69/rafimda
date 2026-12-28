<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\App;
use Sp\Modules\Feeds\CategoryMatcher;
use Sp\Modules\Feeds\Feeds;
use Sp\Modules\Feeds\OutFeed;
use Sp\Modules\Importer\Reader\FileKind;

/** Ürün aktarma merkezi: satıcının sitesinden/dosyasından Rafımda'ya ve Rafımda'dan satıcının sitesine. */
final class FeedsTest extends TestCase
{
    private int $a = 0;
    private int $b = 0;

    private function market(): App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'shipping', 'vendor', 'importer', 'feeds']);
        $db = $app->db();
        $db->query('DELETE FROM categories');
        $tree = ['Kadın' => ['Giyim' => ['Elbise', 'Tişört'], 'Çanta' => ['Omuz Çantası']], 'Erkek' => ['Giyim' => ['Tişört', 'Gömlek']], 'Ev' => ['Mutfak' => ['Termos', 'Kupa']]];
        foreach ($tree as $a => $subs) {
            $x = $this->cat($app, $a, 0);
            foreach ($subs as $b => $leaves) {
                $y = $this->cat($app, $b, $x);
                foreach ($leaves as $l) {
                    $this->cat($app, $l, $y);
                }
            }
        }
        $app->container->get('catalog')->flush();
        $this->a = $this->vendor($app, 'Ayşe Butik', 'a@satici.test');
        $this->b = $this->vendor($app, 'Bora Store', 'b@satici.test');
        return $app;
    }

    private function cat(App $app, string $name, int $parent): int
    {
        return $app->db()->insert('categories', ['parent_id' => $parent, 'name' => $name, 'slug' => $app->container->get('catalog')->uniqueSlug('categories', slugify($name)), 'active' => 1]);
    }

    private function catId(App $app, string $label): int
    {
        return (int) array_search($label, $this->feeds($app)->matcher()->labels(), true);
    }

    private function vendor(App $app, string $name, string $email): int
    {
        $db = $app->db();
        $id = $db->insert('vendors', ['slug' => slugify($name), 'name' => $name, 'status' => 'approved', 'email' => $email, 'contact_name' => $name, 'invite_code' => strtoupper(substr(md5($name), 0, 8))]);
        $db->insert('vendor_users', ['vendor_id' => $id, 'email' => $email, 'password' => password_hash('satici-sifre-123', PASSWORD_DEFAULT), 'name' => $name, 'role' => 'owner', 'active' => 1]);
        return $id;
    }

    private function feeds(App $app): Feeds
    {
        return $app->container->get('feeds');
    }

    private function login(App $app, string $email): void
    {
        $app->settings()->set('vendor.two_factor', '0');
        $r = $this->request('POST', '/satici-paneli/giris', ['email' => $email, 'password' => 'satici-sifre-123']);
        $this->assertSame(302, $r->status);
    }

    private function file(string $content): string
    {
        $f = tempnam(sys_get_temp_dir(), 'feed');
        file_put_contents($f, $content);
        return $f;
    }

    private function load(App $app, int $vendor, string $content, array $options = [], string $url = ''): int
    {
        $imp = $app->container->get('importer');
        if ($url !== '') {
            $app->container->instance('importer.downloader', fn($u, $dest) => file_put_contents($dest, $GLOBALS['feed_body']));
            $GLOBALS['feed_body'] = $content;
        }
        $id = $this->feeds($app)->create($vendor, 'Test', $url, $url === '' ? $imp->storeLocal($this->file($content), 'auto') : '');
        if ($options) {
            $imp->saveSource(['options' => $options + $imp->source($id)['options']], $id);
        }
        $this->feeds($app)->analyze($id);
        return $id;
    }

    private function run2(App $app, int $id): array
    {
        return $app->container->get('importer')->runNow($id);
    }

    private function ticimax(string $qty = '3'): string
    {
        return '<?xml version="1.0" encoding="utf-8"?><Root><Urunler>'
            . '<Urun><UrunKartiID>101</UrunKartiID><UrunAdi><![CDATA[Çiçekli Kadın Elbise]]></UrunAdi><OnYazi>Yazlık</OnYazi><Aciklama><![CDATA[<p>Şık <b>elbise</b></p>]]></Aciklama><Marka>Şıklık</Marka>'
            . '<KategoriTree>Kadın Giyim/Elbiseler</KategoriTree><Resimler><Resim>https://cdn.example.com/1.jpg</Resim><Resim>https://cdn.example.com/2.jpg</Resim></Resimler>'
            . '<UrunSecenek>'
            . '<Secenek><VaryasyonID>1</VaryasyonID><StokKodu>EL-S</StokKodu><Barkod>8690000000101</Barkod><StokAdedi>' . $qty . '</StokAdedi><AlisFiyati>90,00</AlisFiyati><SatisFiyati>300,00</SatisFiyati><IndirimliFiyat>240,00</IndirimliFiyat><KDVDahil>false</KDVDahil><KdvOrani>10</KdvOrani><ParaBirimi>TL</ParaBirimi><EkSecenekOzellik><Ozellik Tanim="Beden" Deger="S">S</Ozellik></EkSecenekOzellik></Secenek>'
            . '<Secenek><VaryasyonID>2</VaryasyonID><StokKodu>EL-M</StokKodu><Barkod>8690000000102</Barkod><StokAdedi>5</StokAdedi><AlisFiyati>90,00</AlisFiyati><SatisFiyati>320,00</SatisFiyati><IndirimliFiyat>0</IndirimliFiyat><KDVDahil>false</KDVDahil><KdvOrani>10</KdvOrani><ParaBirimi>TL</ParaBirimi><EkSecenekOzellik><Ozellik Tanim="Beden" Deger="M">M</Ozellik></EkSecenekOzellik></Secenek>'
            . '</UrunSecenek></Urun>'
            . '<Urun><UrunKartiID>102</UrunKartiID><UrunAdi>Çelik Termos</UrunAdi><Aciklama>Sıcak tutar</Aciklama><Marka>Emsan</Marka><KategoriTree>Termoslar</KategoriTree><Resimler><Resim>https://cdn.example.com/t.jpg</Resim></Resimler>'
            . '<UrunSecenek><Secenek><VaryasyonID>3</VaryasyonID><StokKodu>TRM</StokKodu><Barkod>8690000000103</Barkod><StokAdedi>7</StokAdedi><SatisFiyati>100,00</SatisFiyati><IndirimliFiyat>0</IndirimliFiyat><KDVDahil>false</KDVDahil><KdvOrani>20</KdvOrani><ParaBirimi>TL</ParaBirimi></Secenek></UrunSecenek></Urun>'
            . '</Urunler></Root>';
    }

    public function testNestedVariantXmlFromSellerSite(): void
    {
        $app = $this->market();
        $db = $app->db();
        $id = $this->load($app, $this->a, $this->ticimax(), [], 'https://www.aysebutik.test/xml');
        $s = $app->container->get('importer')->source($id);
        $this->assertSame([], Feeds::waiting($s), 'iki kategori de kendiliğinden eşleşmeli');
        $this->assertSame(0, (int) $s['options']['prices_include_vat'], 'KDVDahil=false okunmalı');
        $run = $this->run2($app, $id);
        $this->assertSame('done', $run['status'], $run['message']);
        $this->assertSame(2, (int) $run['created'], $run['message']);
        $p = $db->first("SELECT * FROM products WHERE name = 'Çiçekli Kadın Elbise'");
        $this->assertSame($this->a, (int) $p['vendor_id']);
        $this->assertSame('pending', $p['approval_status']);
        $this->assertSame(0, (int) $p['active'], 'onaysız yayına girmez');
        $this->assertSame($this->catId($app, 'Kadın > Giyim > Elbise'), (int) $p['category_id']);
        $this->assertSame(264.0, (float) $p['price'], '240 + %10 KDV');
        $this->assertSame(330.0, (float) $p['compare_price']);
        $this->assertSame(8, (int) $p['stock']);
        $vs = $db->all('SELECT * FROM product_variants WHERE product_id = ? ORDER BY sort', [$p['id']]);
        $this->assertSame(['S', 'M'], array_column($vs, 'title'));
        $this->assertSame(352.0, (float) $vs[1]['price']);
        $t = $db->first("SELECT * FROM products WHERE name = 'Çelik Termos'");
        $this->assertSame([120.0, 7, '8690000000103'], [(float) $t['price'], (int) $t['stock'], $t['barcode']], 'tek seçeneksiz varyant düz ürün olur');
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM product_variants WHERE product_id = ?', [$t['id']]));

        // ikinci çalıştırma: aynı dosyada hiçbir şey değişmez, stok değişince yalnızca o değişir
        $run = $this->run2($app, $id);
        $this->assertSame([0, 0, 2], [(int) $run['created'], (int) $run['updated'], (int) $run['unchanged']], $run['message']);
        $GLOBALS['feed_body'] = $this->ticimax('0');
        $run = $this->run2($app, $id);
        $this->assertSame([0, 1, 1], [(int) $run['created'], (int) $run['updated'], (int) $run['unchanged']], $run['message']);
        $this->assertSame(0, (int) $db->value("SELECT stock FROM product_variants WHERE barcode = '8690000000101'"));
        $this->assertSame(5, (int) $db->value('SELECT stock FROM products WHERE id = ?', [$p['id']]));
        $this->assertSame(2, (int) $db->value('SELECT COUNT(*) FROM products WHERE vendor_id = ?', [$this->a]));
    }

    public function testOldXlsMarketplaceExportGroupsRowsIntoVariants(): void
    {
        $app = $this->market();
        $db = $app->db();
        $id = $this->load($app, $this->a, (string) file_get_contents(__DIR__ . '/support/feeds/pazaryeri.xls'));
        $s = $app->container->get('importer')->source($id);
        $this->assertSame('xls', $s['detected']['kind']);
        $this->assertSame(404, $s['detected']['count']);
        $this->assertSame('Satılacak Fiyat (KDV Dahil)', $s['mapping']['price']);
        $this->assertSame('Piyasa Satış Fiyatı (KDV Dahil)', $s['mapping']['compare_price']);
        $run = $this->run2($app, $id);
        $this->assertSame(402, (int) $run['created'], $run['message'] . json_encode($db->all('SELECT message, COUNT(*) n FROM import_items GROUP BY message'), JSON_UNESCAPED_UNICODE));
        $p = $db->first("SELECT * FROM products WHERE seller_sku = 'ELB-10'");
        $this->assertSame([499.13, 10], [(float) $p['price'], (int) $p['stock']], '499,125 binlik sayılmamalı');
        $this->assertSame(3, (int) $db->value('SELECT COUNT(*) FROM product_variants WHERE product_id = ?', [$p['id']]));
        $opts = $db->all('SELECT name, option_values FROM product_options WHERE product_id = ? ORDER BY sort', [$p['id']]);
        $this->assertSame(['Renk', 'Beden'], array_column($opts, 'name'));
        $run = $this->run2($app, $id);
        $this->assertSame(404, (int) $run['unchanged'], $run['message']);
    }

    public function testSellerCannotTouchAnotherSellersProducts(): void
    {
        $app = $this->market();
        $db = $app->db();
        $csv = "Barkod;Stok Kodu;Ürün Adı;Kategori;Fiyat;Stok\n8690000000500;SK-1;Kupa Bardak;Ev > Mutfak > Kupa;100,00;5\n";
        $this->run2($app, $this->load($app, $this->a, $csv));
        $idB = $this->load($app, $this->b, str_replace('100,00;5', '50,00;1', $csv));
        $run = $this->run2($app, $idB);
        $this->assertSame(1, (int) $run['created'], 'aynı barkod ve stok kodu, ayrı satıcıda ayrı ürün');
        $this->assertSame([100.0, 50.0], array_map('floatval', array_column($db->all('SELECT price FROM products WHERE barcode = ? ORDER BY vendor_id', ['8690000000500']), 'price')));
        $this->assertSame(null, $this->feeds($app)->source($idB, $this->a));
        // B'nin kaydı A'nın ürününe bağlansa bile yazılmaz
        $pa = (int) $db->value('SELECT id FROM products WHERE vendor_id = ?', [$this->a]);
        $db->update('import_links', ['product_id' => $pa, 'hash' => ''], ['source_id' => $idB]);
        $this->run2($app, $idB);
        $this->assertSame(100.0, (float) $db->value('SELECT price FROM products WHERE id = ?', [$pa]));
        // panel: başkasının aktarımı ve sonucu açılmaz
        $this->login($app, 'a@satici.test');
        $this->assertSame(302, $this->request('GET', "/satici-paneli/aktarim/$idB")->status);
        $runB = (int) $db->value('SELECT MAX(id) FROM import_runs WHERE source_id = ?', [$idB]);
        $this->assertSame(302, $this->request('GET', "/satici-paneli/aktarim/sonuc/$runB")->status);
        $this->request('POST', "/satici-paneli/aktarim/$idB/sil");
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM import_sources WHERE id = ?', [$idB]));
        // yönetimin kendi aktarımı da satıcının ürününe yazmaz
        $imp = $app->container->get('importer');
        $adm = $imp->saveSource(['name' => 'Yönetim', 'type' => 'csv', 'file_path' => $imp->storeLocal($this->file(str_replace('100,00', '1,00', $csv)), 'csv')]);
        $imp->analyze($adm);
        $this->run2($app, $adm);
        $this->assertSame(100.0, (float) $db->value('SELECT price FROM products WHERE id = ?', [$pa]));
    }

    public function testCategoryQuestionIsAskedOnceAndRemembered(): void
    {
        $app = $this->market();
        $db = $app->db();
        $csv = "Barkod;Ürün Adı;Kategori;Fiyat;Stok\n8690000000601;Pamuklu Üst;Üst Giyim > Basic Modeller;100;5\n8690000000602;Kupa A;Kupalar;80;5\n";
        $id = $this->load($app, $this->a, $csv);
        $s = $app->container->get('importer')->source($id);
        $this->assertSame(['Üst Giyim > Basic Modeller' => 1], Feeds::waiting($s));
        $run = $this->run2($app, $id);
        $this->assertSame([1, 1], [(int) $run['created'], (int) $run['skipped']], 'belirsiz kategori beklemeli, yenisi açılmamalı');
        $before = (int) $db->value('SELECT COUNT(*) FROM categories');
        $this->login($app, 'a@satici.test');
        $r = $this->request('POST', "/satici-paneli/aktarim/$id", ['cat' => [md5('Üst Giyim > Basic Modeller') => 'Kadın > Giyim > Tişört'], 'then' => 'run']);
        $this->assertContains('/sonuc/', $r->headers['Location']);
        for ($i = 0; $i < 4; $i++) {
            $j = json_decode($this->request('POST', parse_url($r->headers['Location'], PHP_URL_PATH) . '/ilerle')->body, true);
        }
        $this->assertSame('done', $j['data']['status']);
        $this->assertSame(1, (int) $j['data']['created']);
        $this->assertSame($before, (int) $db->value('SELECT COUNT(*) FROM categories'));
        // aynı satıcının yeni dosyasında bir daha sorulmaz; başka satıcıya tek kişinin seçimi dayatılmaz
        $this->assertSame([], Feeds::waiting($app->container->get('importer')->source($this->load($app, $this->a, $csv))));
        $this->assertSame(1, count(Feeds::waiting($app->container->get('importer')->source($this->load($app, $this->b, $csv)))));
        $m = $this->feeds($app)->matcher();
        $m->remember(['Üst Giyim', 'Basic Modeller'], 9001, $this->catId($app, 'Kadın > Giyim > Tişört'));
        $this->assertSame('memory', $m->match(['Üst Giyim', 'Basic Modeller'], $this->b)['how'], 'iki satıcı aynı seçtiyse öğrenilir');
        // listede olmayan ad kabul edilmez
        $r = $this->request('POST', "/satici-paneli/aktarim/$id", ['cat' => [md5('Kupalar') => 'Kadın > Giyim']]);
        $this->assertContains('Listede olmayan', $this->request('GET', "/satici-paneli/aktarim/$id")->body);
    }

    public function testCategoryMatcherRespectsGenderAndAmbiguity(): void
    {
        $app = $this->market();
        $m = $this->feeds($app)->matcher();
        $name = fn(array $r) => $m->labels()[$r['id']] ?? '';
        $this->assertSame('Erkek > Giyim > Tişört', $name($m->match(['Erkek', 'T-shirt'], 1)));
        $this->assertSame('Kadın > Giyim > Tişört', $name($m->match(['Bayan Tişörtleri'], 1)));
        $this->assertSame(0, $m->match(['Tişört'], 1)['id'], 'kadın mı erkek mi belli değil');
        $this->assertSame(2, count($m->match(['Tişört'], 1)['suggest']));
        $this->assertSame('Erkek > Giyim > Tişört', $name($m->match(['Tişört'], 1, ['Erkek Siyah Tişört', 'Beyaz Erkek Tişört'])));
        $this->assertSame('Kadın > Çanta > Omuz Çantası', $name($m->match(['Çanta', 'Omuz Çantaları'], 1)));
        $this->assertSame(0, $m->match(['Matkap'], 1)['id']);
        $this->assertSame('Ev > Mutfak > Termos', $m->labels()[$m->fromName('Çelik Termos 500 ml')] ?? '');
        $this->assertSame(0, $m->fromName('Siyah Tişört'));
        $this->assertSame(CategoryMatcher::tokens('Omuz Çantaları'), CategoryMatcher::tokens('omuz çantası'));
    }

    public function testPriceAndStockOnlyFileUpdatesWithoutNames(): void
    {
        $app = $this->market();
        $db = $app->db();
        $this->run2($app, $this->load($app, $this->a, $this->ticimax()));
        $id = $this->load($app, $this->a, "Barkod;Fiyat;Stok\n8690000000103;99,90;3\n8690000000102;310;1\n8699999999999;10;1\n");
        $run = $this->run2($app, $id);
        $this->assertSame([2, 1], [(int) $run['updated'], (int) $run['errors']], $run['message']);
        $this->assertSame([99.9, 3.0], array_map(fn($v) => (float) $v, array_values($db->first("SELECT price, stock FROM products WHERE barcode = '8690000000103'"))));
        $this->assertSame([310.0, 1.0], array_map(fn($v) => (float) $v, array_values($db->first("SELECT price, stock FROM product_variants WHERE barcode = '8690000000102'"))));
        $this->assertSame('Çelik Termos', $db->value("SELECT name FROM products WHERE barcode = '8690000000103'"));
        // elle yüklenen dosyada olmayan ürünlere dokunulmaz
        $this->assertSame(3, (int) $db->value("SELECT stock FROM product_variants WHERE barcode = '8690000000101'"));
    }

    public function testMissingProductsLoseStockAndComeBack(): void
    {
        $app = $this->market();
        $db = $app->db();
        $row = fn(int $i) => "869000000070$i;Kupa $i;Kupa;100;5\n";
        $all = "Barkod;Ürün Adı;Kategori;Fiyat;Stok\n" . implode('', array_map($row, range(0, 9)));
        $id = $this->load($app, $this->a, $all, [], 'https://site.test/x.csv');
        $this->run2($app, $id);
        $GLOBALS['feed_body'] = str_replace($row(3), '', $all);
        $run = $this->run2($app, $id);
        $this->assertSame(1, (int) $run['deactivated'], $run['message']);
        $this->assertSame(0, (int) $db->value("SELECT stock FROM products WHERE barcode = '8690000000703'"));
        $GLOBALS['feed_body'] = $all;
        $this->run2($app, $id);
        $this->assertSame(5, (int) $db->value("SELECT stock FROM products WHERE barcode = '8690000000703'"), 'geri gelen ürün stoklanır');
        // yarım dosya bütün mağazayı kapatmaz
        $GLOBALS['feed_body'] = "Barkod;Ürün Adı;Kategori;Fiyat;Stok\n" . $row(0);
        $run = $this->run2($app, $id);
        $this->assertSame(0, (int) $run['deactivated']);
        $this->assertContains('eksik göründüğü', $run['message']);
        // fiyat bir anda çok düşerse uygulanmaz
        $GLOBALS['feed_body'] = str_replace(';100;', ';1;', $all);
        $run = $this->run2($app, $id);
        $this->assertSame(10, (int) $run['errors']);
        $this->assertSame(100.0, (float) $db->value("SELECT price FROM products WHERE barcode = '8690000000700'"));
    }

    public function testWooCommerceAndShopifyExports(): void
    {
        $app = $this->market();
        $db = $app->db();
        $woo = "Kimlik,Tür,Stok kodu (SKU),İsim,Kısa açıklama,Açıklama,Stok,İndirimli satış fiyatı,Normal fiyat,Kategoriler,Görseller,Ebeveyn,Nitelik 1 ismi,Nitelik 1 değer(ler)i\n"
            . "10,variable,TS,Kadın Basic Tişört,,Pamuklu,,,,\"Kadın, Kadın > Tişört\",\"https://w.test/1.jpg, https://w.test/2.jpg\",,Beden,\"S, M\"\n"
            . "11,variation,TS-S,Kadın Basic Tişört - S,,,4,90,120,,,TS,Beden,S\n12,variation,TS-M,Kadın Basic Tişört - M,,,2,,120,,,TS,Beden,M\n"
            . "13,simple,KP,Beyaz Kupa,,Porselen,9,,75,Kupa,,,,\n";
        $run = $this->run2($app, $this->load($app, $this->a, $woo));
        $this->assertSame([2, 0, 0], [(int) $run['created'], (int) $run['errors'], (int) $run['skipped']], json_encode($db->all('SELECT * FROM import_items'), JSON_UNESCAPED_UNICODE));
        $p = $db->first("SELECT * FROM products WHERE name = 'Kadın Basic Tişört'");
        $this->assertSame([90.0, 120.0, 6, 'pending'], [(float) $p['price'], (float) $p['compare_price'], (int) $p['stock'], $p['approval_status']]);
        $this->assertSame(['S', 'M'], array_column($db->all('SELECT title FROM product_variants WHERE product_id = ? ORDER BY sort', [$p['id']]), 'title'));

        $shop = "Handle,Title,Body (HTML),Vendor,Type,Option1 Name,Option1 Value,Variant SKU,Variant Inventory Qty,Variant Price,Variant Compare At Price,Image Src\n"
            . "termos,Çelik Termos,<p>İyi</p>,Emsan,Termos,Renk,Siyah,T-SY,3,250.00,300.00,https://s.test/1.jpg\ntermos,,,,,,Beyaz,T-BY,4,260.00,,\ntermos,,,,,,,,,,,https://s.test/2.jpg\n"
            . "kupa,Kırmızı Kupa,,Emsan,Kupa,Title,Default Title,K-1,8,60.00,,https://s.test/3.jpg\n";
        $run = $this->run2($app, $this->load($app, $this->b, $shop));
        $this->assertSame([2, 0], [(int) $run['created'], (int) $run['errors']], json_encode($db->all('SELECT * FROM import_items'), JSON_UNESCAPED_UNICODE));
        $p = $db->first("SELECT * FROM products WHERE name = 'Çelik Termos' AND vendor_id = ?", [$this->b]);
        $this->assertSame([250.0, 7], [(float) $p['price'], (int) $p['stock']]);
        $this->assertSame(2, (int) $db->value('SELECT COUNT(*) FROM product_variants WHERE product_id = ?', [$p['id']]));
        $this->assertSame(['Renk'], array_column($db->all('SELECT name FROM product_options WHERE product_id = ?', [$p['id']]), 'name'), 'ad yalnızca ilk satırda yazsa da seçenek adı korunur');
        $k = $db->first("SELECT * FROM products WHERE name = 'Kırmızı Kupa'");
        $this->assertSame(8, (int) $k['stock']);
    }

    public function testDotDecimalsWithThreeDigits(): void
    {
        $app = $this->market();
        $db = $app->db();
        $x = '<products>';
        foreach ([['1', '149.900'], ['2', '1299.500'], ['3', '89.000']] as [$i, $p]) {
            $x .= "<product><id>$i</id><name>Kupa $i</name><category>Kupa</category><price>$p</price><stock>2.000</stock></product>";
        }
        $this->run2($app, $this->load($app, $this->a, $x . '</products>'));
        $this->assertSame([149.9, 1299.5, 89.0], array_map('floatval', array_column($db->all('SELECT price FROM products WHERE vendor_id = ? ORDER BY id', [$this->a]), 'price')));
        $this->assertSame(2, (int) $db->value('SELECT stock FROM products WHERE vendor_id = ?', [$this->a]), '2.000 adet = 2');
    }

    public function testRequiredAttributeKeepsProductInDraftUntilCompleted(): void
    {
        $app = $this->market();
        $db = $app->db();
        $cat = $this->catId($app, 'Ev > Mutfak > Kupa');
        $attrs = $app->container->get('catalog.attributes');
        $aid = $attrs->save(['category_id' => $cat, 'name' => 'Materyal', 'type' => 'select', 'options' => ['Porselen', 'Cam'], 'required' => 1, 'filterable' => 1]);
        $x = fn(string $m) => "<products><product><id>1</id><name>Kupa A</name><category>Kupa</category><price>50</price><stock>1</stock><attributes><attribute name=\"Materyal\">$m</attribute></attributes></product>"
            . '<product><id>2</id><name>Kupa B</name><category>Kupa</category><price>60</price><stock>1</stock></product></products>';
        $this->run2($app, $this->load($app, $this->a, $x('porselen')));
        $this->assertSame(['pending', 'draft'], array_column($db->all('SELECT approval_status FROM products WHERE vendor_id = ? ORDER BY id', [$this->a]), 'approval_status'));
        $b = $db->first("SELECT * FROM products WHERE name = 'Kupa B'");
        $this->assertContains('Materyal', $b['reject_reason']);
        $this->login($app, 'a@satici.test');
        $this->assertContains('Eksik bilgi: Materyal', $this->request('GET', '/satici-paneli/urunler?durum=draft')->body);
        $this->request('POST', '/satici-paneli/urunler/' . $b['id'], ['name' => 'Kupa B', 'category_id' => (string) $cat, 'price' => '60', 'stock' => '1', 'vat_rate' => '20', 'attr' => [$aid => 'Cam']]);
        $this->assertSame('pending', $db->value('SELECT approval_status FROM products WHERE id = ?', [$b['id']]));
        // yönetici hepsini tek seferde onaylar
        $this->request('POST', '/satici-paneli/cikis');
        $this->loginAsAdmin();
        $this->assertContains('Hepsini onayla (2)', $this->request('GET', '/yonetim/satici-urunleri?satici=' . $this->a)->body);
        $this->request('POST', '/yonetim/satici-urunleri/toplu', ['satici' => (string) $this->a, 'islem' => 'hepsi']);
        $this->assertSame(2, (int) $db->value("SELECT COUNT(*) FROM products WHERE vendor_id = ? AND active = 1 AND approval_status = 'approved'", [$this->a]));
        $this->assertSame(200, $this->request('GET', '/yonetim/satici-aktarimlari')->status);
    }

    public function testOutgoingFeedRoundTripInEveryFormat(): void
    {
        $app = $this->market();
        $db = $app->db();
        $this->run2($app, $this->load($app, $this->a, $this->ticimax()));
        $db->update('products', ['description' => 'Tuzak ]]> & <b>x</b> ' . "\x0B", 'name' => 'Termos & "Kupa" <set>'], ['name' => 'Çelik Termos']);
        $out = $app->container->get('feeds.out');
        $fid = $out->save($this->a, ['name' => 'Sitem', 'format' => 'xml']);
        $feed = $out->feeds($this->a)[0];
        $path = parse_url(OutFeed::url($feed), PHP_URL_PATH);
        $r = $this->request('GET', $path);
        $this->assertSame(200, $r->status);
        $this->assertSame(0, substr_count((string) file_get_contents($r->file), '<product>'), 'onaysız ürün çıkmaz');
        $db->update('products', ['active' => 1, 'approval_status' => 'approved'], ['vendor_id' => $this->a]);
        $src = array_map(fn($p) => [(float) $p['price'], (float) $p['compare_price'], (int) $p['stock']], $db->all('SELECT * FROM products WHERE vendor_id = ? ORDER BY id', [$this->a]));
        foreach (['xml', 'google', 'xlsx', 'csv'] as $i => $format) {
            $out->save($this->a, ['name' => 'Sitem', 'format' => $format], $fid);
            $feed = $out->feeds($this->a)[0];
            $r = $this->request('GET', parse_url(OutFeed::url($feed), PHP_URL_PATH));
            $body = (string) file_get_contents($r->file);
            $this->assertSame(in_array($format, ['xml', 'google'], true) ? 'xml' : $format, FileKind::detect($r->file));
            // karşı taraf (başka mağaza) aynı dosyayı içeri alınca ürünler birebir aynı olmalı
            $db->query('DELETE FROM products WHERE vendor_id = ?', [$this->b]);
            $run = $this->run2($app, $id = $this->load($app, $this->b, $body));
            $this->assertSame([2, 0], [(int) $run['created'], (int) $run['errors'] + (int) $run['skipped']], $format . json_encode($db->all('SELECT * FROM import_items'), JSON_UNESCAPED_UNICODE));
            $got = array_map(fn($p) => [(float) $p['price'], (float) $p['compare_price'], (int) $p['stock']], $db->all('SELECT * FROM products WHERE vendor_id = ? ORDER BY id', [$this->b]));
            $this->assertSame($src, $got, $format);
            $this->assertSame(2, (int) $db->value('SELECT COUNT(*) FROM product_variants v JOIN products p ON p.id = v.product_id WHERE p.vendor_id = ?', [$this->b]), $format);
            $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM products WHERE vendor_id = ? AND name = ?', [$this->b, 'Termos & "Kupa"']), $format);
            $db->query("DELETE FROM import_items");
        }
        // yüzde, yalnızca stoktakiler, yanlış ve yenilenmiş adres
        $out->save($this->a, ['format' => 'xml', 'percent' => '10', 'only_stock' => '1'], $fid);
        $db->update('products', ['stock' => 0], ['vendor_id' => $this->a, 'price' => 120]);
        $x = simplexml_load_string((string) file_get_contents($this->request('GET', $path)->file));
        $this->assertSame([1, '290.40'], [count($x->product), (string) $x->product[0]->price]);
        $this->assertSame(404, $this->request('GET', '/satici-feed/' . str_repeat('a', 40) . '.xml')->status);
        $out->renew($this->b, $fid);
        $this->assertSame(200, $this->request('GET', $path)->status, 'başka satıcı bağlantıyı değiştiremez');
        $out->renew($this->a, $fid);
        $this->assertSame(404, $this->request('GET', $path)->status);
        $db->update('vendors', ['status' => 'suspended'], ['id' => $this->a]);
        $this->assertSame(404, $this->request('GET', parse_url(OutFeed::url($out->feeds($this->a)[0]), PHP_URL_PATH))->status);
    }

    public function testBadFilesGiveClearMessages(): void
    {
        $app = $this->market();
        $imp = $app->container->get('importer');
        $bomb = '<?xml version="1.0"?><!DOCTYPE l [<!ENTITY a "aaaa"><!ENTITY b "&a;&a;">]><products><product><name>&b;</name></product></products>';
        foreach ([[$bomb, 'ENTITY'], ['<!DOCTYPE html><html><body>Giriş yapın</body></html>', 'web sayfası'], ['{"a":1}', 'JSON'], ["%PDF-1.4", 'okunamıyor'], ['', 'boş'],
            ['<?xml version="1.0" encoding="UTF-7"?><a></a>', 'kodlaması']] as [$body, $msg]) {
            try {
                $imp->storeLocal($this->file($body), 'auto');
                $this->assertTrue(false, "hata bekleniyordu: $msg");
            } catch (\RuntimeException $e) {
                $this->assertContains($msg, $e->getMessage());
            }
        }
        // .xls uzantılı HTML tablosu
        $html = '<html><head><meta charset="utf-8"></head><body><table><tr><th>Barkod</th><th>Ürün Adı</th><th>Kategori</th><th>Fiyat</th><th>Stok</th></tr><tr><td>8690000000801</td><td>Kupa Ğ</td><td>Kupa</td><td>45,50 TL</td><td>4</td></tr></table></body></html>';
        $this->run2($app, $this->load($app, $this->a, $html));
        $this->assertSame(45.5, (float) $app->db()->value("SELECT price FROM products WHERE name = 'Kupa Ğ'"));
        $this->login($app, 'a@satici.test');
        $this->request('POST', '/satici-paneli/aktarim/yeni', ['url' => 'http://127.0.0.1/x.xml']);
        $this->assertContains('güvenli değil', $this->request('GET', '/satici-paneli/aktarim')->body);
        $this->request('POST', '/satici-paneli/aktarim/yeni', ['url' => 'http://test.local/satici-feed/abc.xml']);
        $this->assertContains('kendi bağlantısı', $this->request('GET', '/satici-paneli/aktarim')->body);
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM import_sources WHERE vendor_id = ?', [$this->a]), 'okunamayan kaynak kalmaz');
    }

    public function testPanelFlowFromUploadToResultAndTemplate(): void
    {
        $app = $this->market();
        $this->login($app, 'a@satici.test');
        $home = $this->request('GET', '/satici-paneli/aktarim');
        $this->assertSame(200, $home->status);
        $csv = "Barkod;Ürün Adı;Kategori;Fiyat;Stok\n8690000000901;Kupa A;Kupa;100;5\n;Kodsuz;Kupa;10;1\n";
        $f = ['name' => 'urunler.csv', 'type' => 'text/csv', 'tmp_name' => $this->file($csv), 'error' => 0, 'size' => strlen($csv)];
        $r = $this->request('POST', '/satici-paneli/aktarim/yeni', [], [], '', ['file' => $f]);
        $page = parse_url($r->headers['Location'], PHP_URL_PATH);
        $body = $this->request('GET', $page)->body;
        $this->assertContains('Kupa A', $body);
        $this->assertContains('Ürünleri aktar', $body);
        $r = $this->request('POST', $page, ['opt_form' => '1', 'vat_included' => '0', 'percent' => '10', 'create_new' => '1', 'update_price' => '1', 'update_stock' => '1', 'then' => 'run']);
        $res = parse_url($r->headers['Location'], PHP_URL_PATH);
        for ($i = 0; $i < 4; $i++) {
            $this->request('POST', "$res/ilerle");
        }
        $body = $this->request('GET', $res)->body;
        $this->assertContains('Aktarım tamamlandı', $body);
        $this->assertContains('ürün tanınamadı', $body);
        $this->assertSame(132.0, (float) $app->db()->value("SELECT price FROM products WHERE name = 'Kupa A'"));
        $this->assertSame('xlsx', FileKind::detect($this->request('GET', "$res/hatalar.xlsx")->file));
        $t = $this->request('GET', '/satici-paneli/aktarim/sablon.xlsx');
        $this->assertSame(0, FileKind::open($t->file)->count(), 'örnek satırlar ilk sayfada değil');
        $this->assertSame(1, FileKind::open($this->request('GET', '/satici-paneli/aktarim/urunlerim.xlsx')->file)->count());
        $this->request('POST', '/satici-paneli/aktarim/siteme-cek', ['name' => 'Sitem', 'format' => 'xml']);
        $this->assertContains('/satici-feed/', $this->request('GET', '/satici-paneli/aktarim/siteme-cek')->body);
        $this->request('POST', "$page/sil");
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM products WHERE vendor_id = ?', [$this->a]), 'aktarım silinince ürünler kalır');
    }

    public function testEditingImportedVariantsInPanelNeverLosesThem(): void
    {
        $app = $this->market();
        $db = $app->db();
        $app->settings()->set('vendor.product_approval', '0');
        $v = fn(string $sku, string $r, string $b, string $k, int $p, int $s) => "<variant><sku>$sku</sku><price>$p</price><list_price>" . ($p + 50) . "</list_price><stock>$s</stock><options><option name=\"Renk\">$r</option><option name=\"Hacim\">$b</option><option name=\"Kapak\">$k</option></options></variant>";
        $x = fn(string $name, int $p1) => "<products><product><id>1</id><name>$name</name><category>Ev &gt; Mutfak &gt; Termos</category><variants>" . $v('T1', 'Siyah', '1,5 L', 'Mat', $p1, 3) . $v('T2', 'Beyaz', '1 L', 'Parlak', 200, 4) . '</variants></product>'
            . '<product><id>2</id><name>Kupa Z</name><category>Kupa</category><price>10</price><stock>1</stock></product></products>';
        $id = $this->load($app, $this->a, $x('Termos X', 300), ['update_info' => 1], 'https://site.test/x.xml');
        $run = $this->run2($app, $id);
        $this->assertSame(2, (int) $run['created'], $run['message']);
        $p = $app->container->get('catalog')->find((int) $db->value("SELECT id FROM products WHERE name = 'Termos X'"));
        $this->assertSame([1, 200.0, 2, 3], [(int) $p['active'], (float) $p['price'], count($p['variants']), count($p['options'])]);
        $this->assertTrue($p['approved_at'] !== null, 'onay kapalıyken ürün onaylı sayılır');
        $this->login($app, 'a@satici.test');
        $this->assertContains('Seçenekler aktarımdan geldi', $this->request('GET', '/satici-paneli/urunler/' . $p['id'])->body);
        $rows = array_map(fn($v) => ['id' => $v['id'], 'price' => $v['id'] === $p['variants'][0]['id'] ? '280' : '', 'stock' => '9', 'barcode' => '', 'active' => '1'], $p['variants']);
        $r = $this->request('POST', '/satici-paneli/urunler/' . $p['id'], ['name' => 'Termos X', 'category_id' => (string) $p['category_id'], 'price' => '200', 'stock' => '7', 'vat_rate' => '20', 'active' => '1', 'variants' => $rows]);
        $q = $app->container->get('catalog')->find((int) $p['id']);
        $this->assertSame([2, 18, 200.0], [count($q['variants']), (int) $q['stock'], (float) $q['price']]);
        $this->assertSame([280.0, 200.0], array_map(fn($v) => (float) $v['price'], $q['variants']));
        $this->assertSame([350.0, 250.0], array_map(fn($v) => (float) $v['compare_price'], $q['variants']), 'üstü çizili fiyat korunur');
        $this->assertSame('1,5 L', $q['variants'][0]['options']['Hacim']);
        // fiyatı boş bırakılmış varyant, kardeşinin fiyatı değişince ucuzlamaz
        $db->update('product_variants', ['price' => 0], ['id' => $q['variants'][0]['id']]);
        $db->update('products', ['price' => 280], ['id' => $p['id']]);
        $this->run2($app, $this->load($app, $this->a, "Stok Kodu;Fiyat;Stok\nT2;150;2\n"));
        $this->assertSame([280.0, 150.0], array_map('floatval', array_column($db->all('SELECT price FROM product_variants WHERE product_id = ? ORDER BY id', [$p['id']]), 'price')));
        // adı aktarımla değişen onaylı ürün satışta kalarak yeniden onaya gider; yalnızca fiyat değişirse gitmez
        $app->settings()->set('vendor.product_approval', '1');
        $GLOBALS['feed_body'] = $x('Termos X', 320);
        $this->run2($app, $id);
        $this->assertSame('approved', $db->value('SELECT approval_status FROM products WHERE id = ?', [$p['id']]));
        $GLOBALS['feed_body'] = $x('Termos Y', 320);
        $this->run2($app, $id);
        $this->assertSame(['pending', 1], array_map(fn($v) => is_numeric($v) ? (int) $v : $v, array_values($db->first('SELECT approval_status, active FROM products WHERE id = ?', [$p['id']]))));
    }

    public function testFourLevelTreePicksSubtypeFromProductName(): void
    {
        $app = $this->market();
        $db = $app->db();
        $dress = $this->catId($app, 'Kadın > Giyim > Elbise');
        foreach (['Günlük Elbise', 'Abiye Elbise', 'Triko Elbise'] as $n) {
            $this->cat($app, $n, $dress);
        }
        $app->container->get('catalog')->flush();
        $app->container->set('feeds', fn() => new Feeds($app));
        $csv = "Barkod;Ürün Adı;Kategori;Fiyat;Stok\n8690000001001;Uzun Payetli Abiye Elbise;Kadın > Elbiseler;900;1\n8690000001002;Çiçekli Elbise;Kadın > Elbiseler;400;1\n8690000001003;Triko Abiye Elbise;Kadın > Elbiseler;400;1\n";
        $id = $this->load($app, $this->a, $csv);
        $this->assertSame([], Feeds::waiting($app->container->get('importer')->source($id)), 'alt türü olan kategori satıcıya sorulmaz');
        $this->run2($app, $id);
        $names = array_column($db->all('SELECT p.name AS n, c.name AS c FROM products p JOIN categories c ON c.id = p.category_id WHERE p.vendor_id = ? ORDER BY p.id', [$this->a]), 'c');
        $this->assertSame(['Abiye Elbise', 'Elbise', 'Elbise'], $names, 'tür belli değilse ya da ikisi birden uyuyorsa üst kategoride kalır');
        $m = $this->feeds($app)->matcher();
        $this->assertSame('Kadın > Giyim > Elbise > Abiye Elbise', $m->labels()[$m->match(['Kadın', 'Elbise', 'Abiye Elbise'], 1)['id']] ?? '');
    }
}
