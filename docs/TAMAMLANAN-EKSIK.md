# Tamamlanan ve eksik kalan özellikler

Tarih: 29 Aralık 2026. Kaynaklar: Yakup'un 29 Aralık tarihli kapsamlı tasarım ve pazaryeri talimatı ([TALIMAT-ANALIZ.md](TALIMAT-ANALIZ.md)),
geliştirme talebi ([GELISTIRME-TALEBI.md](GELISTIRME-TALEBI.md)) ve Trendyol/Hepsiburada karşılaştırma listesi ([BACKLOG.md](BACKLOG.md)).
"Tamam" yazan her madde otomatik testlerle denendi; test sonuçları [TEST-SONUCLARI.md](TEST-SONUCLARI.md).

## Talimat maddelerine göre

| # | Madde | Durum | Not |
|---|---|---|---|
| 1 | Çalışma kuralları | Tamam | Her değişiklik ayrı PR ve commit; migration'lar geri alınabilir; PHP 8.1, 8.2, 8.3 ile SQLite ve MariaDB'de test edildi |
| 2 | Tasarım sistemi | Tamam | Lacivert ana renk, açık mavi ikincil, turuncu yalnızca kampanya, Poppins, tek yazı ölçeği; renk karşıtlığı testli |
| 3 | Ana sayfa 14 bölüm | Tamam | Hepsi panelden açılıp kapanır, sıralanır, başlığı değişir; ürün, kategori, mağaza ve marka elle seçilebilir |
| 4 | Ürün kartı | Tamam | Görsel, ad, fiyat, indirim, puan, satıcı, satıcı puanı, stok, tahmini teslim, favori, sepete ekle |
| 5 | Ürün detay | Tamam | Çoklu görsel ve yakınlaştırma, varyant, stok, satıcı ve puanı, teslim tarihi, yorumlar, soru-cevap, benzer ürünler; tek sayfada bütün satıcıların teklif tablosu ve Buybox |
| 6 | Çok satıcılı pazaryeri | Tamam | Başvuru, onay, askı, panel, ürün, stok, sipariş, kargo, iade, komisyon, hakediş, mutabakat |
| 7 | Mobil deneyim | Tamam | Alt navigasyon, 44 px dokunma alanları, mobil filtre, sabit satın al çubuğu |
| 8 | Arama ve filtre | Tamam | Ürün, marka, kategori, mağaza önerisi; yazım hatası ve Türkçe karakter toleransı; popüler aramalar; fiyat, marka, kategori, satıcı, puan, stok, hızlı kargo filtreleri; sıralama |
| 9 | Güven ve alışveriş | Tamam | Güvenli ödeme, satıcı doğrulama, yalnız teslim alanın yorumu, sipariş takip, iade ve iptal, yasal metin taslakları, yardım merkezi |
| 10 | Performans ve SEO | Tamam | WebP, ekrana göre görsel, tembel yükleme, indeksler, sorgu bütçesi testi, canonical, site haritası, robots, ürün ve breadcrumb verisi |
| 11 | Güvenlik | Tamam | Yetki, CSRF, XSS, SQL enjeksiyonu, dosya yükleme, oturum, satıcılar arası izolasyon, işlem kayıtları, loglarda maskeleme |
| 12 | Testler | Tamam | 402 otomatik test, 6'lı matris, temiz kurulum, güncelleme ve geri dönüş, uçtan uca akış, erişilebilirlik ve ekran boyutu taraması |
| 13 | Son teslim | Tamam | Bu belge, kurulum, güncelleme/geri dönüş, test sonuçları, canlıya geçiş listesi, ekran görüntüleri ve zip |

## 29 Aralık ana geliştirme talimatı ve aynı gün verilen kararlar

| İş | Durum |
|---|---|
| Ana sayfada bol slider ve ürün vitrini (3 ara slider, 8 kategori vitrini, indirimli ve öne çıkan ürünler) | Tamam (PR #53); görseli olmayan slider ve ürünü olmayan vitrin görünmez |
| Üst şeritte "Satıcı ol" ve "Satıcı girişi", telefonda menüde | Tamam (PR #53) |
| Süpürgeci satıcı mağazası: yalnızca robot ve dikey süpürge, sitedeki fiyat ve stok | Tamam (PR #54); ilk aktarım canlıda cron ile, gerçek beslemeyle denenmedi |
| Tek ürün sayfasında çok satıcı, barkodla birleştirme, ayarlanabilir Buybox, barkodla teklif | Tamam (PR #55) |
| "Açılan Kutu" logosu, favicon ve uygulama simgeleri | Tamam (PR #56) |
| İade uyuşmazlığında Rafımda hakemliği | Tamam (PR #57) |
| Müşteri-satıcı mesajlaşması | Tamam (PR #58) |
| Rafi alışveriş asistanı | Kısmen (PR #59): ürün önerisi var; sipariş, kargo ve iade soruları yok |
| Reklam ve sponsorlu ürün | Var: ana sayfa vitrini ve kategori sponsorluğu (sabit ücretli paket, bakiyeden ya da havaleyle). Kartla ödeme ve tıklama başı reklam yok |
| Tanıtım slider ve bannerları | Var: kurulumda 5 ana slider, 3 ara slider, 4 banner (çizim; fotoğraf yok). Panelden değiştirilir |

## Bilerek gerçek hesap olmadan bırakılanlar

Bu bölümler yazılımda hazırdır, ama sizin hesap ya da anahtar girmeniz gerekir; gerçek hesapla denenmediler:

- Ödeme (PayTR, iyzico), kargo firmalarının API'leri, SMS firmaları, e-fatura entegratörü, SMTP. Sahte sunucularla testlidir.
- Netgsm ve JetSMS bağlantıları resmi belge yerine açık kaynak istemcilere göre yazıldı; canlıda bir kez "Deneme SMS'i gönder" gerekir.
- Yasal metinler taslaktır; avukat onayı gerekir.

## Karşılaştırma listesinden kalanlar

Trendyol ve Hepsiburada karşılaştırma listesindeki satırların güncel durumu [BACKLOG.md](BACKLOG.md) dosyasındadır. Kalanların çoğu
"Sonra" ve "İleride" aşamasındadır (ör. kartta taksit bilgisi, kişiye özel kupon, canlı yayın, üyelik programı, konuma göre teslim
tarihi). Bu teslimdeki yeni işler: kişiye özel öneriler, popüler aramalar ve yazım hatası toleransı satırları "Kısmen" olarak güncellendi.
