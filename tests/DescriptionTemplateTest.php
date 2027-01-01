<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\App;

/**
 * Ürün açıklaması şablonu: bütün ürünler aynı düzende (öne çıkanlar, ürün hakkında, teknik özellikler, kutu içeriği, garanti ve teslimat,
 * ürün bilgileri). Yalnız ürünün gerçekten sahip olduğu bilgi gösterilir, boş bölüm gizlenir, saklı açıklama değiştirilmez.
 */
final class DescriptionTemplateTest extends TestCase
{
    private const TABLE = '<h3>Teknik Özellikler</h3><table><tr><td>Ürün Tipi</td><td>Şarjlı Dikey Süpürge</td></tr><tr><td>Maksimum batarya süresi</td><td>60 Dakika</td></tr>'
        . '<tr><td>Toz haznesi</td><td>0.5 l</td></tr><tr><td>Kutu İçeriği</td><td>3 Başlık, Şarj Cihazı ve Duvar Askı Aparatı</td></tr>'
        . '<tr><td>Üretici Garantisi</td><td>2 Yıl Resmi Distribütör Garantili</td></tr><tr><td>Manufacturer Part Number (MPN)</td><td>226587-01</td></tr></table>';

    private function app(): App
    {
        return $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'importer']);
    }

    private function url(App $app, int $id): string
    {
        return (string) parse_url(\Sp\Modules\Catalog\Catalog::productUrl($app->container->get('catalog')->find($id)), PHP_URL_PATH);
    }

    public function testImportedTableDescriptionIsLaidOutInTemplate(): void
    {
        $app = $this->app();
        $db = $app->db();
        $c = $app->container->get('catalog');
        $id = $c->save(['name' => 'DYSON V8 Cyclone Şarjlı Dikey Süpürge', 'price' => 16924.9, 'stock' => 3, 'track_stock' => 1, 'active' => 1, 'barcode' => '5025155028711',
            'description' => self::TABLE]);
        $db->insert('import_links', ['source_id' => 1, 'external_id' => 'X1', 'product_id' => $id, 'hash' => '', 'last_run_id' => 0, 'updated_at' => $db->now()]);
        $stored = (string) $db->value('SELECT description FROM products WHERE id = ?', [$id]);
        $b = $this->request('GET', $this->url($app, $id))->body;
        $this->assertContains('pd-tpl', $b);
        $this->assertContains('Öne çıkanlar', $b);
        $this->assertContains('60 Dakika', $b);
        $this->assertContains('Kutu içeriği', $b);
        $this->assertContains('3 Başlık, Şarj Cihazı ve Duvar Askı Aparatı', $b);
        $this->assertContains('2 Yıl Resmi Distribütör Garantili', $b, 'garanti üreticinin yazdığıyla');
        $this->assertNotContains('24 ay garanti', $b, 'aktarılan üründe varsayılan 24 ay yazılmaz');
        $this->assertContains('5025155028711', $b);
        $this->assertContains('226587-01', $b);
        $this->assertNotContains('pd-tpl-about', $b, 'yazı yoksa bölüm gizli');
        $this->assertSame($stored, (string) $db->value('SELECT description FROM products WHERE id = ?', [$id]), 'saklı açıklama değişmez');
    }

    public function testSellerProseKeptAndEmptySectionsHidden(): void
    {
        $app = $this->app();
        $c = $app->container->get('catalog');
        $id = $c->save(['name' => 'Seramik Kupa', 'price' => 150, 'stock' => 3, 'track_stock' => 1, 'active' => 1, 'warranty_months' => 0,
            'description' => '<p>El yapımı seramik kupa, <strong>bulaşık makinesinde</strong> yıkanabilir.</p><ul><li>350 ml</li><li>Kulplu</li></ul>']);
        $b = $this->request('GET', $this->url($app, $id))->body;
        $this->assertContains('pd-tpl-about', $b);
        $this->assertContains('<strong>bulaşık makinesinde</strong>', $b);
        $this->assertContains('350 ml', $b);
        $this->assertNotContains('Kutu içeriği', $b);
        $this->assertNotContains('Teknik özellikler</h3>', $b, 'özellik yoksa tablo yok');
        $this->assertNotContains('ay garanti', $b);
    }

    public function testSpecsAndOwnWarrantyFromSellerForm(): void
    {
        $app = $this->app();
        $c = $app->container->get('catalog');
        $id = $c->save(['name' => 'Kulaklık', 'price' => 900, 'stock' => 3, 'track_stock' => 1, 'active' => 1, 'warranty_months' => 24,
            'specs' => [['k' => 'Bağlantı', 'v' => 'Bluetooth 5.3'], ['k' => 'Pil ömrü', 'v' => '30 saat']]]);
        $b = $this->request('GET', $this->url($app, $id))->body;
        $this->assertContains('Bluetooth 5.3', $b);
        $this->assertContains('24 ay', $b, 'satıcının formda seçtiği garanti gösterilir');
    }

    public function testAdminEditsTemplateAndCanTurnItOff(): void
    {
        $app = $this->app();
        $c = $app->container->get('catalog');
        $id = $c->save(['name' => 'Termos', 'price' => 300, 'stock' => 3, 'track_stock' => 1, 'active' => 1, 'description' => self::TABLE]);
        $this->loginAsAdmin();
        $page = $this->request('GET', '/yonetim/urun-aciklama-sablonu');
        $this->assertSame(200, $page->status);
        $this->assertContains('Ürün açıklaması şablonu', $page->body);
        $res = $this->request('POST', '/yonetim/urun-aciklama-sablonu', ['enabled' => '1', 'note' => 'Bütün ürünler faturalı gönderilir.',
            'sections' => ['box' => ['on' => '1', 'title' => 'Paketten çıkanlar', 'sort' => '1'], 'highlights' => ['on' => '0', 'title' => 'Öne çıkanlar', 'sort' => '2'],
                'about' => ['on' => '1', 'title' => 'Ürün hakkında', 'sort' => '3'], 'specs' => ['on' => '1', 'title' => 'Teknik özellikler', 'sort' => '4'],
                'warranty' => ['on' => '1', 'title' => 'Garanti ve teslimat', 'sort' => '5'], 'info' => ['on' => '1', 'title' => 'Ürün bilgileri', 'sort' => '6']]]);
        $this->assertSame(302, $res->status);
        $b = $this->request('GET', $this->url($app, $id))->body;
        $this->assertContains('Paketten çıkanlar', $b);
        $this->assertNotContains('Öne çıkanlar', $b, 'kapatılan bölüm görünmez');
        $this->assertContains('Bütün ürünler faturalı gönderilir.', $b);
        $this->request('POST', '/yonetim/urun-aciklama-sablonu', ['enabled' => '0']);
        $off = $this->request('GET', $this->url($app, $id))->body;
        $this->assertNotContains('pd-tpl', $off, 'şablon kapalıyken açıklama olduğu gibi');
        $this->assertContains('Üretici Garantisi', $off);
    }

    /** Canlıdaki hata (1 Oca 2027, FANTOM Hamarat P 1500): etiketleri silinmiş bitişik özellik metni "Ürün hakkında"da tek satır görünüyordu. */
    public function testBrRemnantsBecomeLineBreaksAndSpecs(): void
    {
        $app = $this->app();
        $db = $app->db();
        $text = 'TEKNİK ÖZELLİKLER br br Marka / Model br Mioji / Mio 8 Plus br br Yüzey Malzemesi br ABS br br Şarj Portu br Type-C (5V 1.5A) br br '
            . 'Vakum Seviyeleri br Düşük: 7.000 Pa • Orta: 12.000 Pa • Yüksek: 16.000 Pa br br Kutu İçeriği br Mi 8 Plus x1, Filtre x1 br br '
            . 'Mioji Mio 8 Plus Kablosuz El Aleti İncelemesi br Güçlü, kompakt ve çok yönlü br Günlük yaşamda hızlı ve pratik temizlik çözümlerine ihtiyaç artıyor. br '
            . 'Şişirme başlıkları sayesinde: br br br Vakumlu saklama torbaları br br Küçük şişme ürünler br br Kamp ekipmanları';
        $id = $app->container->get('catalog')->save(['name' => 'Mioji Mio 8 Plus', 'price' => 1500, 'stock' => 2, 'track_stock' => 1, 'active' => 1, 'description' => $text]);
        $b = $this->request('GET', $this->url($app, $id))->body;
        $this->assertNotContains(' br ', $b, 'düz "br" yazısı sayfada kalmaz');
        foreach (['<th>Marka / Model</th><td>Mioji / Mio 8 Plus</td>', '<th>Yüzey Malzemesi</th><td>ABS</td>', '<th>Şarj Portu</th><td>Type-C (5V 1.5A)</td>',
            '<th>Vakum Seviyeleri</th><td>Düşük: 7.000 Pa • Orta: 12.000 Pa • Yüksek: 16.000 Pa</td>'] as $row) {
            $this->assertContains($row, $b);
        }
        $this->assertContains('<p class="pd-tpl-box">Mi 8 Plus x1, Filtre x1</p>', $b, 'kutu içeriği kendi bölümünde');
        $this->assertContains('Mioji Mio 8 Plus Kablosuz El Aleti İncelemesi<br>Güçlü, kompakt ve çok yönlü<br>Günlük yaşamda', $b, 'tanıtım yazısı satır sonlarıyla kalır');
        $this->assertNotContains('TEKNİK ÖZELLİKLER', $b);
        $this->assertContains('<ul><li>Vakumlu saklama torbaları</li><li>Küçük şişme ürünler</li><li>Kamp ekipmanları</li></ul>', $b, 'silinmiş liste maddeleri liste olur');

        // kaçışlı etiketler ve iki kez kaçışlı boşluk
        $id2 = $app->container->get('catalog')->save(['name' => 'Kaçışlı', 'price' => 100, 'stock' => 1, 'track_stock' => 1, 'active' => 1,
            'description' => '&lt;p&gt;Güzel ürün&lt;br&gt;Hızlı&amp;nbsp;kargo&lt;/p&gt;']);
        $b2 = $this->request('GET', $this->url($app, $id2))->body;
        $this->assertContains('Güzel ürün<br>Hızlı&nbsp;kargo', $b2);
        $this->assertNotContains('&lt;br', $b2);

        // birkaç kez geçmeyen "br" gerçek sözcük olabilir: dokunulmaz
        $id3 = $app->container->get('catalog')->save(['name' => 'Sözcük', 'price' => 100, 'stock' => 1, 'track_stock' => 1, 'active' => 1,
            'description' => '<p>Bu br kısaltması br ile yazılır.</p>']);
        $this->assertContains('Bu br kısaltması br ile yazılır.', $this->request('GET', $this->url($app, $id3))->body);

        $this->loginAsAdmin();
        $admin = $this->request('GET', '/yonetim/urun-aciklama-sablonu')->body;
        $this->assertContains('<strong>2</strong> üründe ayrıldı', $admin);
        $this->assertContains('Mioji Mio 8 Plus', $admin);
        $this->assertSame($text, (string) $db->value('SELECT description FROM products WHERE id = ?', [$id]), 'saklı açıklama değişmez');
    }

    public function testGluedSpecTextIsSplitIntoTable(): void
    {
        $app = $this->app();
        $db = $app->db();
        $glued = 'Teknik ÖzelliklerÜrün TipiDikey SüpürgeMaksimum güç500Ses Seviyesi75Filtre tipiToz HazneliMaksimum toz haznesi hacmi1Ürün Genişlik0'
            . 'Şarj göstergesiHayırincl. HandstickHayırFrekans50 Hz / 60Renk (Üreticiye Göre)SiyahAğırlık3.0Kutu İçeriğiDikey Süpürge';
        $id = $app->container->get('catalog')->save(['name' => 'FANTOM Hamarat P 1500 Elektrikli Dikey Süpürge Siyah', 'price' => 3325.9, 'stock' => 3, 'track_stock' => 1, 'active' => 1,
            'barcode' => '8683684380174', 'description' => $glued]);
        $b = $this->request('GET', $this->url($app, $id))->body;
        $this->assertNotContains('ÖzelliklerÜrün', $b, 'bitişik metin sayfada kalmaz (arama motoru bilgisi dahil)');
        $this->assertContains('"description":"Ürün Tipi: Dikey Süpürge; Maksimum güç: 500;', $b);
        $this->assertNotContains('pd-tpl-about', $b, 'özellik metni "Ürün hakkında" yazısı olarak gösterilmez');
        foreach (['<th>Ürün Tipi</th><td>Dikey Süpürge</td>', '<th>Maksimum güç</th><td>500</td>', '<th>Ses Seviyesi</th><td>75</td>', '<th>Filtre tipi</th><td>Toz Hazneli</td>',
            '<th>incl. Handstick</th><td>Hayır</td>', '<th>Frekans</th><td>50 Hz / 60</td>', '<th>Ağırlık</th><td>3.0</td>'] as $row) {
            $this->assertContains($row, $b);
        }
        $this->assertContains('<p class="pd-tpl-box">Dikey Süpürge</p>', $b, 'kutu içeriği kendi bölümünde');
        $this->assertNotContains('Ürün Genişlik', $b, 'kaynakta 0 yazan (bilgi yok) değer gösterilmez');
        $this->assertNotContains('500 W', $b, 'birim uydurulmaz');
        $this->assertSame($glued, (string) $db->value('SELECT description FROM products WHERE id = ?', [$id]), 'saklı açıklama değişmez');

        // büyük harfle biten birimden ve kapanış ayracından sonra gelen sınırlar ("60 dBAİşletim", "(Üreticiye Göre)3.2 kg")
        $pairs = \Sp\Modules\Catalog\DescriptionTemplate::parse('Teknik ÖzelliklerSistemTorbasızÖzel NiteliklerKolay Temizleme, Max: 60 dBAİşletim tipiGüç Adaptörü / Batarya'
            . 'Ağırlık (Üreticiye Göre)3.2 kgAğırlık3.2Üretim YeriFransa')['pairs'];
        $this->assertSame(['Sistem' => 'Torbasız', 'Özel Nitelikler' => 'Kolay Temizleme, Max: 60 dBA', 'İşletim tipi' => 'Güç Adaptörü / Batarya',
            'Ağırlık (Üreticiye Göre)' => '3.2 kg', 'Ağırlık' => '3.2', 'Üretim Yeri' => 'Fransa'], array_column($pairs, 'v', 'k'));

        // canlıdaki PHILIPS metni (1 Oca 2027): tek büyük harfli birim ("0.4 LMaksimum") ve noktayla birleşen sonraki özellik ("başlığı. Paspas İşlevi")
        $philips = \Sp\Modules\Catalog\DescriptionTemplate::parse('Teknik ÖzelliklerÜrün TipiŞarjlı Dikey SüpürgeMaksimum güç21.6Ses Seviyesi80Aralık99Elektrikli süpürge türüDikey süpürgeFiltre tipiPowercyclone 7Yıkanabilir filtreEvetToz torbası kapasitesi0.4Toz haznesi0.4 LMaksimum toz haznesi hacmi0.4Evcil Hayvan FırçasıHayırIslak/kuru emme fonksiyonuHayırSabit aksesuarlarEvetTank sayısı0Özel Nitelikler180 derecelik emiş başlığı. Paspas İşleviHayırİşletim tipiPilGiriş Voltajı21.6Maksimum batarya süresi40 dkŞarj Süresi5 SaatAkıllı Ev AlanıAdaptörGüç kablosunun uzunluğu40Ürün Genişlik77.2Ürün Yükseklik17Ürün Derinlik37Renk (Üreticiye Göre)LacivertAğırlık (Üreticiye Göre)2.4 kgAğırlık2.48Kutu İçeriğiBaşlık, Hortum, Ana GövdeÜretici Garantisi2 Yıl Resmi Üretici GarantiliÜretim YeriÇin')['pairs'];
        $pv = array_column($philips, 'v', 'k');
        $this->assertSame(31, count($philips));
        $this->assertSame('0.4 L', $pv['Toz haznesi']);
        $this->assertSame('0.4', $pv['Maksimum toz haznesi hacmi']);
        $this->assertSame('180 derecelik emiş başlığı.', $pv['Özel Nitelikler']);
        $this->assertSame('Hayır', $pv['Paspas İşlevi']);
        $this->assertSame('Başlık, Hortum, Ana Gövde', $pv['Kutu İçeriği']);
        $this->assertSame('Çin', $pv['Üretim Yeri']);

        // canlı beslemeden: soru işaretinden sonraki sınır ("CE sertifikalı mı?Evet")
        $s9 = array_column(\Sp\Modules\Catalog\DescriptionTemplate::parse('Teknik ÖzelliklerÜrün TipiRobot SüpürgeSistemİstasyonluMaksimum güç45Ses Seviyesi65Temizleme süresi (m²/dak.)446/250Filtre tipiHepaYıkanabilir filtreEvetToz haznesiEvetEvcil Hayvan FırçasıHayırEkranUygulamaŞarj göstergesiEvetToz Torbası doluluk seviyesiEvetFiltre değişim göstergesiEvetLazer navigasyonEvetEngel algılamaEvetPlanlanmış temizlikEvetSistematik temizlikEvetToz istasyonuEvetLeke temizliğiEvetWİFİEvetUygulama ile uyumluEvetZaman/hafta programlamaEvetIslak/kuru emme fonksiyonuEvetPaspas İşleviEvetOda algılamaEvetYüzey sensörüEvetKir sensörüHayırGüç ayarlamaEvetŞarj tabanıEvetOtomatik şarjEvetBatarya TipiLityumMaksimum batarya süresi5200Şarj Süresi4.5 saatÜrün CE sertifikalı mı?EvetUygulama alanıParke ZeminÜrün Genişlik353Ürün Yükseklik99Ürün Derinlik353Ağırlık (Üreticiye Göre)4.78 kgRenk (Üreticiye Göre)Beyaz')['pairs'], 'v', 'k');
        $this->assertSame(40, count($s9));
        $this->assertSame('Evet', $s9['Ürün CE sertifikalı mı?']);
        $this->assertSame('Parke Zemin', $s9['Uygulama alanı']);
        $this->assertSame('Beyaz', $s9['Renk (Üreticiye Göre)']);

        // köşeli ayraçları silinmiş paragraf ve başlık etiketleri ("…yaratır./ph2Güçlü Emiş…/h2pCihazın…")
        $qc = \Sp\Modules\Catalog\DescriptionTemplate::parse('pRoborock Qrevo C Pro istasyonlu robot süpürge, süpürme ve paspaslama işlemlerini birlikte yaparak günlük temizlik sürecini otomatik hale getirir. Yoğun yaşam temposuna sahip kullanıcılar için geliştirilen model, istasyonu sayesinde minimum bakım ihtiyacı yaratır./ph2Güçlü Emiş Performansıyla Derinlemesine Temizlik Yapın/h2pCihazın 60 W motor gücü, halı ve sert zeminlerde etkili temizlik performansı yaratır. 64 dB(A) ses seviyesi ise daha sessiz kullanım avantajı verir./pp2.5 litrelik toz haznesi ve otomatik boşaltma istasyonu bulunan model, manuel müdahale ihtiyacını azaltır./ph2Akıllı Navigasyon Sistemleriyle Kontrolü Kolaylaştırın/h2pWi-Fi bağlantısı ve mobil uygulama desteği bulunan cihaz, uzaktan yönetilebilir./ppÇok yönlü sensör sistemiyle mobilya altları gibi ulaşılması zor alanlar da temizlenebilir. /p');
        $this->assertSame([], $qc['pairs']);
        $this->assertContains('<p>Roborock Qrevo C Pro istasyonlu', $qc['prose']);
        $this->assertContains('yaratır.</p><h2>Güçlü Emiş Performansıyla Derinlemesine Temizlik Yapın</h2><p>Cihazın 60 W', $qc['prose']);
        $this->assertContains('<p>2.5 litrelik toz haznesi', $qc['prose']);
        $this->assertNotContains('/ph2', $qc['prose']);
        $this->assertNotContains('pRoborock', $qc['prose']);
        // eğik çizgili gerçek yazılar bozulmaz
        $this->assertContains('m²/dak. ve Zaman/hafta', \Sp\Modules\Catalog\DescriptionTemplate::parse('<p>Süre m²/dak. ve Zaman/hafta programlama vardır.</p>')['prose']);

        // tire ile sıralanmış maddeler listeye döner
        $rd = \Sp\Modules\Catalog\DescriptionTemplate::parse('Süpürgeci RD1 Islak-Kuru Dikey Süpürge Islak kuru sert zeminlerdeki tüm su ve kiri temizler, süpürür ve siler. Evinizin herzaman temiz ve yerlerinizin pürüzsüz olmasını sağlar. Ürün Özellikleri - 2 Yıl Resmi Türkiye Garantili. - Ürün kutu ağırlığı : 6,3 kg - Ürün ağırlığı : 4,3 kg - Kablosuz kullanım özelliği. - Hem ıslak hem kuru temizleme özelliği. - 720 ml kirli su hazne kapasitesi.')['prose'];
        $this->assertContains('olmasını sağlar.</p><p><strong>Ürün Özellikleri</strong></p><ul><li>2 Yıl Resmi Türkiye Garantili</li><li>Ürün kutu ağırlığı: 6,3 kg</li>', $rd);
        $this->assertContains('Islak-Kuru', $rd);

        // düz yazıya dokunulmaz, yalnız boşluk ve noktalama düzelir
        $prose = '<p>iRobot Roomba ile evinizi temizleyin .Güçlü emiş sağlar,sessiz çalışır.LED ekranı vardır. Akıllı haritalama yapar.</p>';
        $id2 = $app->container->get('catalog')->save(['name' => 'Robot Süpürge', 'price' => 100, 'stock' => 1, 'track_stock' => 1, 'active' => 1, 'description' => $prose]);
        $b2 = $this->request('GET', $this->url($app, $id2))->body;
        $this->assertContains('iRobot Roomba ile evinizi temizleyin. Güçlü emiş sağlar, sessiz çalışır. LED ekranı vardır.', $b2);

        // <dl> özellik listesi de tabloya gelir
        $id3 = $app->container->get('catalog')->save(['name' => 'Dikey', 'price' => 100, 'stock' => 1, 'track_stock' => 1, 'active' => 1,
            'description' => '<dl><dt>Ürün Tipi</dt><dd>Dikey Süpürge</dd><dt>Renk</dt><dd>Siyah</dd></dl>']);
        // kayıtta da bitişmez: özellik listesi tabloya döner (bitişik metnin kaynağı buydu)
        $this->assertContains('<table><tbody><tr><td>Ürün Tipi</td>', (string) $db->value('SELECT description FROM products WHERE id = ?', [$id3]));
        $this->assertContains('<th>Renk</th><td>Siyah</td>', $this->request('GET', $this->url($app, $id3))->body);

        // yönetimde kaç üründe ayrıldığı görünür
        $this->loginAsAdmin();
        $admin = $this->request('GET', '/yonetim/urun-aciklama-sablonu')->body;
        $this->assertContains('Bitişik yazılmış özellik metinleri', $admin);
        $this->assertContains('<strong>1</strong> üründe ayrıldı', $admin);
        $this->assertContains('FANTOM Hamarat P 1500', $admin);
    }
}
