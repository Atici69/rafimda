# Rafımda planı

Son güncelleme: 28 Aralık 2026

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

## Bu depoda şu an ne var

- Süpürgeci çekirdeği ve modülleri; Süpürgeci adı ve robot süpürgeye özel metinler Rafımda'ya çevrildi.
- Çıkarılanlar: "Robotunu sat" (ikinci el robot alımı), robot/dikey süpürge parça bulucu ve parça asistanı,
  dikey süpürge metin düzeltmesi, Süpürgeci'nin hazır kampanya görselleri, mobil uygulamadaki parça bulucu sekmesi.
- Tema: `themes/rafimda` (lacivert/turuncu renkler). Logo dosyaları geçici çizimdir, gerçek Rafımda logosuyla değiştirilmeli.
- Kategori ağacı: eski Rafımda'nın Trendyol tarzı ağacı (15 ana kategori, toplam 727 kategori, 3 seviye) veri olarak
  `modules/catalog/data/kategori-agaci.json` dosyasında; boş kurulumda otomatik yüklenir.
- Testler: 178 test geçiyor (SQLite). Canlı ya da MySQL ile denenmedi.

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

1. **Satıcı başvurusu ve hesabı:** form, vergi ve IBAN bilgisi, belge yükleme, sözleşme onayı, yönetici onayı. (Orta)
2. **Satıcı paneli:** ayrı giriş, personel rolleri, yönetim paneliyle aynı görünüm. (Büyük)
3. **Çok satıcılı ürün:** tek ürün sayfasında birden çok satıcının teklifi, barkoda göre aynı ürünü birleştirme, "diğer satıcılar" listesi. (Büyük, en önemli veri modeli kararı)
4. **Satıcılar arası buybox:** fiyat, satıcı puanı, kargo hızı ve stoka göre öne çıkan teklif. (Orta)
5. **Ürün onayı ve katalog düzeni:** onay kuyruğu, ret sebebi, yasaklı kelime, kopya ürün birleştirme. (Orta)
6. **Satıcı ürün yükleme:** her satıcı kendi panelinden XML ve Excel çalıştırır, öğrenen kategori eşleme tablosu. (Büyük)
7. **Sipariş bölme:** tek sepet, birden çok satıcı; satıcı başına ayrı sipariş, kargo, kargo ücreti ve ücretsiz kargo eşiği. (Büyük)
8. **Satıcı sipariş ve kargo ekranı:** hazırlanıyor, kargoya ver, etiket, takip numarası, gecikme uyarısı. (Orta)
9. **Komisyon motoru:** varsayılan %7, kategori ve ürün bazlı oranlar, kalem bazlı hesap. (Orta)
10. **Cüzdan, hakediş ve ödeme:** yalnızca eklenen (silinmeyen) cüzdan defteri, teslimden sonra bekleme süresi, iade ve iptalde ters kayıt, ödeme listesi. (Büyük)
11. **Mağaza sayfası:** logo, kapak, puan, takipçi, ürünler. (Orta)
12. **Yönetici pazaryeri ekranları:** satıcı listesi, askıya alma, ceza, komisyon ve satıcı performans raporu. (Orta)

### Açılıştan kısa süre sonra

13. İade ve iptalin satıcıya düşmesi; itiraz Rafımda'ya gelir. (Orta)
14. Satıcı puanı: sipariş sonrası değerlendirme, kargo hızı, iptal oranı. (Orta)
15. Ürün sorularının satıcıya gitmesi, müşteri ile satıcı mesajlaşması. (Küçük-Orta)
16. Faturalar: satıcının müşteriye kestiği fatura, Rafımda'nın satıcıya kestiği komisyon faturası. (Orta)
17. Bildirimler ve destek talepleri (e-posta, SMS, panel bildirimi). (Küçük-Orta)

### Daha sonra

18. Satıcının kendi pazaryeri hesaplarını (Trendyol, Hepsiburada, N11…) bağlaması. (Orta)
19. Reklam ve vitrin alanları, kampanyaya katılım (satıcı talep eder, yönetici onaylar). (Orta)
20. Rafi yardım asistanı ve yeni yardım videoları (Excel yükleme, XML yükleme, ürün ekleme, kategori eşleştirme, Trendyol, fiyat-stok). (Küçük-Orta)
21. Bayi altyapısı (pasif). (Orta)

Öneri: Bezos ürünleri için Rafımda'nın kendisi sistemde bir satıcı (kendi mağazası) olsun; Bezos XML'i
KDV dahil fiyatlarla ve kâr kuralıyla otomatik aktarılsın.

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

1. **Aynı ürün:** tek sayfada satıcı teklifleri mi (Trendyol gibi), her satıcıya ayrı ürün sayfası mı?
2. **Hakediş bekleme süresi:** teslimden kaç gün sonra satıcının parası serbest kalsın? (Eski kodda 7 gün.)
3. **Komisyon:** herkese tek %7 mi, kategoriye göre farklı mı? Kargo ücreti komisyona dahil mi?
4. **Kargo:** satıcılar kendi kargo anlaşmasını mı kullanacak, Rafımda'nın anlaşmalı kargo kodunu mu?
5. **Satıcı kabulü:** yalnızca şirketler mi, şahıslar da mı? Onay elle mi, otomatik mi?
6. **Bezos fiyatı:** maliyetin üstüne %40 mı (maliyet × 1,40), satış fiyatının %40'ı kâr mı?
7. **Kategori ikonları:** 106 ikonun kaynağı ne?
8. **Hukuki metinler:** aracı hizmet sağlayıcı yükümlülükleri ve sözleşmeler avukata kontrol ettirilecek mi?

## Canlıya çıkmadan önce

- Vitrindeki geçici metinler ("Rafımda güvencesi", "Kolay iade" gibi) hakediş ve iade kuralları kesinleşince gözden geçirilmeli.
- Gerçek logo, iletişim bilgileri, hukuki metinler ve ödeme/kargo hesapları girilmeli.
- MySQL üzerinde tam deneme ve test alt alan adında kurulum.
