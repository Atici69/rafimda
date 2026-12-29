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
