<!-- Bu dosya Rafımda'nın ana yapılacaklar listesidir. Kaynak: karşılaştırma çalışmasının Claude Doc'u (2026-12-28, ~330 satır).
Bir satır bitince "Rafımda" sütunu "✓ Var (PR #n)" ya da "Kısmen ✓ (PR #n: eksik kalan)" olarak güncellenir; tablo sayıları başlangıç durumunu gösterir. -->
# Rafımda özellik listesi: Trendyol ve Hepsiburada’nın her özelliği

2026-12-28 · Yakup

Bu liste Rafımda’nın yapılacaklar listesidir: Trendyol ve Hepsiburada’da görülen yaklaşık 330 özelliğin 51’i Rafımda’da var, 72’si kısmen var, 201’i yok; açılıştan önce yapılması gereken yaklaşık 100 satır var.

## Nasıl okunur

- **Kimde:** Trendyol, Hepsiburada ya da İkisi. “Doğrulanmadı” yazan, bir sayfada göremediğim ama bilinen özellik. “—” Rafımda’ya özgü ya da eski Rafımda’dan gelen.
- **Rafımda:** depodaki main dalına göre Var, Kısmen, Yok. “Doğrulanmalı” kodda var ama denenmedi. Açık PR yok; satıcı katmanı (PR #1) birleştirildi.
- **Boyut:** Küçük (bir-iki gün), Orta (birkaç gün), Büyük (bir hafta ve üstü). Kaba tahmin.
- **Aşama:** Açılış (açılıştan önce şart), Sonra (açılıştan sonraki ilk aylar), İleride (büyüdükçe).

| Rafımda durumu | Açılış | Sonra | İleride |
|---|---|---|---|
| Yok | 57 | 108 | 34 |
| Kısmen | 43 | 27 | 2 |
| Doğrulanmalı | 2 | 1 | 0 |

Açılış için en ağır işler: kategori özellikleri ve özellik filtreleri, satıcı panelinde varyant ve toplu yükleme, satıcının iade ve soru ekranları, müşterinin kendi iptali ve karta otomatik para iadesi, tahmini teslim tarihi, satıcı puanı, şikâyet ve hak ihlali süreci, komisyon faturası.

Yakup’un bilerek farklı kararları eksik sayılmadı: abonelik yok, aynı ürün için her satıcıya ayrı sayfa (buybox yerine “diğer satıcılar” kutusu), varsayılan %10 kategori bazlı komisyon, ödemeyi Rafımda tahsil eder, herkes Rafımda kargo koduyla gönderir, teslimden 15 gün sonra hakediş. Yasal maddeler hukuk bürosu özetinden, avukata doğrulatılmalı.

## Alıcı: ana sayfa, arama, filtreler, listeleme

Rafımda’da bugün anlık arama önerisi, marka-fiyat-stok filtresi ve 5 sıralama var; Trendyol’un liste sayfasında 30’dan fazla filtre başlığı ve 8 sıralama görülüyor.

### Ana sayfa ve üst menü

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Yönetimden dizilen ana sayfa bölümleri (slider, kategori, ürün vitrini, marka, banner) | İkisi | Var | — | — |
| Mega menü: ana kategori altında 2. ve 3. seviye sütunlar | İkisi | ✓ Var (PR #22) | Orta | Açılış |
| Üst bantta kampanya duyurusu, sezon rehberi bağlantısı (ör. yılbaşı hediye rehberi) | Trendyol | Kısmen (pop-up ve slider var) | Küçük | Sonra |
| Konum seçici: teslimat ilçesini seç, tahmini teslim buna göre hesaplansın | İkisi | Yok | Orta | Sonra |
| Kişiye özel ana sayfa: son gezilenler, sana özel öneriler | İkisi | Kısmen ✓ (PR #47: gezilen ürünlerin kategorilerinden "Sana özel öneriler"; son gezilenler listesi yok) | Orta | Sonra |
| Popüler markalar ve popüler kategoriler listesi | Trendyol | ✓ Var (PR #22: ana sayfa bölümü, son 30 günün satışına göre) | Küçük | Açılış |
| “Öne çıkan mağazalar” bölümü | — (eski Rafımda) | ✓ Var (PR #22: yönetimden seçilir, mağaza listesi /magazalar) | Küçük | Açılış |
| Kampanya ve butik sayfaları (bir kampanyaya ait ürün listesi, kendi adresiyle) | İkisi | Kısmen (koleksiyon ve fırsat sayfası var) | Orta | Sonra |
| Günün fırsatı / “Süper fiyat, süper teklif” sayfası | Hepsiburada | Kısmen (saatlik fırsat var) | Küçük | Sonra |
| Ekran okuyucu ve erişilebilirlik araç çubuğu | İkisi | Kısmen ✓ (PR #41: WCAG AA otomatik taramada vitrin ve panellerde ciddi bulgu yok; araç çubuğu yok, ekran okuyucuyla elle denenmedi) | Küçük | İleride |

### Arama

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Yazarken ürün önerisi (görselli) | İkisi | Var | — | — |
| Öneride kategori, marka ve mağaza da çıksın | İkisi | ✓ Var (PR #22) | Küçük | Açılış |
| Son aramalar ve popüler aramalar | İkisi | Kısmen ✓ (PR #50: popüler aramalar ve yönetimde arama terimleri raporu; kişinin son aramaları yok) | Küçük | Sonra |
| Yazım hatası toleransı ve eş anlamlı kelimeler (“telfon” → telefon) | İkisi | Kısmen ✓ (PR #50: yazım hatası ve Türkçe karakter toleransı; eş anlamlı kelime listesi yok) | Orta | Sonra |
| Arama sonucunda kategori önerisi ve ilgili aramalar bağlantıları | İkisi | Yok | Küçük | Sonra |
| Sonuçsuz aramada alternatif öneri | İkisi | Kısmen (boş durum metni var) | Küçük | Sonra |
| Görselle arama (fotoğraf yükle, benzerini bul) | Trendyol uygulaması (doğrulanmadı) | Yok | Büyük | İleride |
| Sesli arama (uygulama; sayfadan doğrulanmadı) | İkisi | Yok | Küçük | İleride |

### Filtreler

Trendyol havlu listesinde görülen filtre başlıkları: Kategori, Marka (aramalı, popüler markalar ayrı), Avantajlı Ürünler (süper, çok, avantajlı), Ürün Puanı, Boyut/Ebat, Havlu Tipi, Renk, Materyal, Fiyat, Parça Sayısı, Desen, Satıcı Tipi (resmi, başarılı, yetkili satıcı), Çok Al Az Öde, Kutu Durumu, Influencer’ın Seçtikleri, Trendyol Plus, Kuponlu Ürünler, Fiyat Geçmişi (son 10/14/30/90 günün en düşük fiyatı), Fırsatlı Ürünler, Toplu Satışa Uygun, Hediye Paketi, Yeni Ürünler, Fotoğraflı Yorumlar, Videolu Ürünler, Kampanyalı Ürünler, Birlikte Al Kazan, Kurumsal Faturaya Uygun. Üstte hızlı düğmeler: Flaş Ürünler, Yüksek Puanlı Ürünler, Yüksek Puanlı Satıcılar, Kargo Bedava, Hızlı Teslimat. Hepsiburada robot süpürge listesinde: Hızlı Teslimat anahtarı, Marka, kategoriye özel özellikler (emiş gücü, yer silme, teknoloji, aşılabilir engel), Satıcı, hazır fiyat aralıkları ve elle aralık, Renk, Değerlendirme Puanı.

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Marka filtresi (aramalı, popüler markalar üstte) | İkisi | ✓ Var (PR #13 arama kutusu; PR #PR #34 çok ürünlü markalar üstte, ürün sayısıyla) | Küçük | Açılış |
| Fiyat aralığı: elle ve hazır aralıklar | İkisi | ✓ Var (PR #13: listedeki fiyatlardan 4 hazır aralık) | Küçük | Açılış |
| Kategoriye özel özellik filtreleri (renk, beden, ebat, materyal, emiş gücü…) | İkisi | ✓ Var (PR #2) | Büyük | Açılış |
| Filtre içinde arama ve “popüler filtreler” | Hepsiburada | Yok | Küçük | Sonra |
| Ürün puanı filtresi (4,5+, 4+, 3+) | İkisi | ✓ Var (PR #13) | Küçük | Açılış |
| Satıcı filtresi ve satıcı tipi (resmi, başarılı, yetkili satıcı) | İkisi | ✓ Var (PR #13 satıcı filtresi; PR #PR #34 Resmi mağaza, Yetkili satıcı, Başarılı satıcı rozetleri ve "Başarılı satıcılar" filtresi) | Küçük | Açılış |
| Kargo bedava, hızlı teslimat, yarın kargoda filtreleri | İkisi | ✓ Var (PR #13: kargo bedava, hızlı kargo = 1 iş gününde kargoda) | Küçük | Açılış |
| Kuponlu, kampanyalı, fırsatlı, flaş, çok al az öde, birlikte al filtreleri | Trendyol | Yok | Küçük | Sonra |
| Fiyat geçmişi filtresi (son 10/14/30/90 günün en düşüğü) | Trendyol | Yok (fiyat geçmişi tutulmuyor) | Orta | Sonra |
| Fotoğraflı yorumlu, videolu, yeni ürün filtreleri | Trendyol | Yok | Küçük | Sonra |
| Hediye paketine uygun, kurumsal faturaya uygun, toplu satışa uygun | Trendyol | Yok | Küçük | Sonra |
| Yalnızca stoktakiler | — | Var | — | — |
| Seçili filtreleri üstte etiket olarak gösterme ve tek tek kaldırma | İkisi | ✓ Var (PR #13) | Küçük | Açılış |
| Filtreli sayfaların kendi adresi ve SEO başlığı (marka + kategori sayfası) | İkisi | Kısmen | Orta | Sonra |

### Liste sayfası ve ürün kartı

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Sıralama: önerilen, en düşük, en yüksek fiyat, en yeniler, en çok satan | İkisi | Var | — | — |
| Sıralama: en favoriler, en çok değerlendirilen, birim fiyata göre artan | Trendyol | Yok | Küçük | Sonra |
| Kartta puan ve yorum sayısı, fotoğraflı yorum işareti | İkisi | ✓ Var (PR #13 puan ve yorum sayısı; PR #23 fotoğraflı yorum işareti) | Küçük | Açılış |
| Kartta “sepette %X indirim”, kupon fırsatı, “2 adede %5”, “2. ürün %2” rozetleri | Trendyol | Yok | Orta | Sonra |
| Kartta üyelik fiyatı (“Plus ile …”) | Trendyol | Yok | Küçük | İleride |
| Kartta “yarın kargoda”, “bugün kargoda”, kargo bedava etiketi | İkisi | ✓ Var (PR #13: “Hızlı kargo” ve “Ücretsiz kargo” rozetleri) | Küçük | Açılış |
| Kartta renk seçeneği sayısı | Trendyol | Yok | Küçük | Sonra |
| Kartta favori kalbi ve “listene ekle” | İkisi | ✓ Var (PR #PR #31: kartta favori kalbi dolu görünür; Listelerim: adlandırılmış listeler, ürün sayfasından ekleme, bağlantıyla paylaşım) | Küçük | Açılış |
| Kartta sosyal kanıt: “16,1B kişi favoriledi”, “3 günde 712 kişi ekledi” | Trendyol | Yok | Küçük | Sonra |
| Kartta resmi satıcı, başarılı satıcı, influencer seçimi, videolu ürün rozetleri | Trendyol | Yok | Küçük | Sonra |
| Kartta “son 30 günün en düşük fiyatı” etiketi | Trendyol | Yok | Küçük | Sonra |
| Kartta birim fiyat (“258 TL/adet”) | Trendyol | ✓ Var (PR #23: paket içeriği adet/g/kg/ml/L/m; kartta ve ürün sayfasında) | Küçük | Açılış |
| Kartta taksit bilgisi (“peşin fiyatına 9 x …”) | Hepsiburada | Yok | Küçük | Sonra |
| Kartta doğrudan “sepete ekle” | Hepsiburada | ✓ Var | Küçük | Açılış |
| Kartta flaş ürün geri sayımı | Trendyol | Kısmen (fırsat alanında var) | Küçük | Sonra |
| Listede sponsorlu mağaza bandı (“Mağazaya git”, sponsorlu etiketi) | Trendyol | ✓ Var (kategori sponsorluğu: kategori sayfasının üstünde “Sponsorlu ürünler” bandı) | Orta | ✓ |
| Kategori sayfasında SEO metni ve sık sorulan sorular | Hepsiburada | Kısmen (SEO modülü var) | Küçük | Sonra |
| Sonsuz kaydırma ve “önceki ürünleri göster” | Trendyol | Yok (sayfalama var) | Küçük | Sonra |

## Alıcı: ürün sayfası, varyantlar, yorumlar, soru-cevap

Ürün sayfasında en büyük açıklar teslim tarihi, özellik tablosu, fotoğraflı yorum ve satıcı kutusunun ayrıntıları (puan, takip, soru sayısı).

### Ürün sayfası

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Kategori yolu (breadcrumb), görsel galerisi, küçük resimler | İkisi | Var | — | — |
| Ürün videosu | İkisi | Yok | Küçük | Sonra |
| Başlık altında puan, yorum sayısı, soru sayısı, fotoğraflı yorum işareti | İkisi | ✓ Var (PR #13 puan, yorum ve soru sayısı; PR #PR #35 fotoğraflı yorum sayısı) | Küçük | Açılış |
| Liste fiyatı, üstü çizili fiyat, sepette fiyat ayrımı | İkisi | Kısmen (indirimli fiyat var, “sepette” fiyatı yok) | Orta | Sonra |
| Üyelik fiyatı gösterimi | Trendyol | Yok | Küçük | İleride |
| Kampanya rozetleri ve geri sayım (sepette indirim, 2+ ürüne indirim) | Trendyol | Yok | Orta | Sonra |
| Kupon kutusu: alt limit, son tarih, “Kazan” düğmesi, alındı durumu | Trendyol | Yok (kupon kodu var, toplanabilir kupon yok) | Orta | Sonra |
| Taksit bilgisi ve banka banka taksit tablosu | İkisi | ✓ Var (PR #23: yöneticinin girdiği oranlarla "Taksit seçenekleri" sekmesi) | Küçük | Açılış |
| Ücretsiz kargo eşiği bilgisi | İkisi | ✓ Var (PR #23: satıcının kendi sınırı ya da genel sınır, kartta ve ürün sayfasında) | Küçük | Açılış |
| Teslimat adresi seçici, geri sayım (“X saat içinde al, yarın kargoda”) ve tahmini teslim tarihi | İkisi | Kısmen ✓ (PR #3 tahmini teslim; PR #PR #35 son sipariş saatine geri sayım, saat ayarda; adres seçici yok) | Orta | Açılış |
| “Şimdi al” (sepete uğramadan ödeme) ve “Sepete ekle” | Trendyol | Kısmen (sepete ekle var) | Küçük | Sonra |
| Öne çıkan özellikler özeti ve kategori özellik tablosu | İkisi | ✓ Var (PR #2: özellik değerleri ürün özellik tablosuna yazılıyor) | Orta | Açılış |
| Açıklamada satıcının kargo notu, stok uyarısı, adet sınırı, barkod, iade koşulları | İkisi | ✓ Var (PR #PR #32: satıcının kargo notu, bir siparişte en fazla adet, barkod; stok uyarısı ve iade metni vardı) | Küçük | Açılış |
| Ürün güvenliği bilgisi (üretici, ithalatçı, uyarılar) | Trendyol | ✓ Var (PR #5) | Küçük | Açılış |
| “Hatalı içerik bildir”, “Geri bildirim ver”, “Şikâyet et” | İkisi | ✓ Var (PR #3: “Şikâyet et” formu, hatalı içerik sebebi dahil) | Küçük | Açılış |
| Satıcı kutusu: ad, puan, takip düğmesi ve takipçi sayısı, satıcı soru sayısı, “Mağazaya git” | Trendyol | ✓ Var (PR #8 ad, puanlar, mağaza bağlantısı; PR #PR #34 ürün sayfasında takip düğmesi, takipçi sayısı ve rozetler) | Orta | Açılış |
| Resmi satıcı rozeti | İkisi | Yok | Küçük | Sonra |
| Aynı ürünü satan diğer satıcılar | İkisi | ✓ Var: tek sayfada çok satıcı, "Tüm satıcılar" tablosu, ayarlanabilir Buybox, barkodla teklif ekleme | — | — |
| Benzer ürünler | İkisi | Var | — | — |
| “Bu ürünü alanlar bunları da aldı” | Trendyol | Yok | Orta | Sonra |
| İlgini çekebilecek koleksiyonlar, ilgili aramalar | Trendyol | Yok | Küçük | Sonra |
| Birlikte al (set) teklifi | Trendyol | Var (set ürün) | — | — |
| Favoriye ekle, paylaş | İkisi | Var | — | — |
| Stok gelince ve fiyat düşünce haber ver | İkisi | Var | — | — |
| Sekmeler: açıklama, yorumlar, soru-cevap, iptal ve iade koşulları, tüm ürün bilgileri | Hepsiburada | ✓ Var (PR #23: kargo, iptal ve iade sekmesi; cayma hakkı olmayan kategori uyarısı) | Küçük | Açılış |

### Varyantlar

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Renk ve beden gibi seçeneklerle varyant | İkisi | Var (yönetimde) | — | — |
| Satıcı panelinde varyantlı ürün ekleme | İkisi | ✓ Var (PR #5) | Orta | Açılış |
| Renk seçicide renk görseli, tükenen bedenin gri görünmesi | İkisi | ✓ Var (PR #PR #31: varyant görseli ya da renk dairesi, seçili değer başlıkta, tükenen değer gri ve üstü çizili, ilk seçim stoktaki varyant) | Küçük | Açılış |
| Varyantı kategori özelliğinden oluşturma (“varyant oluşturan özellik”) | İkisi | ✓ Var (PR #5: varyant özelliğinin değerleri seçenek olur, filtreye yazılır) | Orta | Açılış |
| Beden tablosu, “bedenim ne?” yardımcısı | Trendyol (moda) | Yok | Orta | Sonra |

### Yorumlar

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Yıldız ve yazılı yorum, yönetim onayı | İkisi | Var | — | — |
| Yalnızca satın alan yorum yapabilir | İkisi | ✓ Var (PR #15: ayarla, varsayılan açık) | Küçük | Açılış |
| Fotoğraf ve video ekleme | İkisi | Kısmen ✓ (PR #15: en çok 3 fotoğraf, onaydan geçer; video yok) | Küçük-Orta | Açılış |
| Yıldız dağılımı (5’ten 1’e adetler) | İkisi | ✓ Var (PR #15) | Küçük | Açılış |
| Yapay zekâ yorum özeti ve “özet faydalı mı” sorusu | İkisi | Yok (yapay zekâ yazıcı modülü var) | Küçük | Sonra |
| Filtreler: fotoğraflı-videolu, puan, satıcı, ürün özelliği (varyant) | Hepsiburada | Yok | Küçük | Sonra |
| Sıralama (varsayılan, en yeni, en faydalı) | İkisi | Yok | Küçük | Sonra |
| “Bu değerlendirme faydalı mı?” oyları | İkisi | Yok | Küçük | Sonra |
| Yorumu bildir | Hepsiburada | ✓ Var (PR #15: sebepli, kişi başı bir kez, 3 bildirimde yönetim yeniden inceler) | Küçük | Açılış |
| Yorumda hangi satıcıdan alındığı | Trendyol | Gerek yok (her satıcının ürün sayfası ayrı; yorum o satıcının sayfasında) | Küçük | Açılış |
| Ayrı satıcı değerlendirmesi (sipariş detayından “Satıcıyı değerlendir”) | İkisi | ✓ Var (PR #8: teslim edilen paket başına, yorumlu olan yönetim onayıyla, satıcı bir kez cevaplar) | Orta | Açılış |
| Satıcının yoruma cevabı | Trendyol (doğrulanmadı) | Yok | Küçük | Sonra |
| Tüm yorumlar ayrı sayfa ve kendi adresi (SEO) | İkisi | Yok | Küçük | Sonra |
| Teslimden sonra yorum hatırlatma e-postası ve bildirimi | İkisi | Kısmen (CRM var) | Küçük | Sonra |

### Soru-cevap

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Ürün sayfasından soru sorma, cevapların listelenmesi | İkisi | Var | — | — |
| Sorunun ürünün satıcısına gitmesi, satıcı panelinden cevap | İkisi | ✓ Var (PR #8) | Küçük-Orta | Açılış |
| Cevap süresinin gösterilmesi (“X saatte cevapladı”) | Trendyol | Yok | Küçük | Sonra |
| Soru sayısı ve “tüm sorular” sayfası | İkisi | Kısmen | Küçük | Sonra |
| Sorunun yanıtlanınca alıcıya bildirim | İkisi | ✓ Var (PR #8: e-posta) | Küçük | Açılış |
| Uygunsuz soruyu bildirme | Hepsiburada | Yok | Küçük | Sonra |
| Sipariş sonrası satıcıya soru (siparişle ilgili mesaj) | İkisi | ✓ Var (PR #58: paket başına yazışma, sipariş sayfası ve satıcı panelinde Mesajlar, e-posta bildirimi) | Orta | Sonra |

## Alıcı: favoriler, koleksiyonlar, mağaza takibi, kuponlar, kampanyalar, flaş fırsatlar

Rafımda’da kupon kodu (yüzde, tutar, ücretsiz kargo), saatlik fırsat, set ürün ve puan sistemi var; eksik olan satıcının kendi kampanyaları ve toplanabilir kuponlar.

### Favoriler, listeler, takip

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Favoriler | İkisi | Var | — | — |
| Favorideki ürünün fiyatı düşünce bildirim | İkisi | ✓ Var (PR #20) | Küçük | Açılış |
| Alıcının kendi listeleri / koleksiyonları, paylaşılabilir | İkisi (Trendyol koleksiyon, Hepsiburada “listene ekle”) | Kısmen (koleksiyonları yönetim ve ortaklar kuruyor) | Orta | Sonra |
| Başkalarının koleksiyonlarını keşfetme ve takip etme | Trendyol | Yok | Orta | İleride |
| Mağaza takibi ve takipçi sayısı | İkisi | ✓ Var (PR #8) | Küçük | Açılış |
| Takip edilen mağazanın yeni ürün ve kampanya bildirimi | Trendyol | Yok | Küçük | Sonra |
| Takipçiye özel kupon | Trendyol | Yok | Küçük | Sonra |
| Marka takibi | Trendyol (doğrulanmadı) | Yok | Küçük | İleride |

### Kuponlar

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Kupon kodu: yüzde, tutar, ücretsiz kargo, alt limit, son tarih, kullanım sınırı | İkisi | Var | — | — |
| Ürün sayfasında ve sepette toplanabilir kupon (“Kazan” düğmesi) | Trendyol | Yok | Orta | Sonra |
| “İndirim kuponlarım” sayfası: hesaptaki kuponlar, süresi dolanlar | Trendyol | Yok | Küçük | Sonra |
| Satıcı kuponu (satıcı kendi ürünlerine kupon açar, maliyeti satıcıya) | Trendyol | Yok | Orta | Sonra |
| İlk siparişe hoş geldin kuponu | Trendyol | ✓ Var (PR #20: üyelikte e-postayla, kupon yönetimden seçilir) | Küçük | Açılış |
| Doğum günü kuponu | — | Var | — | — |
| Üyelik kuponu (üyeliğe özel) | Trendyol | Yok | Küçük | İleride |

### Kampanya türleri

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Sepette yüzde indirim | Trendyol | Yok | Orta | Sonra |
| Sepette tutar indirimi | Trendyol | Yok | Küçük | Sonra |
| X al Y öde (3 al 2 öde) | Trendyol | Yok | Orta | Sonra |
| X’inci ürüne indirim (“2. ürün %2”) | Trendyol | Yok | Küçük | Sonra |
| Çok al az öde (“2 adede %5”) | Trendyol | Yok | Küçük | Sonra |
| Birlikte al kazan | Trendyol | Kısmen (set ürün) | Küçük | Sonra |
| Kategori veya marka genelinde kampanya, kampanya sayfası | İkisi | Yok | Orta | Sonra |
| Büyük kampanya dönemleri (Efsane Kasım, Efsane Cuma gibi) ve satıcı katılımı | Hepsiburada | Yok | Orta | Sonra |
| “Avantajlı ürün” seviyeleri (süper, çok, avantajlı) | Trendyol | Yok | Küçük | Sonra |
| Banka kampanyaları (karta özel ek taksit, puan) | İkisi | Kısmen (banka POS taksiti var) | Küçük | Sonra |
| Peşin fiyatına taksit kampanyası | İkisi | Kısmen | Küçük | Sonra |
| Influencer seçimi listeleri | Trendyol | Kısmen (ortaklık ve koleksiyon var) | Küçük | İleride |

### Flaş ve günlük fırsatlar

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Flaş ürünler: süreli indirim ve geri sayım | İkisi | Var (saatlik fırsat, otomatik sıra) | — | — |
| Flaş ürün bildirimi | Trendyol | Yok | Küçük | Sonra |
| Satıcının fırsata ürün önermesi, yöneticinin onayı | İkisi | Yok | Küçük | Sonra |
| Flaş fiyatı için stok ve kişi başı adet sınırı | İkisi | Kısmen | Küçük | Sonra |

## Alıcı: sepet, ödeme adımı, ödeme seçenekleri

Sepet ve ödeme Rafımda’da güçlü başlıyor (satıcı başına paket, PayTR, iyzico, banka POS ve taksit); eksikler kayıtlı kart, cüzdan, sonra öde ve hediye seçenekleri.

### Sepet

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Tek sepette birden çok satıcı, satıcı başına paket ve kargo ücreti | İkisi | Var | — | — |
| Paket başına ücretsiz kargo eşiği ve “X TL daha ekle, kargo bedava” | İkisi | ✓ Var (sepette satıcı satıcı "X TL daha ekleyin, kargo bedava"; PR #23 ürün sayfasında satıcının sınırı) | Küçük | Açılış |
| Sepette uygulanan kampanyaların satır satır görünmesi | Trendyol | Yok | Orta | Sonra |
| Sepette toplanabilir kuponlar | Trendyol | Yok | Orta | Sonra |
| Sepette fiyatı düşen veya stoku azalan ürün uyarısı | İkisi | Yok | Küçük | Sonra |
| Sepetten çıkarılan ürünleri geri ekleme, sepette favoriler | — | Var | — | — |
| Sepette öneri (çapraz satış) | İkisi | Var | — | — |
| Sepette seçmeli satın alma (onay kutusuyla bazı ürünleri sonraya bırakma) | Trendyol | Yok | Küçük | Sonra |
| Terk edilen sepet hatırlatması | İkisi | Kısmen (rapor var, otomatik hatırlatma doğrulanmalı) | Küçük | Sonra |
| Giriş yapmadan sepet, girişte birleştirme | İkisi | Var | — | — |

### Ödeme adımı

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Kayıtlı adresler, fatura adresi ayrı | İkisi | Var | — | — |
| Kurumsal fatura (ünvan, vergi dairesi, numara) | İkisi | ✓ Var (ödeme formunda kurumsal fatura, doğrulama, satıcı paneli ve e-fatura verisi; sözleşmede alıcı fatura bilgisi PR #21) | Küçük | Açılış |
| Teslimat seçeneği: adrese, kargo şubesine, teslim noktasına, kargo dolabına | Trendyol | Yok | Büyük | İleride |
| Randevulu teslimat (gün seçimi) | Hepsiburada | Yok | Büyük | İleride |
| Hediye paketi ve hediye notu | Trendyol | Yok | Küçük | Sonra |
| Mesafeli satış sözleşmesi ve ön bilgilendirme formunun satıcı bilgisiyle oluşması | İkisi | ✓ Var (PR #21: sepete ve siparişe özel, paket paket satıcı, değişmez kopya; metinler taslak, hukukçu kontrolü gerekir) | Küçük | Açılış |
| Misafir olarak satın alma | Hepsiburada (doğrulanmadı) | Var | — | — |

### Ödeme seçenekleri

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Kredi ve banka kartı, 3D Secure | İkisi | Var | — | — |
| Taksit seçenekleri, karta göre taksit tablosu | İkisi | Var (banka POS, BIN yönlendirme) | — | — |
| Kayıtlı kart ile tek tıkla ödeme (ödeme kuruluşunun kart saklama hizmetiyle) | İkisi | Yok | Orta | Sonra |
| Cüzdan: iade parasının anında cüzdana dönmesi, bakiyeyle ödeme | İkisi (Trendyol cüzdan, Hepsipay) | Yok | Büyük; elektronik para lisansı veya lisanslı ortak gerekir | İleride |
| Puanla ödeme (Hepsipara gibi) | Hepsiburada | Kısmen (Rafımda puanı var) | Küçük | Sonra |
| Şimdi al sonra öde | Hepsiburada | Yok | Orta (lisanslı ortak) | İleride |
| Alışveriş kredisi (banka ile) | İkisi | Yok | Orta | İleride |
| Markalı kredi kartı (banka ortaklığı) | İkisi | Yok | Büyük (iş anlaşması) | İleride |
| Hediye kartı / hediye çeki satışı ve kullanımı | Hepsiburada (doğrulanmadı) | Yok | Orta | İleride |
| Havale / EFT, kapıda ödeme | — | Yok (Süpürgeci’de kapalıydı; Rafımda için karar verilmedi) | — | — |

## Alıcı: sipariş takibi, iptal, iade, bildirimler

Rafımda’da sipariş takibi, paket bazlı e-posta, iade talebi ve iade kargo kodu var; müşterinin kendi iptali ve kartına otomatik para iadesi yok.

### Sipariş takibi

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Siparişlerim listesi ve sipariş detayı | İkisi | Var | — | — |
| Paket paket durum (hazırlanıyor, kargoda, teslim edildi) | İkisi | Var | — | — |
| Kargo takip numarası ve kargo firması sayfasına bağlantı | İkisi | Var | — | — |
| Kargo hareketlerinin sitede adım adım görünmesi (kargo API’sinden) | İkisi | Yok | Orta | Sonra |
| Teslim edildi bilgisinin kargodan otomatik gelmesi | İkisi | ✓ Var (kargo API'si açıkken saatlik takip; PR #26 ile paket başına teslim ve teslim edilemedi) | Orta | Açılış |
| Sipariş detayından fatura indirme | İkisi | ✓ Var (PR #9: satıcı faturası paket başına; Rafımda faturası yalnızca kendi ürünleri için) | Orta | Açılış |
| “Tekrar satın al” | İkisi (doğrulanmadı) | Yok | Küçük | Sonra |
| Sipariş detayından ürün ve satıcı değerlendirme | Trendyol | ✓ Var (PR #8 satıcı değerlendirmesi; PR #PR #35 teslim edilen her ürün için "Ürünü değerlendir") | Küçük | Açılış |

### İptal

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Müşterinin kargoya verilmemiş siparişi kendisi iptal etmesi | İkisi | ✓ Var (PR #7) | Küçük | Açılış |
| Kısmi iptal (bazı ürünler) ve iptal sebebi seçimi | Trendyol | ✓ Var (PR #7) | Küçük | Açılış |
| İade nereye: cüzdana anında veya karta 2-10 iş günü | Trendyol | Yok | Orta | Sonra |
| İptalde karta otomatik para iadesi (ödeme kuruluşu API’si) | İkisi | ✓ Var (PR #7: iyzico ve PayTR; diğer yöntemlerde yönetimin yapacağı iade listesi) | Orta | Açılış |
| Satıcı iptalinde müşteriye bilgi ve otomatik iade | İkisi | ✓ Var (PR #7) | Küçük | Açılış |

### İade

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Sipariş detayından “Kolay iade”: ürün ve sebep seçimi | İkisi | Var (iade talebi) | — | — |
| İade kargo kodu veya etiketi | İkisi | Var | — | — |
| İadeye fotoğraf ekleme (hasarlı, yanlış ürün) | İkisi | ✓ Var (PR #7) | Küçük | Açılış |
| İade yöntemi: kargo şubesi, adresten alma, teslim noktası | İkisi (Trendyol Gel-Al, Hepsiburada “Kapında iade”) | Kısmen (şubeye teslim) | Büyük | İleride |
| İadenin satıcıya düşmesi, 48 saat içinde onay/ret, süre dolarsa otomatik onay | Trendyol | ✓ Var (PR #7) | Orta | Açılış |
| Satıcının reddettiği iadeye müşteri itirazı, Rafımda’nın kararı | İkisi | Yok | Orta | Sonra |
| İade durum takibi ve iade edilen tutarın görünmesi | İkisi | ✓ Var (PR #7: sipariş geçmişinde ve e-postada iade tutarı) | Küçük | Açılış |
| Kategoriye göre iade istisnaları (hijyen, kişiye özel ürün) | İkisi | ✓ Var (PR #7: kusurlu ve yanlış üründe yine iade) | Küçük | Açılış |
| Yerine değişim (aynı ürünün farklı bedeni) | İkisi (doğrulanmadı) | Kısmen (iade ve değişim ekranı var) | Orta | Sonra |

### Bildirimler

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Sipariş, kargo, teslim, iade e-postaları | İkisi | Var | — | — |
| SMS bildirimleri | İkisi | ✓ Var (PR #4 beş SMS firması; PR #PR #29 sipariş alındı, paket başına kargoya verildi ve takip no, teslim, teslim edilemedi, iptal, para iadesi; yönetimden tek tek kapatılır, müşteri hesabından kapatır) | Küçük | Açılış |
| Uygulama anında bildirimi (push) | İkisi | Var (mobil uygulamada) | — | — |
| Site içi bildirim merkezi | İkisi | Yok | Küçük | Sonra |
| Bildirim tercihleri: hangi kanal, hangi konu (İYS ile uyumlu) | İkisi | ✓ Var (PR #20: kampanya e-posta/SMS, favori fiyat düşüşü) | Küçük | Açılış |
| Fiyat düştü, stok geldi, flaş başlıyor, sepette ürün kaldı bildirimleri | İkisi | Kısmen (fiyat ve stok var) | Küçük | Sonra |

## Alıcı: hesap, üyelik ve sadakat, destek, mobil uygulama

Hesap ve sadakat tarafında Rafımda’da puan seviyeleri, doğum günü ve ortaklık var; eksikler sosyal giriş, canlı destek ve uygulamanın pazaryeri ekranları.

### Hesap

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| E-posta ile üyelik, giriş, şifre yenileme | İkisi | Var | — | — |
| Telefon numarası ve SMS koduyla giriş | İkisi | Yok | Küçük-Orta | Sonra |
| Google, Apple, Facebook ile giriş | İkisi | Yok | Küçük-Orta | Sonra |
| İki adımlı doğrulama | İkisi | Yok | Küçük | Sonra |
| Profil, adresler, favoriler, siparişler | İkisi | Var | — | — |
| Kayıtlı kartlar ekranı | İkisi | Yok | Küçük | Sonra |
| İletişim izinleri (e-posta, SMS, arama) yönetimi | İkisi | Var (İYS izinleri) | — | — |
| Hesabı silme ve kişisel veri talebi (KVKK) | İkisi | ✓ Var (PR #20: verilerimi indir, hesabımı sil) | Küçük | Açılış |
| Son gezilen ürünler | İkisi | Yok | Küçük | Sonra |
| Yorumlarım ve sorularım sayfası | İkisi | Yok | Küçük | Sonra |
| Takip ettiğim mağazalar | Trendyol | ✓ Var (PR #8: hesabım sayfasında) | Küçük | Sonra |

### Üyelik ve sadakat

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Ücretli üyelik: ücretsiz kargo, üyelik fiyatı, üyelik kuponu, ortak marka indirimleri, dizi platformu hediyesi | İkisi (Trendyol Plus, Hepsiburada Premium) | Yok | Orta | İleride, karar Yakup’ta |
| Alışverişte puan kazanma (Hepsipara %3 gibi) ve puanla ödeme | Hepsiburada | Var (Rafımda puanı ve seviyeler) | — | — |
| Seviyeye göre ayrıcalık (öncelikli müşteri hizmeti gibi) | Hepsiburada (VIP çağrı merkezi) | Kısmen (seviyeler var) | Küçük | Sonra |
| Arkadaşını davet et | İkisi (doğrulanmadı) | Kısmen (satıcı davet ve ortaklık var, alıcı daveti yok) | Küçük | Sonra |

### Destek

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Yardım merkezi: konu konu sık sorulan sorular | İkisi | ✓ Var (PR #PR #30: /yardim, konu konu, arama, FAQ şeması, destek talebine geçiş) | Küçük | Açılış |
| 7/24 sohbet asistanı (sipariş, kargo, iade sorularını kendisi çözer) | İkisi (Trendyol Asistan, Hepsiburada Çözüm Merkezi) | Kısmi (PR #59: Rafi alışveriş asistanı bütçe, sıralama ve ürün türünü anlayıp yalnızca stoktaki gerçek ürünleri önerir; sipariş, kargo ve iade soruları henüz yok) | Orta | Sonra |
| Canlı temsilciye aktarma, destek talebi açma ve takip | İkisi | Kısmen ✓ (PR #16: destek talebi açma ve takip; canlı sohbet yok) | Orta | Açılış |
| Çağrı merkezi numarası | İkisi | ✓ Var (ayar; altbilgide ve PR #PR #35 ile yardım merkezinde) | — | Açılış |
| Şikâyet oluşturma (ekran görüntüsüyle) | Trendyol | ✓ Var (PR #16: destek talebinde "Şikâyet" konusu ve ek) | Küçük | Açılış |

### Mobil uygulama

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Ürün listesi, ürün sayfası, favoriler, giriş-kayıt, ödeme, siparişler, anında bildirim | İkisi | Var | — | — |
| Mağaza sayfası, mağaza takibi, satıcıya soru | İkisi | ✓ Var (PR #8) | Orta | Sonra |
| Uygulamada filtreler, kategori ağacı, kupon ve kampanyalar | İkisi | Kısmen | Orta | Sonra |
| İade ve iptal uygulamadan | İkisi | Yok | Küçük | Sonra |
| Erişilebilirlik (ekran okuyucu, büyük yazı) | Hepsiburada | Kısmen ✓ (PR #41: renk karşıtlığı, bağlantı ve kutu adları, klavyeyle kaydırma; ekran okuyucuyla elle denenmedi) | Küçük | Sonra |
| Hesap silme uygulamadan (App Store ve Google Play kuralı) | İkisi | ✓ Var (PR #20: mobil API /me/delete) | Küçük | Açılış |
| Ayrı hizmetler: market, yemek, yurt dışından alışveriş | İkisi (Trendyol Go, HepsiGlobal) | Yok | Büyük | İleride |

## Satıcı: başvuru, hesap, personel, güvenlik

Satıcı başvurusu, onay, panel ve personel rolleri Rafımda’da hazır; eksikler iki adımlı giriş, belge süresi takibi ve satıcı tipleri.

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Başvuru formu: ünvan, vergi, MERSİS, KEP, IBAN, yetkili, adres | İkisi | Var | — | — |
| Belge yükleme (vergi levhası, imza sirküleri, sicil gazetesi, kimlik) | İkisi | Var | — | — |
| Sözleşme onayı (sürüm, zaman, IP kaydı) | İkisi | Var | — | — |
| Elle inceleme, onay, sebepli ret, eksik belgede yeniden yükleme | İkisi | Var (yeniden yükleme doğrulanmalı) | — | — |
| Satıcı tipleri: standart, kadın girişimci, yerel üretici (destek ve indirim programları) | Hepsiburada | Yok | Küçük | Sonra |
| Resmi satıcı ve yetkili satıcı işaretleri (marka sahibi ve yetkili bayi) | Trendyol | Yok | Küçük | Sonra |
| Marka yetki belgesi yükleme ve marka bazlı satış izni | Trendyol | ✓ Var (PR #17) | Orta | Açılış |
| Ayrı satıcı paneli girişi ve şifre yenileme | İkisi | Var | — | — |
| SMS ile iki adımlı giriş | Trendyol | ✓ Var (PR #3, PR #4: kod SMS ile, açık firma yoksa e-postayla) | Orta | Açılış |
| Personel ve roller (sahip, yönetici, ürün, sipariş-kargo, muhasebe) | İkisi | Var | — | — |
| İmza yetkilisi ekleme ve kimlik belgesi | Hepsiburada | Yok | Küçük | Sonra |
| Entegratör kullanıcısı (üçüncü parti yazılıma erişim) | İkisi | Yok | Küçük | Sonra |
| Profil bölümleri: adres, iletişim, şirket, banka, teslimat ve iade profili | İkisi | ✓ Var (PR #PR #32: ayrı iade adresi ve teslim alan kişi, kargo notu; banka değişikliği onaylı, ünvan ve vergi yönetimde) | Küçük | Açılış |
| IBAN değişikliğinde ek doğrulama ve bekleme | — (dolandırıcılığa karşı önerim) | ✓ Var (PR #3: belgeyle talep, yönetici onayı, kayıtlı adrese uyarı) | Küçük | Açılış |
| Belge süresi ve bilgi güncelliği takibi, süresi geçince uyarı ve sınırlama | — (yönetmelik) | ✓ Var (PR #17) | Orta | Açılış |
| Tatil modu (mağazayı geçici kapatma) | Trendyol (doğrulanmadı) | ✓ Var (PR #5: en çok 60 gün, süre bitince ürünler satışa döner) | Küçük | Açılış |
| Mağaza tasarımı: logo, kapak, slider, öne çıkan ürünler | Trendyol | Kısmen (logo ve tanıtım) | Orta | Sonra |
| Mağaza sekmeleri: mağaza, avantajlı ürünler, tüm ürünler, satıcı profili | Hepsiburada | Kısmen | Küçük | Sonra |
| Satıcı akademisi: eğitim, webinar, yazılı belgeler | İkisi | Yok (yardım videoları planda) | Orta | Sonra |
| Satıcı duyuruları ve mesaj kutusu | İkisi | ✓ Var (PR #16: duyurular ve destek talepleri) | Küçük | Açılış |
| Satıcı mobil uygulaması | Hepsiburada | Yok | Büyük | İleride |

## Satıcı: ürün yükleme, eşleştirme, toplu işlemler, fiyat ve stok

Satıcı bugün panelden tek tek ve varyantsız ürün ekleyebiliyor, ürün onaya gidiyor; kategori özellikleri, toplu yükleme ve fiyatlandırma araçları yok.

### Ürün yükleme ve katalog

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Tek ürün ekleme: başlık, açıklama, fiyat, stok, görsel | İkisi | Var | — | — |
| Varyantlı ürün ekleme (renk, beden) | İkisi | ✓ Var (PR #5) | Orta | Açılış |
| Yaprak kategori seçimi ve kategoriye göre zorunlu özellikler | İkisi | ✓ Var (PR #2: yaprak kategori kuralı ayarla açılıp kapanır) | Büyük | Açılış |
| Özellik değerini listeden seçme veya izin varsa elle yazma | İkisi | ✓ Var (PR #2) | (üstteki işe dahil) | Açılış |
| Marka listesi, marka ekleme talebi | İkisi | ✓ Var (PR #PR #33: satıcının yazdığı yeni marka onaya düşer; yönetim onaylar, var olan markayla birleştirir ya da gerekçeyle reddeder) | Küçük | Açılış |
| Barkoddan kategori ve katalog bilgisi bulma | Trendyol | Yok | Orta | Sonra |
| Katalogdaki ürüne teklif ekleyerek hızlı listeleme | İkisi | Yok (Rafımda’da her satıcının kendi sayfası var; karşılığı içeriği kopyalayıp kendi ilanını açmak) | Orta | Sonra |
| Ürün videosu yükleme | Trendyol | Yok | Küçük | Sonra |
| Medya kütüphanesi | Trendyol | Kısmen (yönetimde var) | Küçük | Sonra |
| Menşei, üretici ve ithalatçı bilgisi, ürün güvenliği alanları | Trendyol | ✓ Var (PR #5) | Küçük | Açılış |
| Depozito (SGR) gerektiren kategoriler | Trendyol | Yok | Küçük | İleride |
| Ürün onayı ve kalite kontrol durumu, ret sebebi, düzeltip yeniden gönderme | İkisi | Var | — | — |
| Onaylı ürün düzenlenince yeniden onay | İkisi | ✓ Var (PR #5: ürün onay sırasında satışta kalır; ayarla kapatılabilir) | Küçük | Açılış |
| Arşive alma, silme | İkisi | ✓ Var (PR #5: satılmış ürün silinmez, arşive alınır) | Küçük | Açılış |
| Kilitli ürünler: kilidi açma talebi, silme, Rafımda’ya bildirme | İkisi | ✓ Var (PR #PR #27: kilitli ürün düzenlenemez; satıcı belgeyle talep gönderir, arşive alır ya da siler) | Küçük-Orta | Açılış |
| Toplu işlem sonucu takibi (yükleme raporu, hatalı satırlar) | İkisi | ✓ Var (PR #5) | Küçük | Açılış |
| Satıcının Excel şablonuyla toplu ürün yüklemesi (kategoriye özel şablon) | İkisi | ✓ Var (PR #5: aynı model kodlu satırlar varyant olur) | Orta | Açılış |
| Satıcının XML ile otomatik ürün ve stok aktarımı (iki yönlü: siteden Rafımda'ya, Rafımda'dan siteye) | — (eski Rafımda) | ✓ Var ([URUN-AKTARMA.md](URUN-AKTARMA.md)) | Orta | Açılış |
| Öğrenen kategori eşleme tablosu | — (eski Rafımda) | Yok | Orta | Açılış |
| Büyüme önerileri: eksik fotoğraf, kısa açıklama, eksik özellik | Trendyol | Yok (yapay zekâ yazıcı var) | Küçük | Sonra |
| Yapay zekâ ile başlık ve açıklama yazdırma | — | Var (yönetimde) | Küçük | Sonra (satıcıya açmak) |

### Fiyat, stok, buybox araçları

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Tek tek ve toplu fiyat-stok güncelleme (Excel) | İkisi | ✓ Var (PR #5) | Küçük | Açılış |
| Stok azaldı (5 altı) uyarısı, tükenenler sekmesi | Hepsiburada | Yok | Küçük | Sonra |
| Aynı ürünün diğer satıcılardaki en düşük fiyatını görme | İkisi | ✓ Var (ürün sayfasındaki teklif tablosu; satıcı teklif ekranında en uygun fiyatı görür) | Küçük | Sonra |
| Otomatik fiyatlandırma kuralı: en düşük fiyatın altında veya üstünde kal, alt ve üst sınır, bitiş tarihi, stok bitince çık | Trendyol | Yok | Orta | Sonra |
| Buybox sırasını sorgulama | İkisi | Yok (Rafımda’da buybox yerine “diğer satıcılar” kutusu; sıra kuralı yazılacak) | Küçük | Sonra |
| Ürün bazlı komisyonu sorgulama | Hepsiburada | ✓ Var (PR #5: ürün listesinde ve formunda) | Küçük | Açılış |
| Komisyon ve kargo dahil kâr hesaplayıcı | — (rakip yazılımlarda) | Kısmen (kâr-zarar modülü yönetimde) | Küçük | Sonra |
| En çok satanlardan ürün bulup listeleme (“farkı olan ürünler”) | Hepsiburada | Yok | Küçük | İleride |
| Operasyon durumu rengi (yeşil, turuncu, kırmızı) ve sıralamaya etkisi | Trendyol | Yok | Orta | Sonra |

## Satıcı: kampanyalar, reklam, analiz ve raporlar

Satıcının satışını büyüteceği araçların hiçbiri Rafımda satıcı panelinde yok; panelde bugün yalnızca özet ekranı var.

### Kampanyalar

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Satıcının kendi kampanyasını kurması: sepette yüzde ve tutar, X al Y öde, X’inci ürüne indirim, çok al az öde, birlikte al | Trendyol | Yok | Orta | Sonra |
| Satıcı kuponu (alt limit, süre, adet, takipçiye özel) | Trendyol | Yok | Orta | Sonra |
| Ürüne özel indirim ve fiyat teklifi | Trendyol | Kısmen (indirimli fiyat girilebiliyor) | Küçük | Açılış |
| Platform kampanyalarına katılma (asgari indirim şartı, ürün seçimi) | İkisi | Yok | Orta | Sonra |
| Flaş ürüne başvuru | İkisi | Yok | Küçük | Sonra |
| Kampanya maliyetinin paylaşımı (satıcı ve Rafımda) ve hakedişe yansıması | İkisi | Yok (şu an kupon ve puan Rafımda’nın cebinden) | Orta | Sonra |
| Influencer iş birliği talebi | Trendyol | Yok | Orta | İleride |

### Reklam

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Ürün reklamı: arama ve listede “sponsorlu” yer, günlük veya toplam bütçe, otomatik hedefleme | İkisi | Kısmen: sabit ücretli ana sayfa vitrini ve kategori sponsorluğu var (Yakup'un 29 Aralık kararı); tıklama başı bütçeli reklam yok | Büyük | İleride |
| Ücretlendirme: tıklama başı veya bin gösterim başı | İkisi | Yok | (reklam işine dahil) | İleride |
| Mağaza reklamı (listede mağaza bandı) | Trendyol | Yok | Orta | İleride |
| Görüntülü reklam, video reklam | Hepsiburada | Yok | Orta | İleride |
| Facebook ve Instagram’da ortak reklam (platform verisiyle) | Trendyol | Yok | Büyük | İleride |
| Yapay zekâ ile bütçe ve teklif yönetimi, ürün dönüşüm skoru | Hepsiburada | Yok | Büyük | İleride |
| Reklam bütçesinin satıcı bakiyesinden düşmesi | İkisi | Yok | Küçük | İleride |
| Reklam raporu: gösterim, tıklama, harcama, satış, reklam getirisi | İkisi | Yok | Orta | İleride |
| Yeni mağaza için reklam koşulu (örn. son 30 gün satış verisi) | Trendyol | Yok | Küçük | İleride |

### Analiz ve raporlar

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Özet: bugünkü sipariş, bekleyen paket, bakiye | İkisi | Var | — | — |
| Canlı performans: anında ciro, ziyaret, satış, dönüşüm oranı, dünün aynı saatiyle kıyas | Trendyol | Yok | Orta | Sonra |
| En çok satan 5 ürün ve stokları | Trendyol | ✓ Var (PR #18) | Küçük | Sonra |
| Tarih aralıklı satış ve operasyon raporları (ürün, marka, kategori kırılımı) | İkisi | ✓ Var (PR #18: gün, ürün, kategori, marka) | Orta | Sonra |
| Ürün bazlı görüntülenme, favori ve sepete ekleme sayıları | İkisi | Yok (ziyaretçi analizi yönetimde var) | Orta | Sonra |
| Kampanya ve indirim raporu | Trendyol | Yok | Küçük | Sonra |
| Değerlendirmelerim: ürün ve sipariş yorumları | İkisi | ✓ Var (PR #8 mağaza değerlendirmeleri; PR #PR #35 satıcı panelinde ürün yorumları ve satıcı yanıtı) | Küçük | Açılış |
| En çok görüntülenen ürünler | Hepsiburada | Yok | Küçük | Sonra |
| Raporları Excel olarak indirme | İkisi | ✓ Var (PR #18) | Küçük | Sonra |

## Satıcı: sipariş, kargo, iade, soru-cevap, müşteri iletişimi

Satıcı bugün paketini görüp takip numarasıyla kargoya verebiliyor ve iptal edebiliyor; etiket, toplu işlem, paket bölme, iade kararı ve soru cevaplama satıcı panelinde yok.

### Sipariş ve kargo

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Kargolanacak paketler listesi ve paket detayı | İkisi | Var | — | — |
| Ödemesi beklenen ve iptal edilen siparişler sekmeleri | İkisi | ✓ Var (PR #PR #32: ödemesi beklenen, geciken, teslim edilemeyen sekmeleri; iptal sekmesi vardı) | Küçük | Açılış |
| Takip numarası girip kargoya verme, teslim işaretleme | İkisi | Var | — | — |
| Rafımda anlaşmasıyla kargo etiketi (barkod) yazdırma, ortak etiket | İkisi | ✓ Var (PR #PR #26: satıcı panelinde tek tıkla gönderi ve barkodlu etiket, gönderen satıcı; Rafımda paketi otomatik) | Orta | Açılış |
| Toplu sipariş işleme ve toplu etiket | Trendyol | Yok | Küçük | Sonra |
| Paket bölme (bir siparişi iki pakette gönderme), paket birleştirme | İkisi | Yok | Orta | Sonra |
| Desi ve koli adedi bildirme, desiye göre kargo bedeli | İkisi | ✓ Var (PR #3: desi tablosu; koli adedi yok) | Küçük-Orta | Açılış |
| Kargo firması değiştirme, alternatif teslimat | İkisi | Yok | Küçük | Sonra |
| Teslim edilemeyen paket ve geri dönüş süreci | Hepsiburada | ✓ Var (PR #PR #26: kargo geri dönüş bildirince satıcı ve müşteriye e-posta, satıcı "geri aldım" deyince iptal, stok ve para iadesi) | Küçük | Açılış |
| Kargoya verme süresi (ürün başına) ve gecikme uyarısı | İkisi | ✓ Var (PR #3: ürün ve mağaza bazlı süre, son kargo tarihi, gecikme uyarısı) | Küçük | Açılış |
| Kendi kargosuyla gönderen satıcı ve dijital ürün için “yolda” işaretleme | Hepsiburada | Yok (herkes Rafımda kodu kullanıyor, karar) | — | — |
| Test siparişi oluşturma (entegrasyon denemesi) | Trendyol | Yok | Küçük | Sonra |
| Faturayı pakete ekleme (bağlantı veya dosya), faturası eksik paketler listesi | İkisi | ✓ Var (PR #9) | Küçük | Açılış |
| Rafımda deposu (satıcının ürününü Rafımda depolayıp gönderir) ve maliyet hesaplayıcı | Hepsiburada (HepsiLojistik) | Yok | Büyük | İleride |
| Aynı gün veya ertesi gün teslimat ağı | İkisi (HepsiJet, Trendyol Express) | Yok | Büyük (operasyon) | İleride |

### İade

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| İade talepleri listesi (duruma göre) | İkisi | ✓ Var (PR #7) | Orta | Açılış |
| İadeyi onaylama, reddetme, ürünü incelemeye isteme | İkisi | ✓ Var (PR #7: onay, ret, ürün ulaştı, iadeyi tamamla) | (üstteki işe dahil) | Açılış |
| Ret sebepleri ve kanıt fotoğrafı | Trendyol | ✓ Var (PR #7 ret sebepleri; PR #PR #28 kanıt fotoğrafı: ulaşan ürünün reddinde zorunlu, müşteri ve yönetim görür) | Küçük | Açılış |
| 48 saatte yanıt verilmezse otomatik onay | Trendyol | ✓ Var (PR #7: süre ayarlanabilir) | Küçük | Açılış |
| Haklı iade reddedilirse tutarın satıcıdan alınması | Trendyol | Yok | Küçük | Sonra |
| İade adresi bilgisi | Trendyol | ✓ Var (PR #7: onayda müşteriye satıcının adresi ve Rafımda kargo kodu gider) | Küçük | Açılış |
| İptal edilen kalemler listesi | İkisi | ✓ Var (PR #7: satıcı sipariş ekranında iptal edilen kalemler) | Küçük | Açılış |

### Soru-cevap ve müşteri iletişimi

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Ürün sorularını görme ve cevaplama | İkisi | ✓ Var (PR #8) | Küçük-Orta | Açılış |
| Uygunsuz soruyu bildirme | Hepsiburada | Yok | Küçük | Sonra |
| Siparişle ilgili müşteri soruları ve mesajlaşma | İkisi | ✓ Var (PR #58: telefon, e-posta ve web adresi gizlenir, yönetim bütün yazışmaları görür) | Orta | Sonra |
| Talebi olan müşteriyle iletişime geçme | Hepsiburada | Yok | Küçük | Sonra |
| Cevap süresinin ölçülmesi ve puana etkisi | İkisi | ✓ Var (PR #8: 24 saatte cevap oranı puanın %15’i) | Küçük | Sonra |
| Müşteriyi başka kanala yönlendirme yasağı (mesajlarda telefon, site adresi filtreleme) | Trendyol (ceza kuralı) | ✓ Var (PR #8: soru ve yorum cevaplarında telefon, e-posta, adres engeli) | Küçük | Sonra |

## Satıcı: finans, faturalar, performans, cezalar, API

Hakediş defteri, 15 günlük bekleme, toplu ödeme listesi ve mutabakat Rafımda’da var; satıcı puanı, ceza kuralları ve satıcı API’si yok.

### Finans ve faturalar

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Bakiye: bekleyen, ödenebilir, ödenen | İkisi | Var | — | — |
| Hesap hareketleri: satış, komisyon, kargo, iade, ceza satır satır | İkisi | Var (defter) | — | — |
| Haftalık cari hesap ekstresi, Excel indirme | İkisi | ✓ Var (PR #9: tarih aralığı, açılış ve kapanış bakiyesi, yürüyen bakiye, Excel) | Küçük | Açılış |
| Ödeme takvimi ve geçmiş ödemeler (Trendyol pazartesi ve perşembe öder) | İkisi | ✓ Var (PR #9: ödeme günleri ayarı, varsayılan pazartesi ve perşembe) | Küçük | Açılış |
| Rafımda’nın satıcıya komisyon ve kargo faturası (e-fatura) | İkisi | ✓ Var (PR #9: aylık, entegratör açıksa kendiliğinden; değilse elle kesildi işareti) | Orta | Açılış |
| Fatura listesi ve indirme | İkisi | ✓ Var (PR #9) | Küçük | Açılış |
| Platform içinde müşteriye fatura kesme (e-arşiv) | Trendyol (Trendyol Faturam) | Yok | Orta | Sonra |
| Erken ödeme: önceki 8 hakediş şartı, hizmet bedeli, başvuru ve durum takibi | Trendyol | Yok | Orta | İleride |
| Ceza bakiyeden düşmezse kart veya havaleyle ödeme | Trendyol | Yok | Küçük | Sonra |
| Davet kazançları | — | Var | — | — |

### Performans puanı

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Satıcı puanı (Trendyol 10 üzerinden, 11 ölçüt; Hepsiburada 5 ve 10 üzerinden anlatımlar var) | İkisi | ✓ Var (PR #8: 10 üzerinden 4 ölçüt, son 90 gün, her gün; kurallar sıralama kuralları sayfasında) | Orta | Açılış |
| Operasyon ölçütleri: zamanında kargo oranı, teslim süresi, iptal, hasarlı veya kusurlu iade, itirazlı iade, teslim edilemeyen sipariş | İkisi | Kısmen ✓ (PR #8: zamanında kargo ve satıcı iptali; teslim süresi, iade türleri yok) | Orta | Sonra |
| Müşteri ölçütleri: iade yanıt süresi, satıcı ve ürün yorumları, soru yanıt süresi, şikâyet oranı | İkisi | Kısmen ✓ (PR #8: satıcı yorumları ve soru yanıt süresi) | Orta | Sonra |
| Son ay %70, son 3 ay %30 ağırlık; son 7 gün hariç; haftalık hesap | Trendyol | Yok | (puan işine dahil) | Sonra |
| Renk bantları: üstün başarılı, başarılı, daha iyi olabilir, riskli, çok riskli | Trendyol | Yok | Küçük | Sonra |
| Puanın sıralamaya, kampanya hakkına ve “diğer satıcılar” sırasına etkisi | İkisi | Yok | Küçük | Sonra |
| Puan düşünce uyarı | Trendyol | Yok | Küçük | Sonra |
| Başarılı satıcı rozeti | İkisi | Yok | Küçük | Sonra |
| Haftalık performans sekmesi | Hepsiburada | Yok | Küçük | Sonra |

### Cezalar

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Geç kargo cezası (sipariş tutarına göre) | İkisi | Yok (elle düzeltme kaydı var) | Orta | Sonra |
| Tedarik edememe ve satıcı iptali cezası, ürün kilidi | İkisi | Yok | (ceza motoruna dahil) | Sonra |
| Eksik, yanlış, kusurlu ürün: tutar ve kargo satıcıya | İkisi | Kısmen (iade ters kaydı var) | Küçük | Sonra |
| İhlal puanı: 12 puan 2 gün, 24 puan 5 gün, 36 puan 7 gün kapatma, 48 puan süresiz | Trendyol | Yok | Orta | Sonra |
| Cezaya 3 iş günü içinde itiraz | Trendyol | Yok | Küçük | Sonra |
| Tekrarda komisyon artışı, görünürlük düşüşü, riskli satıcı işareti | Hepsiburada | Yok | Küçük | Sonra |
| Sahte belge, sahte ürün gibi durumlarda kalıcı kapatma | İkisi | ✓ Var (PR #17) | Küçük | Açılış |

### API ve entegrasyon

Trendyol’un açık geliştirici belgelerinde şu gruplar var: ürün (oluştur, güncelle, filtrele, marka, kategori, özellik, video, onay durumu, arşiv, silme, buybox kontrolü, kilit açma), stok ve fiyat, sipariş paketleri (takip no, durum, iptal, bölme, kargo değiştirme, desi bildirimi, test siparişi), webhook, ortak etiket, iade (onay, ret, sebep, denetim bilgisi), satıcı adresleri, fatura bağlantısı gönderme, soru-cevap, cari hesap ekstresi, destek talebi. Hepsiburada için resmi belgeye ulaşamadım; bir bağlayıcının listesine göre ilan, toplu fiyat-stok, buybox sırası, komisyon sorgusu, katalog, paketleme, kargo, fatura, iade ve soru servisleri var.

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Satıcı API anahtarı ve yetkileri | İkisi | Yok (mobil uygulama API’si var) | Orta | Sonra |
| Ürün, stok ve fiyat servisleri (toplu, sıraya alınıp sonucu sorgulanan) | İkisi | Yok | Büyük | Sonra |
| Sipariş ve paket servisleri | İkisi | Yok | (API işine dahil) | Sonra |
| İade, soru-cevap, fatura, ekstre servisleri | İkisi | Yok | (API işine dahil) | Sonra |
| Webhook (yeni sipariş, durum değişikliği bildirimi) | Trendyol | Yok | Orta | Sonra |
| Deneme ortamı ve IP izin listesi | Trendyol | Yok | Orta | İleride |
| API sağlık kontrolü ve destek talebi | Trendyol | Kısmen (sistem sağlık ekranı yönetimde) | Küçük | İleride |
| Hazır entegratör firmalarıyla (BirFatura, ikas, Ticimax gibi) bağlantı | İkisi | Yok | (API olunca) | İleride |
| Satıcının Trendyol, Hepsiburada, N11 hesaplarını Rafımda paneline bağlaması | — (eski Rafımda) | Kısmen (pazaryeri modülü Rafımda’nın kendi mağazası için var) | Orta | Sonra |

## Yönetim ve operasyon

Yönetim tarafının görünen yüzü azını görüyoruz; bu bölüm Trendyol ve Hepsiburada’nın satıcıya ve alıcıya yansıyan kurallarından, Rekabet Kurumu kararlarından ve aracı hizmet sağlayıcı yönetmeliğinden çıkarıldı.

### Moderasyon ve katalog

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Satıcı başvuru kuyruğu, onay, ret, askıya alma | İkisi | Var | — | — |
| Ürün onay kuyruğu ve ret sebebi | İkisi | Var | — | — |
| Yasaklı kelime, yasaklı ürün ve kategori listesi | İkisi | ✓ Var (PR #17 yasaklı kelime; PR #PR #28 satıcılara kapalı kategori: alt kategorileriyle, ürün eklenemez, var olanlar vitrinden çekilir) | Küçük | Açılış |
| Kopya ilan ve sahte marka tespiti | İkisi | Yok | Orta | Sonra |
| Görsel kalite kontrolü (beyaz zemin, çözünürlük, filigran) | İkisi | Kısmen (filigran modülü var) | Küçük | Sonra |
| Kategori ve özellik yönetimi (özellik, değer, zorunlu, varyant, filtre) | İkisi | Kısmen ✓ (PR #2: özellik, değer, zorunlu, filtre; varyant bağlantısı yok) | Büyük | Açılış |
| Marka yönetimi, marka sahibi ve yetkili satıcı kaydı | İkisi | ✓ Var (PR #17) | Küçük | Açılış |
| Yorum ve soru moderasyonu, bildirilen içerik | İkisi | ✓ Var (PR #15 bildirilen yorumlar; PR #PR #28 soru-cevap bildirme: müşteri, 3 bildirimde yayından kalkar; satıcı bildirimi hemen; yönetim geri alır) | Küçük | Açılış |
| Fiyat denetimi: aşırı fiyat, sahte indirim (önce yükseltip indirim gösterme) | İkisi | Kısmen (fiyat denetimi kodu Süpürgeci’ye özel) | Orta | Sonra |

### Şikâyet ve uyuşmazlık

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Hukuka aykırı içerik ve fikri mülkiyet şikâyeti formu, zorunlu alan kontrolü | İkisi (yönetmelik) | ✓ Var (PR #3) | Orta | Açılış |
| İçeriği kaldırma, satıcıya gerekçeli bildirim, belgeyle itiraz, yeniden yayın | İkisi (yönetmelik) | ✓ Var (PR #3 kaldırma ve bildirim; PR #PR #27 belgeyle itiraz, gerekçeli ret, kabulde yeniden yayın, karar kaydı) | (üstteki işe dahil) | Açılış |
| İade itirazında Rafımda’nın hakemliği | İkisi | ✓ Var (PR #57: reddedilen iadeye müşteri itirazı, satıcı açıklaması, gerekçeli yönetim kararı, müşteri haklıysa iade devam eder; itiraz süresi ayarlanabilir) | Orta | Sonra |
| Müşteri destek kuyruğu: talep, sipariş üzerinden işlem, süre hedefi, öncelikli müşteri | İkisi | ✓ Var (PR #16: siparişe bağlı talep, ilk yanıt hedefi, süresi geçenler, öncelik, atama, iç not) | Orta | Açılış |
| Satıcı destek talepleri | İkisi | ✓ Var (PR #16) | Küçük | Açılış |
| Tüm kararların doğrulanabilir kaydı (kim, ne zaman, neden) | İkisi (yönetmelik) | ✓ Var (PR #17) | Küçük | Açılış |

### Dolandırıcılık ve risk

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Şüpheli sipariş tespiti ve güvenlik iptali (satıcıya ceza yazılmaz) | Trendyol | Yok | Orta | Sonra |
| Sahte yorum tespiti | İkisi | Yok | Orta | Sonra |
| Riskli satıcı işareti ve izleme | Hepsiburada | Yok | Küçük | Sonra |
| IBAN değişikliği, çok hızlı büyüyen yeni satıcı, ani fiyat düşüşü uyarıları | — (önerim) | ✓ Var (PR #3 IBAN onayı; PR #PR #33 risk uyarıları: ani fiyat düşüşü ve hızlı büyüyen yeni mağaza, sınırlar ayarda) | Küçük | Açılış |
| Hakedişte şüpheli satıcının ödemesini bekletme | İkisi | ✓ Var (PR #17) | Küçük | Açılış |

### Kurallar ve şeffaflık

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Sıralama ve öneri kurallarının yazılı açıklaması (aracılık sözleşmesinde) | İkisi (yönetmelik) | ✓ Var (PR #3: “Sıralama kuralları” sayfası) | Küçük | Açılış |
| Reklamlı içeriğin “Sponsorlu” diye işaretlenmesi | İkisi | ✓ Var (kartta “Sponsorlu” rozeti, bant başlığında etiket, bağlantılarda rel="sponsored") | Küçük | ✓ |
| Otomatik fiyatlandırmada “buybox’a eşitle” seçeneğinin olmaması, belli bir satıcıyı hedeflememe, satıcılara verisinin paylaşılmaması | Trendyol (Rekabet Kurumu taahhüdü, 2024) | — | — | Otomatik fiyatlandırmayla birlikte |
| İndirimde “son 30 günün en düşük fiyatı” gösterimi | Trendyol | Yok | Küçük | Sonra (yasal zorunluluğu avukata sorulmalı) |

### Raporlar ve içerik yönetimi

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Satıcı performans raporu (iptal, gecikme, iade, puan) | İkisi | ✓ Var (PR #18) | Orta | Açılış |
| Pazaryeri cirosu, komisyon geliri, kategori ve satıcı kırılımı | İkisi | ✓ Var (PR #18) | Küçük | Açılış |
| Sonuçsuz arama raporu | İkisi | Yok | Küçük | Sonra |
| Ziyaretçi analizi, GA4 | İkisi | Var | — | — |
| Sayfa, SSS, slider, kampanya sayfası, popup yönetimi | İkisi | Var | — | — |
| Yardım merkezi içerik yönetimi (alıcı ve satıcı ayrı) | İkisi | ✓ Var (PR #PR #30: yönetimde alıcı ve satıcı sekmeleri, satıcı panelinde Yardım, metinde güncel komisyon ve hakediş günü) | Küçük | Açılış |
| Toplu duyuru (satıcılara panel bildirimi ve e-posta) | İkisi | ✓ Var (PR #16) | Küçük | Açılış |
| Yedekleme, sistem sağlığı, günlükler | — | Var | — | — |

## Teknik açılış hazırlığı (geliştirme talebi #6)

| Özellik | Kimde | Rafımda | Boyut | Aşama |
|---|---|---|---|---|
| Paylaşımlı hostingde kapalı PHP işlevlerine dayanıklılık | — | ✓ Var (PR #36) | Küçük | Açılış |
| Kurulumda taslak yasal sayfalar ve satıcı sözleşmesi taslağı | — | ✓ Var (PR #37; avukat kontrolü gerekir) | Küçük | Açılış |
| Kurulum sihirbazında dosya yükleme ve fileinfo denetimi | — | ✓ Var (PR #38) | Küçük | Açılış |
| Yeni sürüm yüklenince yedek alıp kendiliğinden güncelleme, geri alma yolu | — | ✓ Var (PR #39) | Küçük | Açılış |
| Güvenlik denetimi testleri (yalıtım, CSRF, XSS, SQLi, yükleme, SSRF, istek sınırı, tekrar eden bildirim) | — | ✓ Var (PR #40) | Orta | Açılış |
| 360 / 768 / 1366 px ekran denetimi | — | ✓ Var (PR #40) | Küçük | Açılış |
| Tek dağıtım paketi, SHA-256, kurulum ve güncelleme belgeleri | — | ✓ Var (PR #37, son paket) | Küçük | Açılış |
| Natro sunucusunun kendisinde kurulum denemesi | — | Yok (Natro benzeri temiz sunucuda denendi) | Küçük | Açılış |

## Onları geçmek için

Rafımda’yı öne çıkaracak yer, satıcının günlük işini Trendyol ve Hepsiburada’dan daha kolay ve şeffaf yapmak; bunların çoğu Süpürgeci’den gelen modüllerin üstüne kurulabilir.

| Özellik | Neden öne geçirir | Dayandığı mevcut parça | Boyut | Aşama |
|---|---|---|---|---|
| Satıcının günlük iş ekranı: kargolanacak paket, cevaplanacak soru, iade kararı, biten stok, süresi dolan belge tek listede, süresiyle ✓ Var (PR #19) | Satıcı ceza yemeden önce ne yapacağını tek ekranda görür | Satıcı paneli | Orta | Açılış |
| Cezadan önce uyarı: kargoya verme süresi dolmadan SMS veya WhatsApp hatırlatması, ilk ihlalde ceza yerine uyarı ✓ Var (PR #19) | Satıcı dostu marka, daha az gecikme | Bildirim, SMS | Küçük | Açılış |
| Açık formüllü satıcı puanı: hangi ölçüt kaç puan, nasıl yükselir, adım adım öneri | Trendyol ağırlıkları yayımlamıyor | Puan işi | Küçük | Sonra |
| Şeffaf hakediş: her siparişin ne zaman ve ne kadar ödeneceği takvimde, gizli kesinti yok | Hepsiburada’da 20-30 gün anlatılıyor; Rafımda 15 gün | Hakediş defteri | Küçük | Açılış |
| Gerçek kâr raporu: ürün bazlı komisyon, kargo, iade, kampanya düşülmüş net kâr | Satıcı neyin para kazandırdığını görür | Kâr-zarar modülü | Orta | Sonra |
| Tek panelden çok kanal: satıcının Trendyol, Hepsiburada, N11 stok ve siparişlerini Rafımda panelinden yönetmesi, ücretsiz | Satıcıyı Rafımda’ya bağlar, entegratör ücreti ödemez | Pazaryeri modülü (12 bağlayıcı) | Büyük | Sonra |
| Dakikalar içinde mağaza taşıma: satıcının başka pazaryerindeki ürünlerini kategori ve özellik eşlemesiyle içe alma | Yeni satıcı kazanımını hızlandırır | İçe aktarım, pazaryeri modülü | Orta | Açılış |
| Yapay zekâ ile ürün içeriği: başlık, açıklama, kategori özelliklerini doldurma, görsel arka planı temizleme | Satıcının en uzun işi ürün girmek | Yapay zekâ yazıcı | Orta | Sonra |
| Aynı şehirden aynı gün teslim: yakındaki satıcıdan kuryeyle | Büyük depoları olmadan hızlı teslimat | Kurye paneli | Orta | İleride |
| Teslim tarihi sözü: gecikirse müşteriye otomatik kupon (maliyet gecikme sebebine göre) | Müşteri güveni | Kupon, kargo | Küçük | Sonra |
| Ürün sayfasında fiyat geçmişi grafiği | Sahte indirime karşı güven | Fiyat geçmişi kaydı | Küçük | Sonra |
| İade öncesi çözüm: değişim, kısmi para iadesi, satıcıyla mesaj | İade ve kargo maliyetini düşürür | İade modülü | Orta | Sonra |
| Rafi: alıcıya doğal dille arama (“5 bin TL altı robot süpürge”), satıcıya panel yardımcısı | Arama ve destek yükünü azaltır | Eski Rafımda kuralları, yapay zekâ | Orta | Sonra |
| Satıcılara mikro ihracat: Rafımda üzerinden yurt dışına satış | Hepsiburada’nın yurt dışı satışına karşılık | İhracat modülü | Büyük | İleride |
| Doğrudan destek: her satıcıya bir kişi ve WhatsApp hattı, çağrı merkezi yok | Eski Rafımda ve paket satışındaki farkın aynısı | Destek talebi | Küçük | Açılış |

## Kaynaklar

Rafımda durumu Atici69/rafimda deposunun main dalından okundu (28 Aralık 2026, satıcı katmanı birleştirildikten sonra; açık PR yok). “Doğrulanmalı” yazan satırlar kodda var görünüp çalışırken denenmedi. Trendyol ve Hepsiburada tarafı yalnızca açık sayfalardan; “doğrulanmadı” yazan özellikleri bir sayfada göremedim.

Sayfaları doğrudan açarak okunanlar:

- Trendyol havlu liste sayfası (filtreler, sıralama, ürün kartı)
- Trendyol ürün sayfası örneği
- Trendyol kargo ve iade sayfası (Avrupa)
- Trendyol geliştirici belgeleri
- Trendyol kategori listesi
- Trendyol kategori özellik listesi
- Trendyol uygulaması (App Store)
- Hepsiburada robot süpürge liste sayfası
- Hepsiburada ürün sayfası örneği
- Hepsiburada yorumlar sayfası örneği
- Hepsiburada mağaza sayfası örneği
- Hepsiburada Premium sayfası
- Hepsiburada uygulaması (App Store)
- Hepsiburada İş Ortağım satıcı uygulaması (App Store)
- Rekabet Kurumu, Trendyol otomatik fiyatlandırma taahhütleri

İkincil kaynaklar (yazılım firmalarının blogları, haberler; özellikler oradaki anlatıma göre):

- Trendyol satıcı paneli (Ticimax)
- Trendyol reklam modelleri (Ticimax)
- Trendyol kampanya yönetimi (Ticimax)
- Trendyol buybox ve otomatik fiyatlandırma (BirFatura)
- Trendyol cezaları (BirFatura)
- Trendyol satıcı puanı (BirFatura)
- Trendyol erken ödeme (İdeasoft)
- Trendyol Canlı Performansım (Webrazzi)
- Trendyol sipariş iptali (ShiftDelete)
- Trendyol müşteri hizmetleri (Hürriyet, sponsorlu içerik)
- Trendyol Plus (İstiklal)
- Hepsiburada satıcı puanı (BirFatura)
- Hepsiburada cezaları (BirFatura)
- Hepsiburada satış rehberi (Bravery)
- Hepsiburada mağaza açma (ikas)
- Hepsiburada API araç listesi (AnythingMCP)
- Hepsiburada Premium avantajları (ShiftDelete)
- Hepsipay sonra öde (FF News)
- HepsiAd yapay zekâ reklam ürünleri (CNBC-e)
- Aracı hizmet sağlayıcı yönetmeliği özeti (Tahancı Hukuk)

Ulaşılamayanlar: Trendyol’un satıcıya açık kategori ağacı servisi bu ortamdan engelli; Trendyol Türkiye yardım merkezinin iade sayfası boş döndü (yalnızca Avrupa sayfası okundu); Hepsiburada’nın resmi geliştirici belgesi ve satıcı yardım merkezi açık bir sayfada bulunamadı; iki sitenin satıcı paneli giriş gerektirdiği için içeriden görülmedi.
