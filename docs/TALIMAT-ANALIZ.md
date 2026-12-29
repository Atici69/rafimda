# Kapsamlı tasarım ve pazaryeri talimatı: mevcut durum ve aşamalar

Kaynak: Yakup'un 29 Aralık 2026 tarihli "RAFIMDA.COM.TR – KAPSAMLI TASARIM, YAZILIM VE PAZARYERİ GELİŞTİRME TALİMATI".
Bu talimat `docs/GELISTIRME-TALEBI.md` (issue #6) ve `docs/BACKLOG.md` ile birlikte ana şartnamedir.
Durum: **Var** = çalışıyor ve testli, **Kısmi** = bir kısmı var, **Yok** = yapılacak. Aşağıdaki tablo başlangıç durumudur; 29 Aralık sonundaki durum en alttaki "Sonuç" bölümünde.

Ortak kurallar: site boş teslim edilir (örnek ürün, yorum, puan, stok, teslimat ya da güvence bilgisi üretilmez).
Görseller yalnızca Rafımda için bizim çizdiğimiz ya da açık lisanslı dosyalardır; kaynakları `NOTICE.md`'de yazılıdır,
her görsel panelden değiştirilebilir. Canlı siteye ve gerçek veriye dokunulmaz. Ara zip yok; en sonda tek zip.

## Talimat maddelerine göre mevcut durum

| # | Madde | Durum | Not |
|---|---|---|---|
| 1 | Çalışma kuralları (migration + geri dönüş, testler, commit, Natro, PHP 8.1–8.3) | Kısmi | PHP 8.2 test ortamı yok, eklenecek (Aşama 8) |
| 2 | Tasarım sistemi (lacivert, açık mavi, ölçülü turuncu, Poppins) | Kısmi | Renkler ve Poppins var; açık mavi ikincil renk ve tipografi ölçeği toparlanacak (Aşama 2) |
| 3 | Ana sayfa 14 bölüm, hepsi panelden yönetilir | Kısmi | Bölüm sistemi, slider, kategori şeridi, fırsat, ürün sekmeleri, mağazalar, markalar, hizmet şeridi var. Eksik: sıra 14 maddeye göre değil; "Sana özel öneriler" bölümü yok; ürün/kategori/mağaza elle seçimi her bölümde yok (Aşama 3) |
| 4 | Ürün kartı | Kısmi | Görsel, ad, fiyat, indirim, puan, favori, sepete ekle, az stok var. Eksik: satıcı mağazası, satıcı puanı, tahmini teslimat (Aşama 4) |
| 5 | Ürün detay | Kısmi | Çoklu görsel, yakınlaştırma, varyant, stok, sepet, favori, satıcı kutusu, teslim tarihi, açıklama, özellikler, yorumlar, soru-cevap, benzer ürünler, "diğer satıcılarda" kutusu var. Eksik: diğer satıcı tekliflerinin fiyat, satıcı puanı ve teslimatla karşılaştırma tablosu; satıcı değerlendirme özeti (Aşama 4) |
| 6 | Çok satıcılı pazaryeri | Var | Başvuru, panel, ürün, stok/fiyat, sipariş, kargo, iade/iptal, komisyon, hakediş, profil; yönetici onay, askı, komisyon, performans, denetim |
| 7 | Mobil deneyim | Kısmi | Mobil menü, filtre, sabit satın al çubuğu var. Eksik: alt navigasyon çubuğu, dokunma alanı denetimi (Aşama 5) |
| 8 | Arama ve filtre | Kısmi | Ürün/marka/kategori/mağaza önerisi, fiyat, marka, kategori, satıcı, puan, stok, sıralama var. Eksik: yazım hatası toleransı, popüler aramalar, teslimat seçeneği filtresi (Aşama 6) |
| 9 | Güven ve alışveriş | Var | Güvenli ödeme, satıcı doğrulama, gerçek yorum (yalnız teslim alan), takip, iade/iptal, KVKK ve mesafeli satış taslakları, yardım |
| 10 | Performans ve SEO | Kısmi | WebP, lazy loading, canonical, sitemap, robots, ürün ve breadcrumb verisi var. Eksik: ürün görsellerinde srcset, ölçüm (Aşama 7) |
| 11 | Güvenlik | Var | Yetki, CSRF, XSS, SQLi, dosya yükleme, oturum, satıcı izolasyonu, işlem kayıtları, log maskeleme; SecurityMatrixTest |
| 12 | Testler | Kısmi | 355 test; PHP 8.2 eklenecek, uçtan uca akışlar tekrar koşulacak (Aşama 8) |
| 13 | Son teslim 10 çıktı | Kısmi | Kurulum, güncelleme/geri dönüş, test sonuçları var. Eksik: tamamlanan/eksik listesi, ekran görüntüleri, canlıya geçiş kontrol listesi (Aşama 9) |

## Aşamalar (her biri ayrı PR, önce başarısız test)

1. **Süpürgeci kalıntıları:** vitrinde süpürgeye özgü kurallar (CategoryLayout, BrandHub, PriceAudit, MarketPrice, hizmet şeridi yazıları), üst menünün ana kategorileri göstermesi, kategori ürün sayısına onaysız ürünlerin girmemesi.
2. **Tasarım sistemi:** renk ve tipografi değişkenleri tek yerde, açık mavi ikincil renk, başlık/fiyat/açıklama hiyerarşisi.
3. **Ana sayfa:** 14 bölümlük varsayılan sıra, "Sana özel öneriler", her bölümde başlık, aç/kapat, sıralama ve elle ürün/kategori/mağaza seçimi; yönetici ana sayfayı değiştirdiyse dokunulmaz.
4. **Ürün kartı ve ürün detay:** kartta satıcı, satıcı puanı, tahmini teslimat; detayda teklif karşılaştırma tablosu ve satıcı değerlendirme özeti.
5. **Mobil:** alt navigasyon, en az 44 px dokunma alanları, mobil filtre ve ödeme adımı denetimi.
6. **Arama:** Türkçe karakter ve yazım hatası toleransı, "Bunu mu demek istediniz?", popüler aramalar, teslimat filtresi.
7. **Performans ve SEO:** ürün görsellerinde srcset, sorgu ve indeks denetimi, sayfa ağırlığı ölçümü.
8. **Testler:** PHP 8.2 ortamı, 6'lı matris (8.1/8.2/8.3 × SQLite/MariaDB), temiz kurulum ve güncelleme, uçtan uca akışlar, 360/768/1366 ekran.
9. **Son teslim:** tamamlanan/eksik listesi, canlıya geçiş kontrol listesi, masaüstü ve mobil ekran görüntüleri, tek zip ve SHA-256.

## Sonuç (29 Aralık 2026)

Dokuz aşamanın hepsi tamamlandı ve ana dala alındı: PR #45 (analiz ve Süpürgeci kalıntıları), #46 (tasarım sistemi), #47 (ana sayfa 14 bölüm),
#48 (ürün kartı ve teklif tablosu), #49 (mobil alt menü ve dokunma alanları), #50 (arama), #51 (performans), son teslim PR'ı (test ortamı,
belgeler, ekran görüntüleri, zip). Madde madde durum: [TAMAMLANAN-EKSIK.md](TAMAMLANAN-EKSIK.md). Test sonuçları: [TEST-SONUCLARI.md](TEST-SONUCLARI.md).

## 29 Aralık ana geliştirme ve pazaryeri dönüşüm talimatı (11:33)

Kaynak: Yakup'un 29 Aralık 2026 tarihli "RAFIMDA – ANA GELİŞTİRME VE PAZARYERİ DÖNÜŞÜM TALİMATI". Yukarıdaki talimatla birlikte geçerlidir.
Aynı gün verilen kararlar: ana sayfada bol slider ve ürün vitrini; Süpürgeci satıcı mağazası (yalnızca robot ve dikey süpürge, Süpürgeci'deki
fiyatla); "Satıcı ol" ve "Satıcı girişi" bağlantıları; **tek ürün sayfasında çok satıcı** (28 Aralık'taki "her satıcıya ayrı sayfa" kararının yerine);
"Açılan Kutu" logosu.

| Madde | Durum | Nerede |
|---|---|---|
| Bağımsız yazılım, FriSay bağımlılığı yok | Var | Depoda FriSay kodu yok; eski depo yalnızca okundu |
| Eski Rafımda kategori ağacı ve iş kuralları | Var | 4 seviyeli kategori ağacı, satıcı süreçleri (PR #1–#3) |
| Mevcut özellikler ve veriler korunur | Var | Her değişiklik migration'la; güncelleme denemesi TEST-SONUCLARI'nda |
| Tasarım: arama, kategori menüsü, kampanya ve vitrin alanları, mağazalar, kart bilgileri, güven alanı, mobil | Var | PR #46–#49, #53 (bol slider ve vitrin), #56 (logo) |
| Satıcı başvurusu, doğrulama, belge yönetimi | Var | PR #1, #3 |
| Satıcı paneli ve personel yetkileri | Var | PR #1 |
| Çok satıcılı katalog | Var | Her ürün bir satıcıya ait (PR #1) |
| Barkod ve ürün kimliğiyle ürün birleştirme | Var | PR #55 |
| Tek ürün sayfasında birden fazla satıcı teklifi | Var | PR #55 ("Tüm satıcılar" tablosu) |
| Gelişmiş Buybox | Var | PR #55 (fiyat ya da fiyat + puan + kargo hızı, ağırlıklar panelden) |
| Ürün onay ve moderasyon | Var | Ürün onayı, kilit ve itiraz (PR #1, #27); güvenilir mağazaya onaysız yayın (PR #54) |
| XML/Excel aktarımı ve otomatik kategori eşleme | Var | Ürün aktarma merkezi (PR #10'lar); kurallı kategori eşleme (PR #54) |
| Satıcı bazlı sipariş bölme | Var | PR #1 |
| Satıcı bazlı kargo ve takip | Var | PR #1, #3 |
| Komisyon hesaplama | Var | PR #1 (kategori ve ürün oranı, davet indirimi) |
| Cüzdan ve hakediş defteri | Var | PR #1 (değiştirilemez defter, 15 gün bekleme, mutabakat) |
| İade, iptal ve uyuşmazlık yönetimi | Var | İade/iptal (PR #7), uyuşmazlık (PR #57) |
| Satıcı puanı ve performans raporları | Var | PR #8 ve sonrası |
| Mağaza sayfaları | Var | PR #1 |
| Yönetici pazaryeri kontrol merkezi | Var | Pazaryeri menüsü: satıcılar, onaylar, hakedişler, raporlar, risk, uyuşmazlık, mesajlar |
| Gelişmiş arama ve filtre | Var | PR #50 |
| Stok rezervasyonu | Var | Sipariş anında stok düşer; ödenmeyen kartlı sipariş süre sonunda iptal edilip stok geri eklenir (Ayarlar › Mağaza) |
| Sahte sipariş ve dolandırıcılık risk kontrolleri | Var | Risk uyarıları (Pazaryeri › Risk uyarıları) |
| Satıcı kalite puanı | Var | Satıcı puanı (zamanında kargo, iptal, yanıt, müşteri puanı) |
| Müşteri-satıcı mesajlaşması | Var | PR #58 |
| Reklam ve sponsorlu ürün | Var | Yakup 29 Aralık: sabit ücretli paket. Ana sayfa vitrini (15/20/30 gün) ve kategori sponsorluğu (kategori çarpanlı fiyat); bakiyeden ya da havaleyle ödeme, yönetim onayı, sırayla gösterim, gösterim/tıklama/sipariş sayıları. Kartla ödeme yok (ödeme kuruluşu entegrasyonları siparişe bağlı). |
| Kampanya ve kupon yönetimi | Var | Pazarlama modülü |
| Satıcı analitik paneli | Var | Satıcı paneli › Satış raporu |
| Bildirim altyapısı | Var | E-posta, 5 SMS firması, mobil bildirim altyapısı |
| API ve mobil uygulama altyapısı | Var | `mobileapi` modülü |
| Rafi alışveriş asistanı | Kısmi | PR #59: ürün önerisi gerçek katalogdan; sipariş, kargo ve iade soruları sonraki adım |
| Gerçek ödeme, kargo, SMS, fatura servisleri canlı gibi gösterilmez | Var | Bağlantılar sahte sunucularla test edildi; canlı denemesi hesaplar girildikten sonra (CANLIYA-GECIS-TR.md) |
