# Rafımda planı

Son güncelleme: 28 Aralık 2026 (satıcı katmanı eklendi)

## Amaç

rafimda.com.tr'yi tamamen bize ait bir yazılımla, çok satıcılı bir pazaryeri olarak yeniden yazmak.
Yeni sistem üç şeyi birlikte taşıyacak:

1. Eski Rafımda'da olan her özellik (satıcı sistemi, XML merkezi, pazaryeri bağlantıları, hukuki belgeler,
   kampanya, vitrin, Rafi asistanı, kategori ağacı, komisyon kuralları, yardım videoları ve diğerleri).
2. Süpürgeci yazılımının güçlü tarafları (kendi çekirdeği, katalog, sepet ve sipariş, ödeme, kargo,
   XML/Excel aktarma, yorumlar, sorular, iadeler, kupon, buybox, e-fatura, yedekleme, SEO, mobil uygulama).
3. Pazaryeri için yeni yazılacak parçalar (aşağıda).

Bu depo eski Rafımda deposundan (rafimda-platform) hiçbir kod ve geçmiş taşımaz. Başlangıç kodu
Süpürgeci yazılımının 28 Aralık 2026 tarihli en güncel dalıdır.

## Verilen kararlar

- **Temiz kurulum:** eski Rafımda'da veri yok, veri taşıma yapılmayacak.
- **Para akışı:** müşterinin ödemesini Rafımda tahsil eder, satıcıya hakedişini kendisi öder.
  Hakediş katmanı, ileride iyzico veya PayTR'nin pazaryeri (bölünmüş ödeme) çözümüne geçmek kolay olacak
  şekilde ayrı yazılacak: sipariş kalemleri, satıcı cüzdan defteri ve ödeme listesi ödeme kuruluşundan bağımsız.
- **Satıcılar ücretsiz:** mağaza açmak ücretsiz, yalnızca tamamlanan satıştan komisyon alınır. Abonelik paketi yok.
- **Marka renkleri:** lacivert, turuncu, beyaz.
- **Depo:** bu yeni depo (Atici69/rafimda). Eski rafimda-platform deposu, her şey buraya geçtikten sonra
  Yakup'un onayıyla silinecek.
- **Kapsam:** Süpürgeci'den daha ileri, tam bir pazaryeri.
- **Aynı ürün:** tek sayfada çok satıcı (Yakup, 29 Aralık 2026: "Tek sayfada çok satıcı"; 28 Aralık'taki "her satıcıya ayrı sayfa" kararının yerine). Aynı barkodlu ürünler birleşir, listede ve aramada tek kart (öne çıkan teklif, Buybox) görünür, ürün sayfasında "Tüm satıcılar" tablosu çıkar. Buybox kuralı Ayarlar › Pazaryeri'nden: yalnızca fiyat ya da fiyat + satıcı puanı + kargo hızı (varsayılan). Satıcı var olan ürüne barkodla yalnızca fiyat ve stok girerek teklif verir.
- **Komisyon:** kategoriye göre, varsayılan %10 (yönetimden değişir), ürüne özel oran; kargo ücretine varsayılan olarak komisyon yok.
- **Kargo:** bütün satıcılar Rafımda'nın kargo anlaşma koduyla gönderir; kargo bedeli satıcı bakiyesinden düşülür.
- **Hakediş:** teslimden 15 gün sonra ödenebilir.
- **Satıcı kabulü:** şirketler ve şahıs şirketleri, her başvuru elle onaylanır.
- **Davet:** davet eden satıcı, davet ettiği satıcının ilk 12 ayındaki satışlarından %2 pay alır (Rafımda'nın komisyonundan);
  davetle gelen satıcının komisyonu ilk 12 ay 2 puan indirimli. İkisi de ayar.

## Bu depoda şu an ne var

- Süpürgeci çekirdeği ve modülleri; Süpürgeci adı ve robot süpürgeye özel metinler Rafımda'ya çevrildi.
- Çıkarılanlar: "Robotunu sat" (ikinci el robot alımı), robot/dikey süpürge parça bulucu ve parça asistanı,
  dikey süpürge metin düzeltmesi, Süpürgeci'nin hazır kampanya görselleri, mobil uygulamadaki parça bulucu sekmesi.
- Tema: `themes/rafimda` (lacivert/turuncu renkler). Logo dosyaları geçici çizimdir, gerçek Rafımda logosuyla değiştirilmeli.
- Kategori ağacı: eski Rafımda'nın Trendyol tarzı ağacı (15 ana kategori, toplam 1112 kategori; 28 Aralık 2026'da büyük kategoriler 4. seviyeye ayrıldı, 385 alt kategori) veri olarak
  `modules/catalog/data/kategori-agaci.json` dosyasında; boş kurulumda otomatik yüklenir.
- **Satıcı katmanı** (`modules/vendor`, ayrıntı: [PAZARYERI.md](PAZARYERI.md)): başvuru ve onay, satıcı paneli ve roller,
  ürün onayı, mağaza sayfası, diğer satıcılar kutusu, sipariş bölme ve paket başına kargo, kategori bazlı komisyon,
  hakediş defteri, 15 günlük bekleme, ödeme listesi ve mutabakat, davet sistemi.
- Testler (29 Aralık 2026): PHP 8.3 ve 8.1, SQLite ve MariaDB 10.11 ile tam takım; sonuçlar [TEST-SONUCLARI.md](TEST-SONUCLARI.md).
  Dağıtım paketi (`php bin/build-release.php`) Natro benzeri sunucuda (Apache, PHP 8.1, kapalı işlevler, open_basedir) temiz kurulum,
  uçtan uca sipariş → hakediş, güncelleme ve geri alma ile denendi. Natro'nun kendisinde henüz denenmedi.
- Kurulumda KVKK, çerez, iade, ödeme ve kargo, hakkımızda ve satıcı sözleşmesi sayfaları **taslak** metinle açılır; yeni paket yüklenince
  ilk istek yedek alıp veritabanını kendiliğinden günceller.

### Bilinen artıklar (sıradaki işte temizlenecek)

Katalogdaki bazı kurallar hâlâ Süpürgeci'nin kategori düzenine göre yazılı ve yalnızca o kategori adları
varsa çalışır; Rafımda ağacında etkisizdir:

- `CategoryLayout`, `CategoryAudit`, `BrandHub`, `PriceAudit`, `MarketPrice` (robot/dikey süpürge türleri, marka sayfası başlıkları, piyasa fiyatı).
- Ana sayfadaki karışık vitrin ve büyük kategori kartları (`Storefront`), menü sıralaması.
- Testler bu kuralları küçük bir sabit test ağacıyla dener (`tests/support/kategori-test-agaci.json`).
- Bazı panel örnek metinleri (ör. "Roborock S7 bakım seti").

Bu kodlar, pazaryeri kategori düzeni yazılırken genel hâle getirilecek ya da kaldırılacak.

Süpürgeci'nin henüz birleşmemiş üç dalı alınmadı: `wip-growth` (test edilmemiş taslak),
`feature/automatic-seo-system` (cPanel paket denemeleri), `feature/saatlik-firsat-tumunu-gor-oklar`
(aynı iş sonradan ana dala yeniden yazıldı).

## Yazılacak pazaryeri parçaları

Kaynak: Rafımda inceleme raporu (28 Aralık 2026). Boyutlar kaba tahmindir.

### Açılış için şart

✓ = satıcı katmanında yazıldı (28 Aralık 2026).

1. ✓ **Satıcı başvurusu ve hesabı:** form, vergi ve IBAN bilgisi, belge yükleme, sözleşme onayı, yönetici onayı.
2. ✓ **Satıcı paneli:** ayrı giriş, personel rolleri, yönetim paneliyle aynı görünüm.
3. ✓ **Satıcıya ait ürün:** her ürün bir satıcının; her satıcının kendi ürün sayfası, ürün sayfasında satıcı adı ve
   aynı barkodlu ürünler tek sayfada birleşir: "Tüm satıcılar" tablosu ve panelden ayarlanan Buybox (29 Aralık kararı).
4. **Satıcılar arası sıralama:** aynı ürünü satanlar arasında hangisinin önce çıkacağı (fiyat, satıcı puanı, kargo hızı, stok);
   şimdilik diğer satıcılar kutusu fiyata göre sıralı. Sıralama kuralları yazılı olarak açıklanmalı. (Orta)
5. Kısmen ✓ **Ürün onayı ve katalog düzeni:** onay kuyruğu ve ret sebebi var; yasaklı kelime ve kopya ürün denetimi yok. (Orta)
6. ✓ **Satıcı ürün yükleme ve çekme:** XML, .xlsx, .xls, CSV; öğrenen kategori eşleme; varyant; satıcının sitesine XML bağlantısı ([URUN-AKTARMA.md](URUN-AKTARMA.md)).
   Kalan: satıcı formunda elle sıfırdan varyant oluşturma (var olan seçeneklerin fiyat ve stoğu düzenlenebiliyor).
7. ✓ **Sipariş bölme:** tek sepet, satıcı başına alt sipariş, paket başına kargo ücreti ve ücretsiz kargo sınırı.
8. Kısmen ✓ **Satıcı sipariş ve kargo ekranı:** hazırlanacak, kargoya ver (Rafımda kargo kodu), takip numarası, teslim, iptal,
   2 günü geçen paket uyarısı var; kargo etiketi ve kargo API'sinden otomatik teslim bilgisi yok. (Orta)
9. ✓ **Komisyon motoru:** varsayılan %10, kategori ve ürün bazlı oranlar, kalem bazlı hesap.
10. ✓ **Cüzdan, hakediş ve ödeme:** yalnızca eklenen defter, teslimden 15 gün sonra ödenebilir, iade ve iptalde ters kayıt,
    ödeme listesi (CSV), tahsilat ve hakediş mutabakatı.
11. Kısmen ✓ **Mağaza sayfası:** logo, tanıtım, puan ortalaması, ürünler; kapak görseli ve takipçi yok. (Küçük)
12. Kısmen ✓ **Yönetici pazaryeri ekranları:** satıcı listesi, askıya alma, düzeltme kaydı (ceza); satıcı performans raporu yok. (Orta)
13. ✓ **Davet sistemi:** satıcıya ve Rafımda'ya özel bağlantı ve kod, davet payı, davetli indirimi, davet raporu.

### Açılış öncesi eksikler (karşılaştırma raporundan, 28 Aralık 2026)

14. ✓ **Kategori özellikleri ve özellik filtreleri:** Katalog › Kategori özellikleri; özellik alt kategorilere geçer; zorunlu, varyant oluşturan,
    filtrede görünen işaretleri; satıcı ve yönetim ürün formunda alanlar; ürün sayfasında teknik özellik; kategori sayfasında filtre (`?oz[renk][]=siyah`).
    Kalan: "varyant oluşturan" işaretinden satıcı formunda otomatik varyant (satıcı varyantları işiyle birlikte).
15. ✓ **Ürün yalnızca en alt kategoriye** eklenir (satıcı ve yönetim formu; ayar `catalog.leaf_only`). Ağaç 4 seviyeye kadar (1112 kategori, PR #10).
16. ✓ **Ürün sayfasında satıcı adı.**
17. ✓ **Ürünü/satıcıyı şikâyet et:** ürün sayfasında form, yönetimde Şikâyetler, satıcıya iletme, yanıt süresi, gerekçeli karar. Satıcı kimliği ürün ve mağaza sayfasında.
18. ✓ **Sıralama kuralları** sayfası (`siralama-kurallari`). "Reklam" etiketi reklam alanlarıyla birlikte gelecek.
19. ✓ **Tahmini teslim tarihi** ve ürün/mağaza bazlı kargoya veriliş süresi, son kargo tarihi, gecikme uyarısı.
20. ✓ **Desi tablosu:** Pazaryeri › Kargo desi tablosu; satıcıdan düşülen kargo bedeli desiye göre.
21. ✓ **Satıcı girişinde doğrulama kodu** (SMS firması bağlanınca SMS, o zamana kadar e-posta) ve onaylı IBAN değişikliği.
22. ✓ **Tahsilat ve hakediş mutabakatı:** hakediş ekranında özet, Pazaryeri › Günlük mutabakat'ta gün gün yatan tutar ve kesinti eşleştirmesi.
23. ✓ **Beş SMS firması** (Netgsm, İleti Merkezi, Mutlucell, JetSMS, Verimor) sıralı yedekle (PR #4) ve **satıcı ürün araçları** (varyant, Excel ile toplu yükleme ve fiyat-stok, tatil modu, arşiv, yeniden onay; PR #5).
24. ✓ **İptal, iade ve para iadesi:** iyzico ve PayTR'de otomatik iade, müşteri ve satıcı kalem iptali, satıcı iade ekranı, iade fotoğrafı, iade edilemeyen kategoriler (PR #7).
25. ✓ **Satıcıya güven:** satıcıya sor, satıcı değerlendirmesi, mağaza takibi, 0-10 satıcı puanı (PR #8).
26. ✓ **Finans:** hesap ekstresi, ödeme takvimi, satıcının pakete müşteri faturası eklemesi, aylık komisyon faturası; Rafımda e-faturası yalnızca kendi ürünleri (PR #9).

Ana şartname: Yakup'un geliştirme talebi (GitHub issue #6), depoda [GELISTIRME-TALEBI.md](GELISTIRME-TALEBI.md).

Tam özellik listesi (Trendyol ve Hepsiburada'nın her özelliği, ~330 satır): [docs/BACKLOG.md](BACKLOG.md). Sıra: önce "Açılış" satırları, sonra "Sonra", sonra "İleride" ve "Onları geçmek için".

### Açılıştan kısa süre sonra

- Kısmen ✓ İade ve iptalin satıcıya düşmesi (defterde ters kayıt var); itiraz akışı yok. (Orta)
- Satıcı puanı: sipariş sonrası değerlendirme, kargo hızı, iptal oranı. (Orta)
- Ürün sorularının satıcıya gitmesi, müşteri ile satıcı mesajlaşması. (Küçük-Orta)
- Faturalar: satıcının müşteriye kestiği fatura, Rafımda'nın satıcıya kestiği komisyon faturası. (Orta)
- Bildirimler ve destek talepleri (e-posta, SMS, panel bildirimi). (Küçük-Orta)

### Daha sonra

- Satıcının kendi pazaryeri hesaplarını (Trendyol, Hepsiburada, N11…) bağlaması. (Orta)
- Reklam ve vitrin alanları, kampanyaya katılım (satıcı talep eder, yönetici onaylar). (Orta)
- Rafi yardım asistanı ve yeni yardım videoları (Excel yükleme, XML yükleme, ürün ekleme, kategori eşleştirme, Trendyol, fiyat-stok). (Küçük-Orta)
- Bayi altyapısı (pasif). (Orta)

Bezos tedarikçisi iptal (28 Aralık 2026): Rafımda kendi ürün aktarmaz, ürünleri satıcılar yükler. Site boş teslim edilir (29 Aralık 2026: örnek mağaza, ürün ya da sipariş gelmez; genel XML/Excel aktarma aracı yönetimde durur, hazır kaynak ya da fiyat kuralı yoktur).

## Eski Rafımda'dan taşınacak içerik (kod değil)

- **Kategori ağacı:** taşındı (`modules/catalog/data/kategori-agaci.json`).
- **Marka metinleri:** "Aradığınız Her Şey, Rafımda!", "Rafında Yoksa, Rafımda Var!", satıcı bandı
  "Sadece %7 komisyon. Aidat yok. Mağazanı ücretsiz aç, yalnızca tamamlanan satıştan öde.", Öne Çıkan Mağazalar bölümü, Satıcı Ol düğmesi.
- **Hukuki belge listesi:** KVKK Aydınlatma Metni, Açık Rıza Metni, Gizlilik Politikası, Çerez Politikası,
  Çerez Tercihleri, Kullanım Koşulları, Üyelik Sözleşmesi, Satıcı Sözleşmesi, Pazaryeri Aracılık Sözleşmesi,
  Ön Bilgilendirme Formu, Mesafeli Satış Sözleşmesi, İptal ve İade Politikası, Cayma Hakkı Bilgilendirmesi,
  Teslimat ve Kargo Politikası, Ticari Elektronik İleti Onay Metni, Kişisel Veri Başvuru Süreci,
  Şikâyet ve Uyuşmazlık Süreci (Bayilik ve Alt Bayilik sözleşmeleri pasif taslak). Metinler avukata gösterilmeli.
- **Satıcı sistemi tasarımı:** başvuru ve belge akışı, personel rolleri, ürün onay kuyruğu, sipariş bölme,
  cüzdan defteri, teslimden 7 gün sonra hakediş (eski kurgu), iade ve iptalde ters kayıt.
- **Komisyon kuralları:** varsayılan oran, kategori ve ürün bazlı istisna.
- **Rafi:** Türkçe istek kuralları ("5 bin TL altı", "en ucuz", "karşılaştır").
- **Kategori ikonları (106 adet):** kaynağı bilinmediği için alınmadı; kaynağı netleşmezse yeniden çizilecek.

Taşınmayacaklar: eski yazılımın çekirdeği, temaları ve onlardan türeyen tema, abonelik paketleri.

## Açık sorular (Yakup'un kararı bekleniyor)

1. **Kategori ikonları:** 106 ikonun kaynağı ne?
2. **Komisyon faturası:** komisyon tutarları KDV dahil mi hariç mi gösterilecek?
3. **Hukuki metinler:** aracı hizmet sağlayıcı yükümlülükleri, satıcı sözleşmesi ve diğer sözleşmeler avukata kontrol ettirilecek mi?
4. **Davetli indirimi:** "ilk 12 ay %2" davetliye komisyondan 2 puan indirim olarak kuruldu (%10 → %8); farklı bir şey kastedildiyse ayardan değişir.

Yanıtlananlar (28 Aralık 2026): aynı ürün (her satıcıya ayrı sayfa), hakediş (15 gün), komisyon (kategoriye göre, %10, kargoya yok),
kargo (Rafımda kodu), satıcı kabulü (şirket ve şahıs şirketi, elle onay).

## Canlıya çıkmadan önce

- Vitrindeki geçici metinler ("Rafımda güvencesi", "Kolay iade" gibi) hakediş ve iade kuralları kesinleşince gözden geçirilmeli.
- Eski marka metni "Sadece %7 komisyon" artık geçerli değil: varsayılan komisyon %10.
- Taslak yasal metinler ve satıcı sözleşmesi taslağı (`/sayfa/satici-sozlesmesi`) avukata gösterilmeli, "TASLAK" satırı silinmeli.
- Ayarlar › Pazaryeri'de kargo firması, kargo anlaşma kodu ve paket kargo bedeli girilmeli.
- Gerçek logo, firma bilgileri (unvan, MERSİS, adres), ödeme (PayTR/iyzico), SMS, e-posta, e-fatura ve kargo hesapları girilmeli.
- Netgsm ve JetSMS bağlantıları resmî belgeyle doğrulanmadı: canlıda "Deneme SMS'i gönder" ile denenmeli.
- Test alt alan adında (test.rafimda.com.tr) [INSTALL-NATRO-TR.md](INSTALL-NATRO-TR.md) adımlarıyla kurulum ve bir deneme siparişi.
