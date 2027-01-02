# Test sonuçları

Tarih: 2 Ocak 2027 (ilk sürüm 29 Aralık 2026). Bu belgede yalnızca gerçekten çalıştırılan denemeler yazılıdır; çalıştırılamayanlar "Denenmedi" bölümündedir.

## 1. Otomatik test takımı

`php tests/run.php` (472 test). Son tur ana dalın fe7b7c0 commit'inde (2 Ocak 2027) koşuldu; her birleşim temiz veritabanıyla baştan çalıştı.

| PHP | Veritabanı | Sonuç | Süre |
|---|---|---|---|
| 8.3.6 | SQLite (bellekte) | 472 geçti, 0 başarısız | 90 sn |
| 8.3.6 | MariaDB 10.11.14 | 472 geçti, 0 başarısız | 318 sn |
| 8.2.37 (resmî PHP kaynağından derlendi) | SQLite (bellekte) | 472 geçti, 0 başarısız | 79 sn |
| 8.2.37 (resmî PHP kaynağından derlendi) | MariaDB 10.11.14 | 472 geçti, 0 başarısız | 328 sn |
| 8.1.2 (Ubuntu 22.04 paketleri) | SQLite (bellekte) | 472 geçti, 0 başarısız | 79 sn |
| 8.1.2 (Ubuntu 22.04 paketleri) | MariaDB 10.11.14 | 472 geçti, 0 başarısız | 324 sn |

Ürünleri toplu sil (2 Ocak 2027, ProductPurgeTest ve SupurgeciStoreTest::testPurgedProductsAreNotImportedAgain, ayrıca elle): 19:54 paketi kuruldu,
Süpürgeci aktarımı örnek beslemeyle çalıştırıldı, yeni paket eski önbellekle üstüne açıldı (yedek alındı, yönetimde 700 sayfa hatasız). Tarayıcıda iki yedek
parça kategorisi seçildi, sayfa "5 ürün silinecek · Süpürgeci: 5 ürün" gösterdi, SİL yazılınca 5 ürün fotoğraflarıyla silindi; aktarım yeniden çalışınca
5'i "atlandı" sayıldı ve geri gelmedi, öteki ürünler açık ve stoklu kaldı.

2 Ocak 2027 paketinin denemeleri: canlı sitenin ürün beslemesinden (rafimda.com.tr/feed/urunler.xml) alınan gerçek açıklamalar
(PHILIPS, Roborock S9/Qrevo, MOVA, Bosch, Dyson, Samsung, RD1, Mioji) ayrıştırıldı ve testlere kondu (DescriptionTemplateTest). Sunucu önbelleği
denemesi (OpcacheTest ve elle): Apache + PHP 8.1 sunucusunda opcache.validate_timestamps=0 ile 19:54 paketi (defffcb) kuruldu ve sayfalar
önbelleğe alındı; yeni paket önbellek yenilemesi olmadan açıldığında eski kod çalışmayı sürdürdü (PHILIPS açıklaması bitişik kaldı), yenilemeyle
ilk istekte yeni kod geldi (açıklama tabloya ayrıldı, şablon sayfası 3 ürünü saydı). Aynı kurulumda yönetimde 700, satıcı panelinde 56 sayfa
hatasız açıldı; sepete ekleme ve ödeme sayfası çalıştı (gerçek ödeme kuruluşu denenmedi).

1 Ocak akşamı turu (defffcb, 466 test): PHP 8.2 + MariaDB turunda MarketingTest::testDealRestartButtonAndAutoRotationKeepsSectionFull bir kez başarısız oldu: otomatik saatlik
fırsatta biri bitince sıradaki ürün o turda başlamadı. Aynı test aynı ortamda 5 kez yeniden koşuldu, 5'inde de geçti; öteki beş ortamda
ve önceki bütün turlarda geçmişti. Saniye sınırına bağlı, ara sıra görülen bir zamanlama durumu olduğunu düşünüyorum; bugünkü değişikliklerle
ilgili değil. Canlıda etkisi, fırsat alanının bir zamanlanmış görev turu boyunca (en çok 5 dakika) bir ürün eksik kalmasıdır. İncelenmek üzere not edildi.

1 Ocak 2027 akşamı eklenen testler: varsayılanı açık ayarların kaydedince kapanmaması ve kapalı kalanlar için panel uyarısı
(SettingsDefaultsTest, 3); açıklamalarda düz "br" ve kaçışlı etiket kalıntıları, büyük harfle biten birimden sonra bitişik metin sınırı
(DescriptionTemplateTest, +2); Süpürgeci yedek parçaları, yönetimden kapatıp açma, ana sayfa vitrininde parçaların sona kalması,
aramada i ile ı (SupurgeciStoreTest, +3); yönetim ve satıcı paneli araması (PanelSearchTest, 3).

Güncelleme denemesi (1 Ocak akşamı): 1 Ocak 17:11 paketi (SHA-256 b940144d...) temiz kuruldu, Süpürgeci aktarımı örnek beslemeyle çalıştırıldı
(3 süpürge), yeni paket üstüne açıldı. İlk istek 200 döndü, otomatik güncelleme veritabanı yedeği aldı, Süpürgeci aktarımına iki yedek parça
kuralı eklendi ve ilk aktarım yeniden sıraya girdi; aktarım yeniden çalışınca 5 parça doğru yedek parça kategorilerine geldi, temizlik
malzemesi gelmedi. Yönetim panelinde 700 sayfa gezildi, hata yok.

1 Ocak 2027 eklenen testler: satıcı paneli ürün analizi ve veri ayrımı, yönetimde satıcı/kategori kırılımı (SellerAnalyticsTest, 3); yönetimden satıcı ekleme,
sözleşme onayı, tamamen silme ve açık iş varken engelleme (VendorAdminManageTest, 3); Rafi hazır soruları ve yönetimden düzenleme (RafiTest, +2);
mağaza sayfası sekmeleri, mağaza içi arama, satıcının tasarımı, site dışı bağlantı ve başka satıcının ürünü engeli, yönetimin görsel kaldırması
(StoreDesignTest, 3); değerlendirme bölümü, faydalı oyu, hangi satıcıdan alındığı, konulu soru-cevap, Gemini özeti (ad gönderilmemesi, 429'da durma,
anahtarsız gizlenme) (ReviewsQaSectionTest, 6). Gemini ve SMS gibi dış servisler testlerde sahte sunucuyla denendi; gerçek Gemini hesabıyla denenmedi.

30 Aralık eklenen testler: satıcı aktarımını yönetimden ve satıcı panelinden cron beklemeden başlatma, sayfa açıkken ilerletme, kaynak sitenin
bot doğrulama sayfası döndürmesinde Türkçe açıklama (tests/FeedStartTest.php, 4 test). Canlı kurulumda (rafimda.com.tr) cron eklendikten sonra
Süpürgeci aktarımı tarayıcıdan dışarıdan kontrol edildi: 531 ürün (244 robot, 287 dikey), supurgeci.com.tr kategorileriyle aynı sayıda; örnek fiyatlar aynı.

29 Aralık akşam eklenen testler: ücretli vitrin (ana sayfa vitrini ve kategori sponsorluğu: paketler, kategori çarpanı, bakiyeden ve havaleyle ödeme,
onay, ret ve iptalde iade, sıra sınırı ve planlama, sırayla gösterim, tıklama ve sipariş sayımı, 6 kartta 1 karıştırma, satıcılar arası ayrım) ve
kurulumda gelen tanıtım slider ve bannerları. Önizleme kurulumunda (MariaDB) vitrin bandının ana sayfayı hataya düşürdüğü görüldü: sütun adı
`cursor` MariaDB'de ayrılmış kelime. Ad değiştirildi (PR #64), vitrin ve tanıtım testleri MariaDB'de ayrıca koşuldu, sonra bütün matris baştan koşuldu.

29 Aralık öğleden sonra eklenen testler: bol slider ve ürün vitrini (HomeRichTest), Satıcı ol ve Satıcı girişi bağlantıları, Süpürgeci mağazası
(yalnızca robot ve dikey süpürge, sitedeki fiyat ve stok, onaysız yayın), tek sayfada çok satıcı ve Buybox, logo ve favicon'lar, uyuşmazlık,
müşteri-satıcı mesajlaşması (iletişim bilgisi gizleme dahil), Rafi alışveriş asistanı, çözümlenemeyen aktarım adresi.

İlk PHP 8.1 turunda 4 test (Excel dışa aktarma) başarısız oldu; neden düzeltildi (PR #36). İlk PHP 8.2 turunda 2 görsel testi başarısız oldu:
test için derlenen PHP'de GD'nin WebP desteği eksikti (yazılım bu durumda PNG'ye döner, test WebP bekler). Test ortamı WebP ile yeniden derlendi,
iki birleşim de baştan koşuldu ve geçti. Natro'nun PHP sürümlerinde GD WebP desteği standarttır; kurulum sihirbazı gereksinimleri denetler.

Bu turda eklenen testler: tasarım sistemi (renk rolleri ve WCAG karşıtlığı), ana sayfa 14 bölüm ve panel seçimleri, sana özel öneriler,
ürün kartında satıcı/puan/teslim ve teklif tablosu, mobil alt menü, arama (yazım hatası, Türkçe karakter, popüler aramalar, kişisel veri
kaydedilmemesi), performans (ürün sayısı artınca sorgu sayısının artmaması, ekrana göre görsel, indeksler), Süpürgeci kalıntılarının
temizliği, boş sitenin canlı kontrolünde bulunan sorunlar (menü, altbilgi, genel sözleşme sayfası, www yönlendirmesi, 403).

Takımın kapsadığı başlıca akışlar: satıcı başvurusu ve onayı, satıcı paneli ve personel rolleri, ürün onayı ve kilit, varyant ve Excel ile toplu
yükleme, sipariş bölme, paket başına kargo ve etiket, iptal, iade ve otomatik para iadesi, kategori bazlı komisyon, hakediş defteri ve 15 günlük
bekleme, ödeme listesi ve mutabakat, davet ödülleri, satıcı puanı ve rozetler, şikâyet ve fikri mülkiyet süreci, soru-cevap, yorum ve satıcı
yanıtı, yardım merkezi, yasal sayfalar ve sözleşmeler, SMS firmaları, ödeme kuruluşları (sahte sunucuyla), kargo API'leri (sahte sunucuyla),
e-fatura (sahte entegratörle), otomatik güncelleme, boş kurulum (örnek mağaza, ürün, sipariş ya da hazır ürün aktarma kaynağı gelmez).

## 2. Güvenlik (SecurityMatrixTest, takımın içinde)

| Denetim | Sonuç |
|---|---|
| Satıcı A, satıcı B'nin ürününü ve paketini açamaz, düzenleyemez, silemez, kargo/iptal/etiket işlemi yapamaz, listelerde görmez | Geçti |
| Satıcı yönetim paneline, girişsiz kullanıcı iki panele de giremez | Geçti |
| CSRF jetonu olmadan sepet, yönetici girişi, satıcı girişi, kayıt reddedilir | Geçti |
| Mağaza adı, ürün adı ve aramadaki betik ve olay öznitelikleri kaçışlı gösterilir (XSS) | Geçti |
| Arama ve filtrelerde SQL enjeksiyonu denemeleri 500 vermez, veri sızdırmaz | Geçti |
| PHP içerikli belge ve görsel yüklemesi reddedilir; yükleme klasörlerinde PHP çalışmaz | Geçti |
| 127.0.0.1, localhost, 169.254.169.254, özel ağlar, ::1, file://, gopher:// adreslerine sunucu isteği gitmez (SSRF) | Geçti |
| Yönetim girişinde ve satıcı başvurusunda istek sınırı (429) | Geçti |
| Aynı ödeme bildirimi 3 kez gelince paket, stok düşümü ve hakediş bir kez yazılır; bakiyeyi aşan ikinci ödeme reddedilir | Geçti |

## 3. Dağıtım paketiyle temiz kurulum

Ortam: Docker'da Ubuntu 22.04, Apache 2.4 + mod_php 8.1.2, MariaDB 10.11.14. Natro'yu taklit eden kısıtlar:
`disable_functions = exec, shell_exec, system, passthru, proc_open, popen, pcntl_exec, symlink, link, putenv, set_time_limit, stream_socket_client, show_source, dl`,
`open_basedir = site klasörü:/tmp`, `upload_max_filesize = 64M`, `memory_limit = 256M`.

| Adım | Sonuç |
|---|---|
| Zip açıldı, sihirbaz HTTP üzerinden dolduruldu (son tur, 29 Aralık gece) | Kuruldu; 115 tablo; ürün ve sipariş 0; Rafımda'nın kendi (ürünsüz) mağazası ve Süpürgeci mağazası ile onun aktarım tanımı; 12 tanıtım görseli (5 ana slider, 3 ara slider, 4 banner) ve 6 vitrin paketi |
| Önizleme için örnek ürün ve iki vitrin kampanyası eklendi (yalnızca önizleme kurulumunda) | Ana sayfa bandı "Sponsorlu" etiketiyle satıcının ürünlerini sırayla gösterdi, kategori sayfasında sponsorlu bant çıktı, satıcı panelinde faydalar, paketler ve gösterim sayısı göründü |
| Gizli klasörler (`core`, `config`, `storage/logs`, `storage/private`, `storage/labels`, `docs`, `.htaccess`, `VERSION.json`) | Hepsi 403 |
| Yönetim panelindeki bütün bağlantılar gezildi (giriş yapılmış, son tur) | 1.996 sayfa, hatalı sayfa yok |
| Vitrin bağlantıları gezildi | Hatalı sayfa yok (ilk turda bulunan eksik satıcı sözleşmesi sayfası PR #37 ile eklendi) |
| Satıcı başvurusu HTTP formuyla, iki PDF belgeyle | Kaydedildi, belgeler `storage/private` altında, web'den erişilemez |
| Satıcı onayı, satıcı ürünü, sepet, ödeme (test kartı), satıcı paketi, kargoya verildi, teslim edildi | 800 TL satış, %10 komisyon 80 TL, 720 TL hakediş 15 gün sonrasına yazıldı |
| 15 gün sonrası taklit edildi, ödeme listesi ve ödeme kaydı | 720 TL ödenebilir göründü, ödeme kaydı sonrası bakiye 0 |
| `cron.php` aynı kısıtlarla | Zamanlanmış görevler çalıştı. Süpürgeci aktarımı test sunucusunda "Adres bulunamadı (alan adı çözümlenemedi)" diye durdu: test ortamının internete çıkışı yok. Hata panelde açıkça görünüyor, site etkilenmiyor |
| Daha sıkı `open_basedir` (geçici klasör listede yok) | Sihirbaz "Dosya yükleme" satırını kırmızı gösterip kurulumu durdurdu, ne yapılacağını yazdı (PR #38) |

## 4. Güncelleme ve geri alma

| Adım | Sonuç |
|---|---|
| Eski sürüm (commit 73979e2) kuruldu, satıcı, ürün, sipariş ve hakediş verisi oluşturuldu | Tamam |
| Yeni paket eski dosyaların üstüne açıldı, site açıldı | İlk istek 233 ms'de yedek aldı ve veritabanını güncelledi; eski sipariş ve bakiye korundu |
| Güncelleme sonrası yönetim paneli gezildi | 1.987 sayfa, hatalı sayfa yok |
| Geri alma: eski dosyalar geri kondu, kendiliğinden alınan yedek `mysql` ile içe aktarıldı (phpMyAdmin İçe Aktar ile aynı) | Site eski sürümde açıldı, veri yedeğin alındığı andaki gibi; yönetim paneli 1.986 sayfa hatasız |
| Yeniden güncelleme bu kez `cron.php` ile | Güncelleme ve zamanlanmış görevler sorunsuz |
| Son tur: rafimda.com.tr'deki sürümün zip'i (SHA-256 6715fa61…) kuruldu, satıcı ve ürün eklendi, yeni zip üstüne açıldı | İlk istekte güncellendi; ana sayfa 14 bölümlük düzene geçti, arama terimleri tablosu ve vitrin indeksleri eklendi, satıcı ve ürün korundu, ürün sayfası ve yazım hatası düzeltmeli arama çalıştı |
| Son tur: güncellenmiş sitede yönetim paneli gezildi | 1.983 sayfa, hatalı sayfa yok |
| 29 Aralık akşam turu: rafimda.com.tr'deki sürümün zip'i (SHA-256 3072b67c…) kuruldu, satıcı başvurusu eklendi, yeni zip üstüne açıldı | İlk istekte güncellendi; ana sayfa 26 bölümlük bol vitrin düzenine geçti, Süpürgeci mağazası ve aktarımı, uyuşmazlık ve mesaj tabloları geldi, eski başvuru korundu, logo yeni |

| 29 Aralık gece turu: rafimda.com.tr'deki sürümün zip'i (SHA-256 3072b67c…) kuruldu, satıcı başvurusu eklendi, son zip üstüne açıldı | İlk istekte güncellendi (vitrin modülü 1.12 → 1.17, vitrin 1.5 → 1.7); ücretli vitrin tabloları ve ana sayfa bandı geldi, boş olan slider yerlerine tanıtım görselleri eklendi, satıcılar korundu |
| 29 Aralık gece turu: güncellenmiş sitede yönetim paneli gezildi | 2.013 sayfa, hatalı sayfa yok |
| 1 Ocak akşam turu: 1 Ocak sabah zip'i (SHA-256 e2e5dec1…) kuruldu, örnek ürün ve fırsat eklendi, yeni zip üstüne açıldı | İlk istekte yedek alındı, site açıldı; ürünler korundu, ürün sayfası açıklama şablonuyla, fırsat şeridinde kopya kartlar tıklanır |
| 1 Ocak akşam turu: güncellenmiş sitede gezinti | Yönetim 600 sayfa, satıcı paneli 62 sayfa, hatalı sayfa yok |

Geri alma son turda yeniden denenmedi; yöntem (eski dosyalar ve kendiliğinden alınan yedek) yukarıdaki turda denendi ve değişmedi.

## 5. Ekran genişlikleri

Chrome 131 (headless), 360, 768 ve 1366 px; ana sayfa, arama, ürün, sepet, satıcı başvurusu, yardım, KVKK, müşteri girişi, satıcı ve yönetim girişi.
Sonuç: hiçbir sayfada yana taşma yok, JavaScript hatası yok. İlk turda 360 px ana sayfada bulunan taşma PR #40 ile düzeltildi. Son turda (29 Aralık akşam) 30 sayfa-genişlik
birleşiminin 30'u temiz. Örnek veriyle çekilen önizlemede telefonda Rafi kutusundaki "Sor" düğmesinin taştığı görüldü ve düzeltildi. Telefonda (390 px) dokunma alanı ölçümü (`tests/tools/touch.py`): başlık simgeleri, alt menü, favori ve paylaş düğmeleri en az 44 px;
44 px'ten küçük kalanlar yalnızca 44 px yüksekliğindeki etiketlerin içindeki onay kutuları.
Araç: `tests/tools/responsive.py`.

## 6. Erişilebilirlik

axe-core 4.10.2, WCAG 2.0/2.1/2.2 A ve AA kuralları, 360 ve 1366 px. Vitrin 10 sayfa, yönetim paneli 6 sayfa, satıcı paneli 5 sayfa.
Sonuç: ciddi ve kritik bulgu 0 (düzeltmeden önce vitrinde 56, panellerde 17). Son turda (29 Aralık akşam, Rafi kutusuyla) vitrin ve paneller yeniden tarandı: 0 (yeni tasarımda 404 sayfasında
bulunan tek karşıtlık bulgusu PR #46 ile düzeltildi). Araç: `tests/tools/a11y.py`, `tests/tools/a11y_panels.py`.

## 7. Kurulu canlı site (rafimda.com.tr, yalnızca bakarak)

29 Aralık 2026, Yakup'un kurduğu sitede ayar değiştirilmeden ve form gönderilmeden: HTTPS ve http→https çalışıyor, kurulum ekranı kapalı, `config` ve
`VERSION.json` 403, kategori, satıcı başvurusu, satıcı girişi ve taslak yasal sayfalar açılıyor. Bulunan altı kod sorunu PR #44 ile düzeltildi
(boş sitede menü, altbilgide boş sütun, genel sözleşme sayfasında boş tablo, eski WhatsApp yazısı, www yönlendirmesi, süresi dolan formda 500).
Yönetim paneline giriş yapılmadı.

## Denenmedi

- **Natro sunucusunun kendisi:** kurulum Natro'yu taklit eden temiz bir sunucuda denendi; Natro'daki LiteSpeed ve gerçek PHP ayarlarıyla
  ilk kurulum test alan adında yapılmalı.
- **Süpürgeci beslemesinden gerçek aktarım:** test ortamı supurgeci.com.tr'ye bağlanamıyor. Aktarım sahte beslemeyle test edildi;
  ilk gerçek aktarım canlıda cron ile çalışır, sonucu yönetimde Ürün aktarımları sayfasında görünür.
- **Gerçek ödeme, kargo, SMS ve e-fatura hesapları:** API anahtarı olmadığı için bağlantılar sahte sunucularla denendi. Netgsm ve JetSMS
  bağlantıları resmî belge yerine açık kaynak istemcilere göre yazıldı; canlıda "Deneme SMS'i gönder" ile denenmeli.
- **Ekran okuyucuyla elle erişilebilirlik denemesi:** yalnızca otomatik tarama yapıldı.
- **Yük testi:** aynı anda çok sayıda ziyaretçiyle deneme yapılmadı.
