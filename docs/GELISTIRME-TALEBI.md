<!-- Yakup'un ana geliştirme talebi (GitHub issue #6, 28 Aralık 2026). Ana şartname budur; docs/BACKLOG.md ve docs/RAFIMDA-PLAN.md bununla birlikte okunur. -->

# Rafımda — Tam Kapsamlı, Üretime Hazır Pazaryeri Platformu (Otonom Uçtan Uca Geliştirme)

## Görev ve çalışma biçimi — zorunlu
Bu görev, `Atici69/rafimda` deposunun tamamını inceleyerek Rafımda'yı Türkiye pazarı için çok satıcılı, modern, güvenli, hızlı ve gerçek kullanıma hazır bir pazaryeri platformuna dönüştürmektir. Hedef; Trendyol ve Hepsiburada'da bulunan temel satıcı/müşteri/yönetim yeteneklerini kapsamak, bunların üzerine ayırt edici özellikler geliştirmektir. "Rakiplerden üstün" hedefi bir ürün vizyonudur; doğrulanmamış üstünlük veya performans iddiası yazma.

**Kullanıcı rutin geliştirme boyunca soru, onay veya adım adım talimat vermeyecek.** Mevcut README, plan, mimari, backlog ve kodu esas al; çelişkileri kod ve belgelerden çöz. Güvenli varsayılanlar kullan. Yalnızca hukuken/teknik olarak dışarıdan zorunlu bir erişim anahtarı, gerçek hesap veya kullanıcıya ait gizli bilgi olmadan tamamlanamayacak entegrasyonlarda entegrasyonu sağlayıcı arayüzü + test/sandbox modu olarak tamamla, eksik sırrı açıkça belgele; sahte canlı başarı gösterme. Uygulamayı geliştirmeyi bunun yüzünden durdurma.

Görevi küçük parçalara böl, kendi sıranı belirle, her parçada başarısız testi önce yaz, sonra kodu düzelt. Testleri, statik kontrolleri, güvenlik kontrollerini ve paket doğrulamasını kendin çalıştır; başarısızları gider ve tekrar çalıştır. Sadece rapor yazıp bırakma: kodu gerçekten uygula. Mevcut çalışan özellikleri geriye dönük bozma. Her önemli değişikliği commit et. Son kullanıcıdan rutin onay bekleme.

## 1. Önce mevcut projeyi anla
- `README.md`, `docs/RAFIMDA-PLAN.md`, `docs/ARCHITECTURE.md`, `docs/BACKLOG.md`, `docs/PAZARYERI.md`, kurulum/güncelleme belgeleri ve tüm modülleri oku.
- Mevcut modüler PHP çekirdeğini koru; gereksiz yeniden yazım yapma. Süpürgeci/Frisay markası, metinleri, ürün-özel kodları ve yabancı marka artıkları kalmasın. Rafımda bağımsız ürün kimliği olsun.
- Depodaki gerçek durum ile belgelerde vaat edilen özellikleri karşılaştır; her özelliği kod + test + kullanıcı arayüzü ile doğrula.
- Eksik/yarım/çalışmayan alanlar için backlog oluştur ve tamamla. Dokümandaki eski açık kararları mümkün olduğunca güvenli ayarlarla çöz; soru sorma.

## 2. Ürün ve kullanıcı deneyimi
- Tamamen responsive, mobile-first, erişilebilir ve hızlı tasarım. Lacivert + turuncu + beyaz marka sistemi; temiz, premium, güven veren, ciddi ticari görünüm. Gerçek ürün fotoğrafları, net ürün kartları, büyük ve anlaşılır görseller; yapay sloganlar, boş kahraman metinleri, çizgi illüstrasyon ağırlıklı vitrin yok.
- Masaüstü/tablet/telefon; Türkçe karakter, TL/TRY, Türkiye adres/telefon biçimleri, yerel tarih-saat ve kargo akışları.
- Ana sayfa: mega menü, kategori ağacı, kampanya alanları, kişiselleştirilmiş vitrin, popüler ürünler/markalar/mağazalar, yeni gelenler, fırsatlar, güven unsurları, mobil alt navigasyon.
- Arama: yazım hatası toleransı, eş anlamlı/öneri, otomatik tamamlama, barkod/SKU/marka/kategori, filtreler, sıralama, arama geçmişi ve sıfır sonuç önerileri.
- Kategori ve ürün sayfaları: filtreler, teknik özellikler, varyantlar, stok, tahmini teslimat, satıcı bilgisi, değerlendirmeler, soru-cevap, benzer ürünler, karşılaştırma, favori, paylaşım, şikâyet.
- Ürün görselleri: çoklu görsel, yakınlaştırma, varyant görseli, güvenli yükleme, thumbnail/WebP/AVIF uygun olduğunda, lazy-load, CDN uyumlu URL stratejisi.
- Kullanılabilirlik: klavye ile gezinme, WCAG 2.2 AA hedefi, kontrast, focus, ekran okuyucu etiketleri, hata/boş/yükleniyor durumları, Türkçe doğrulama mesajları.

## 3. Müşteri hesabı ve alışveriş
- Kayıt/giriş, e-posta doğrulama, parola sıfırlama, güvenli oturumlar, isteğe bağlı 2FA, adres defteri, profil, izin/tercih yönetimi.
- Sepet, tek ödeme ile çok satıcılı sepet, satıcı/paket bazında alt sipariş, stok rezervasyonu ve süre aşımı, fiyat/stok tekrar doğrulaması.
- İndirim kodu, kupon, hediye kartı/puan altyapısı, kampanya kombinasyon kuralları, sepet/ürün/satıcı/kategori bazlı promosyon.
- Misafir ödeme (ayar kontrollü), güvenli ödeme yönlendirmesi, 3D Secure sağlayıcı akışları, ödeme başarısız/tekrar dene/iade/iptal ve idempotency.
- Sipariş geçmişi, paket bazında takip, iptal, iade, değişim, cayma, destek talebi, fatura/fiş görüntüleme, bildirim tercihleri.
- Ürün/satıcı değerlendirmesi yalnızca doğrulanmış alışveriş sonrası; sahte/tekrarlı yorum önleme ve moderasyon.
- Ürün soru-cevap, müşteri-satıcı mesajlaşma, ek dosya güvenliği ve moderasyon.
- Favoriler, listeler, ürün karşılaştırma, stok/fiyat alarmı, tekrar satın al, son görüntülenenler.

## 4. Satıcı merkezi — kapsamlı profesyonel panel
- Şahıs/şirket başvurusu, KYC/KYB belge ve vergi bilgileri, IBAN doğrulama/değişiklik onayı, sözleşme sürüm ve onay kayıtları; yönetici manuel onayı ve risk incelemesi.
- Mağaza profili, logo/kapak, açıklama, çalışma saatleri, mağaza puanı, takipçi, vitrin, mağaza kuponu.
- Personel daveti, rol/izin matrisi, işlem geçmişi, çok kullanıcılı satıcı hesabı.
- Ürün ekleme/düzenleme/toplu düzenleme, varyant, barkod/SKU, kategori özellikleri, görsel yönetimi, ürün onay/ret ve gerekçesi, yasaklı/kısıtlı ürün kuralları.
- Excel/CSV/XML feed içe/dışa aktarma; alan eşleme, kategori/marka eşleme hafızası, önizleme, test modu, delta güncelleme, zamanlama, hata raporu, tekrar deneme, görsel URL güvenliği, feed başına log ve bildirim.
- Stok/fiyat toplu güncelleme, fiyat geçmişi, minimum/maksimum fiyat, marj ve kâr hesapları, stok uyarısı, çoklu depo/şube altyapısı.
- Sipariş kabul/ret (kurallı), hazırlık, paketleme, kargo etiketi, takip, iptal/iade/değişim ve SLA gecikme uyarıları.
- Satıcı performansı: zamanında kargo, iptal, iade, müşteri memnuniyeti, kusurlu ürün, cevap süresi; şeffaf puanlama ve itiraz.
- Komisyon, kesintiler, kargo, kampanya katkısı, iade/ters kayıt, hakediş, mutabakat, ödeme geçmişi ve indirilebilir raporlar.
- Satıcı reklamları, sponsorlu ürün/mağaza, kampanya başvurusu, kupon ve promosyon yönetimi; reklam etiketleri açık ve ölçüm şeffaf.
- Satıcı destek merkezi, duyurular, eğitim, yardım videoları ve Rafi asistanı.

## 5. Yönetici / operasyon merkezi
- Güvenli yönetici girişi, RBAC/izinler, 2FA desteği, IP/cihaz oturum görünümü, kritik işlemlerde yeniden doğrulama.
- Dashboard: satış, GMV, net gelir, komisyon, sipariş, dönüşüm, sepet, satıcı, müşteri, iade, stok, kargo, ödeme ve hata göstergeleri.
- Satıcı başvuruları, KYC, mağaza/ürün onayı, risk/şikâyet, ceza/itiraz, askıya alma ve denetim izi.
- Katalog: kategori ağacı, özellikler, marka, barkod/ürün eşleştirme, mükerrer kayıt, yasaklı ürün, toplu işlemler.
- Sipariş merkezi: tüm alt siparişler, ödeme durumu, paket/kargo, iptal/iade/değişim, manuel müdahale ve işlem nedeni.
- Finans: komisyon kuralları, satıcı cüzdan defteri, bloke/bekleyen hakediş, ödeme listeleri, iade/chargeback, günlük mutabakat, CSV/XLSX dışa aktarma.
- Kampanya, kupon, reklam envanteri, banner, ana sayfa vitrin editörü ve zamanlama.
- Müşteri/satıcı destek masası, SLA, atama, iç not, hazır yanıt, eskalasyon.
- İçerik/CMS, sayfalar, blog/rehber, yardım merkezi, duyuru, hukuki metin sürümleri.
- Ayarlar: vergi/KDV, komisyon, kargo, ödeme, e-posta/SMS, SEO, güvenlik, cron, log, yedek, bakım modu, özellik bayrakları.
- Her kritik yönetici eylemi denetim kaydına alınmalı; silme yerine arşiv/soft-delete tercih edilmeli.

## 6. Finans, ödeme, komisyon ve mevzuat
- Sipariş kalemi/satıcı bazında çift taraflı veya dengeli muhasebe mantığına uygun değiştirilemez defter kayıtları; her hareketin kaynak sipariş/işlem referansı.
- Komisyon kuralları kategori/ürün/satıcı/kampanya bazında; kargo bedeli varsayılan komisyonsuz; KDV ve yuvarlama kuralları testli.
- Hakediş bekleme, teslim/itiraz/iade/chargeback blokesi, ödeme talebi, toplu ödeme dosyası, mutabakat ve ters kayıtlar.
- Ödeme kuruluşu adaptörleri (PayTR, iyzico ve uygun diğerleri) yalnızca resmi API/dokümantasyon ile; sandbox ve webhook imza doğrulaması; tekrar gelen webhook idempotent. Gerçek anahtar yoksa test adaptörü, konfigürasyon ekranı ve kurulum dokümanı hazırla; canlı ödeme başarılıymış gibi davranma.
- E-fatura/e-arşiv sağlayıcı adaptörü; satıcı faturası ve platform komisyon faturası ayrımı; entegrasyon yoksa manuel belge yükleme/numara alanı.
- KVKK, ETK, mesafeli satış, ön bilgilendirme, cayma/iade, aracı hizmet sağlayıcı, vergi ve tüketici mevzuatına göre veri/izin/sözleşme altyapısı. Hukuki metinleri avukat onayı gerektiren taslak olarak işaretle; hukuki uygunluk garantisi verme.
- Kart verisi saklama; PCI kapsamını büyütme. Kişisel veriyi en aza indir, saklama/imha ve erişim kayıtları oluştur.

## 7. Kargo ve lojistik
- Kargo sağlayıcı adaptör mimarisi; anlaşma kodu, desi/ağırlık, paket bazında ücret, etiket, takip, iptal, teslim ve iade etiketi.
- Kargo API yoksa manuel takip ve açık durum; sahte otomatik takip yok.
- Çoklu depo, stok lokasyonu, paket bölme, kısmi gönderim, teslimat tahmini, gecikme ve kayıp paket süreci.
- İleride aynı gün/ertesi gün, mağazadan teslim, randevulu teslimat ve iade noktası desteğine açık tasarım.

## 8. Pazaryeri bağlantıları ve ürün veri merkezi
- Satıcıların kendi Trendyol/Hepsiburada/N11/Amazon vb. hesaplarını bağlaması için sağlayıcı bazlı connector sistemi.
- Ürün, stok, fiyat, sipariş, kargo, fatura ve iade senkronizasyonu; kuyruk, rate limit, retry, dead-letter, hata ekranı ve bağlantı sağlığı.
- API anahtarları şifreli saklanmalı; platformun rakip sitelere izinsiz erişimi/scraping'i yapılmamalı; yalnızca yetkili resmi API'ler.
- XML Hub: çoklu kaynak, şema algılama, XPath/JSONPath eşleme, kategori/marka eşleme, fiyat formülü, KDV, marj, stok kuralı, varyant, görsel, delta, cron, test/önizleme, log, hata satırı, yeniden çalıştırma, kaynak bazlı öncelik.
- Bezos ve diğer tedarikçi feed'leri ayrı kural setleriyle; fiyat/KDV/marj hesapları birim testli ve yönetilebilir.

## 9. Rakiplerden farklılaştıran özellikler
- Rafi AI alışveriş asistanı: doğal Türkçe arama, bütçeye göre öneri, ürün karşılaştırma, filtreleme, mağaza/ürün soruları; sadece gerçek katalog verisine dayanmalı, fiyat/stok uydurmamalı.
- Akıllı buybox/teklif sıralaması: fiyat, stok güvenilirliği, teslimat hızı, satıcı performansı, iade oranı; reklam varsa organik sıralamadan net ayrılmalı ve reklam etiketi gösterilmeli.
- Şeffaf satıcı kalite puanı ve performans panosu; satıcıya neden sıralandığını açıklama.
- Fiyat geçmişi ve adil fiyat uyarısı; sahte indirim/önceki fiyat manipülasyonuna karşı denetim.
- Görsel/barkod ile ürün bulma altyapısı (harici AI servisi olmadan temel barkod/benzerlik; API varsa opsiyonel).
- Kişiselleştirme ve öneri motoru; açık rıza/tercih ayarları, kapatılabilir.
- Sadakat/puan, davet/affiliate, içerik üreticisi ortaklığı, hediye listeleri.
- Satıcı için talep tahmini, stok tükenme tahmini, fiyat/kâr simülasyonu ve satış içgörüleri (veri yeterliliği kontrolü).
- Açık API, webhook, uygulama/entegrasyon pazarı, modül SDK'sı ve geliştirici dokümantasyonu.
- Çoklu dil/para birimi ve ülke bazlı vergi/kargo genişlemesine uygun veri modeli; ilk sürüm Türkiye/TRY.

## 10. SEO, büyüme ve pazarlama
- SSR/SEO dostu URL, canonical, hreflang altyapısı, sitemap parçalama, robots, meta, OpenGraph, JSON-LD Product/Offer/Breadcrumb/Organization, pagination ve filtre indeksleme politikası.
- Google Merchant Center feed, Meta katalog feed'i, reklam dönüşüm olayları için izinli/mahremiyet dostu entegrasyon.
- E-posta/SMS/push adaptörleri, sepet terk, stok geldi, fiyat düştü, sipariş/kargo bildirimleri, abonelikten çıkma ve izin kayıtları.
- Kampanya takvimi, flash sale, kupon, affiliate, referans, içerik/blog, landing page, A/B test altyapısı.
- Analitik: funnel, arama başarısı, ürün görüntüleme, sepete ekleme, ödeme dönüşümü, satıcı performansı; bot/tekrar olay filtreleri.

## 11. Teknik kalite, güvenlik ve performans
- Natro cPanel paylaşımlı hosting hedefini birinci sınıf kabul et. PHP 8.1+; MySQL 5.7+/MariaDB 10.3+; Apache mod_rewrite; pdo_mysql, mbstring, curl, gd, openssl, xmlreader, zip. Canlı ortamda Node/Composer/SSH zorunlu olmasın. Gerekli vendor bağımlılıkları dağıtım ZIP'ine dahil edilsin. Cron ile kuyruk/scheduler çalışabilsin.
- `public/` web kökü önerilir; Natro'da alan adı kökü doğrudan proje klasörüyse özel `.htaccess` ve kurulum yönergesi ile `core/`, `storage/`, `.env`, yedekler ve özel dosyalar HTTP erişimine kapatılmalı. Web root dışına taşıma mümkün değilse güvenli deny kuralları ve test ekle.
- SQL parametreli; CSRF; XSS çıktı kaçışlama; SSRF; IDOR; SQLi; dosya yükleme; MIME ve içerik doğrulama; path traversal; brute force; session fixation; privilege escalation; rate limit; güvenlik başlıkları; güvenli parola hash; secret encryption; log redaction.
- OWASP ASVS seviyesine uygun kontrol listesi, bağımlılık taraması, SAST, secret scan, composer audit (kullanılıyorsa), PHP lint, statik analiz.
- DB migration'ları tekrarlanabilir ve geri alınabilir; yedek/geri yükleme doğrulaması; hata durumunda güvenli geri dönüş.
- İndeksler, sorgu optimizasyonu, sayfalama, cache, kuyruk, N+1 kontrolü, görsel optimizasyonu. Paylaşımlı hosting kaynak limitlerini aşan işleri kuyruklara böl; memory/time limit aşımında kaldığı yerden devam.
- Log, health check, cron health, hata izleme, bakım modu, yedekleme, güncelleme ve rollback.
- Çok kiracılı/satıcı veri izolasyonu: her satıcı yalnızca kendi verisini görür/değiştirir; bu durum testlerde zorunlu.

## 12. Test ve kalite kapısı — hiçbir madde atlanmayacak
Önce her yeni bug/özellik için başarısız test yaz, sonra uygulamayı düzelt. En az:
1. Mevcut tüm test paketi ve regresyon.
2. MySQL/MariaDB entegrasyon testleri (SQLite tek başına yeterli sayılmaz).
3. Migration fresh install + upgrade + rollback testleri.
4. Unit, integration, API contract, webhook signature/idempotency testleri.
5. Auth/authorization/tenant isolation/IDOR/CSRF/XSS/SQLi/upload/SSRF/rate-limit güvenlik testleri.
6. Uçtan uca müşteri akışları: kayıt, arama, filtre, ürün, sepet, çok satıcılı checkout, ödeme sandbox, sipariş, paket, kargo, teslim, iade, refund, yorum.
7. Satıcı akışları: başvuru, onay, ürün, varyant, XML/Excel, sipariş, kargo, cüzdan, hakediş, mutabakat, personel.
8. Yönetici akışları: katalog, satıcı, komisyon, kampanya, şikâyet, destek, finans, içerik ve ayarlar.
9. Responsive görsel testleri: 360px telefon, 768px tablet, 1366px masaüstü; ana sayfa, kategori, ürün, sepet, checkout, müşteri paneli, satıcı paneli, yönetim.
10. Performans: kritik sorgular, büyük katalog, sayfalama, kuyruk, eşzamanlı stok/checkout yarış koşulları.
11. Paket testi: temiz Linux/Apache/PHP ortamında ZIP aç, kur, DB bağla, kurulum sihirbazını tamamla, cron çalıştır, temel sipariş akışını test et.
12. Kurulumdan sonra güvenlik taraması: kurulum sihirbazı kilitli, örnek/test hesapları devre dışı, debug kapalı, varsayılan parolalar yok, gizli dosyalar erişilemez.
13. Her testin sonucu ve ortamı `docs/TEST-SONUCLARI.md` içinde raporlansın. Çalıştırılmayan test "geçti" yazılmasın. Başarısız test kalırsa nedenini ve engelini açıkça belirt; kritik testler başarısızken üretime hazır deme.

## 13. Tek ZIP teslimatı — Natro'ya yüklenebilir
Nihai teslim tek bir dosya olacak: `dist/rafimda-natro-ready.zip`.
- ZIP içinde kaynak kod, gerekli runtime bağımlılıkları, tema/modüller, kurulum sihirbazı, migration'lar, cron, örnek env şablonu, lisans/üçüncü taraf bildirimleri ve kurulum/güncelleme/geri dönüş belgeleri eksiksiz.
- Geliştirme test dosyaları dağıtımda gerekmiyorsa dışarıda kalabilir; fakat test raporu ve sürüm manifesti ZIP içinde olsun.
- ZIP açıldığında Natro'da alan adının hedef klasörüne yüklenip çıkarılabilmeli; dosya/dizin izinleri doğru olmalı; kurulum sihirbazı veritabanı bilgilerini almalı; örnek admin hesabı/parolası sabit olmamalı.
- `INSTALL-NATRO-TR.md`: adım adım cPanel MySQL, dosya yükleme, PHP sürümü/extension kontrolü, kurulum, cron, SMTP, SSL, yedek, ilk güvenlik kontrolü.
- `UPDATE-ROLLBACK-TR.md`: yedek, güncelleme, migration, geri dönüş.
- ZIP SHA-256 checksum üret; sürüm numarası ve build tarihi yaz.
- ZIP'i gerçekten açıp içerik bütünlüğü, gerekli dosyalar, izinler ve kurulum testini doğrula. Bozuk/eksik ZIP teslim etme.
- Tek ZIP dışında alternatif parçalı paket teslim etme. Kaynak GitHub deposunda kalabilir; kullanıcıya teslim edilecek ana artefakt tek ZIP'tir.

## 14. Tamamlanma kriteri
Görev ancak şu koşulların tümü sağlanınca tamamlandı sayılır:
- Kritik pazaryeri modülleri gerçekten uygulanmış ve birbirine entegre.
- Müşteri, satıcı, yönetici uçtan uca akışları çalışıyor.
- MySQL/MariaDB testleri ve güvenlik/regresyon testleri gerçek ortamda çalıştırılmış.
- Bilinen kritik/yüksek güvenlik açığı yok; kalan orta/düşük riskler raporlu.
- Mobil ve masaüstü arayüzleri test edilmiş.
- Natro üzerinde gereken runtime bağımlılıkları ZIP'te var; SSH/Node/Composer gerektirmeden kurulum doğrulanmış.
- Tek ZIP üretilmiş, checksum alınmış, temiz kurulumdan geçmiş.
- README, plan, backlog, kurulum ve test raporları gerçek durumla güncellenmiş.
- Nihai rapor: yapılanlar, test komutları ve gerçek sonuçlar, bilinen kısıtlar, dış servislerde gereken gerçek hesap/anahtarlar, ZIP dosya adı/boyutu/SHA-256.

**Önemli:** Trendyol/Hepsiburada'nın marka, tasarım, metin veya özel kodlarını kopyalama. Aynı ticari işlevleri bağımsız ve özgün biçimde uygula. Hızlıca tamamlandı demek yerine doğru, test edilmiş ve kurulabilir ürün çıkar.
