# Test sonuçları

Tarih: 29 Aralık 2026. Bu belgede yalnızca gerçekten çalıştırılan denemeler yazılıdır; çalıştırılamayanlar "Denenmedi" bölümündedir.

## 1. Otomatik test takımı

`php tests/run.php` (351 test). Her birleşim temiz veritabanıyla baştan çalıştırıldı.

| PHP | Veritabanı | Sonuç | Süre |
|---|---|---|---|
| 8.3.6 | SQLite (bellekte) | 351 geçti, 0 başarısız | 63 sn |
| 8.3.6 | MariaDB 10.11.14 | 351 geçti, 0 başarısız | 249 sn |
| 8.1.2 (Ubuntu 22.04 paketleri) | SQLite (bellekte) | 351 geçti, 0 başarısız | 63 sn |
| 8.1.2 (Ubuntu 22.04 paketleri) | MariaDB 10.11.14 | 351 geçti, 0 başarısız | 242 sn |

İlk PHP 8.1 turunda 4 test (Excel dışa aktarma) başarısız oldu; neden düzeltildi (PR #36), sonraki bütün turlar temiz.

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
| Zip açıldı, sihirbaz HTTP üzerinden dolduruldu | 2 saniyede kuruldu; 109 tablo, 1.112 kategori; ürün, sipariş ve aktarma kaynağı 0, yalnızca Rafımda'nın kendi (ürünsüz) mağazası |
| Gizli klasörler (`core`, `config`, `storage/logs`, `storage/private`, `storage/labels`, `docs`, `.htaccess`, `VERSION.json`) | Hepsi 403 |
| Yönetim panelindeki bütün bağlantılar gezildi (giriş yapılmış) | 1.975 sayfa, hatalı sayfa yok |
| Vitrin bağlantıları gezildi | Hatalı sayfa yok (ilk turda bulunan eksik satıcı sözleşmesi sayfası PR #37 ile eklendi) |
| Satıcı başvurusu HTTP formuyla, iki PDF belgeyle | Kaydedildi, belgeler `storage/private` altında, web'den erişilemez |
| Satıcı onayı, satıcı ürünü, sepet, ödeme (test kartı), satıcı paketi, kargoya verildi, teslim edildi | 800 TL satış, %10 komisyon 80 TL, 720 TL hakediş 15 gün sonrasına yazıldı |
| 15 gün sonrası taklit edildi, ödeme listesi ve ödeme kaydı | 720 TL ödenebilir göründü, ödeme kaydı sonrası bakiye 0 |
| `cron.php` aynı kısıtlarla | 24 zamanlanmış görevin hepsi "ok" |
| Daha sıkı `open_basedir` (geçici klasör listede yok) | Sihirbaz "Dosya yükleme" satırını kırmızı gösterip kurulumu durdurdu, ne yapılacağını yazdı (PR #38) |

## 4. Güncelleme ve geri alma

| Adım | Sonuç |
|---|---|
| Eski sürüm (commit 73979e2) kuruldu, satıcı, ürün, sipariş ve hakediş verisi oluşturuldu | Tamam |
| Yeni paket eski dosyaların üstüne açıldı, site açıldı | İlk istek 233 ms'de yedek aldı ve veritabanını güncelledi; eski sipariş ve bakiye korundu |
| Güncelleme sonrası yönetim paneli gezildi | 1.987 sayfa, hatalı sayfa yok |
| Geri alma: eski dosyalar geri kondu, kendiliğinden alınan yedek `mysql` ile içe aktarıldı (phpMyAdmin İçe Aktar ile aynı) | Site eski sürümde açıldı, veri yedeğin alındığı andaki gibi; yönetim paneli 1.986 sayfa hatasız |
| Yeniden güncelleme bu kez `cron.php` ile | Güncelleme ve zamanlanmış görevler sorunsuz |

## 5. Ekran genişlikleri

Chrome 131 (headless), 360, 768 ve 1366 px; ana sayfa, arama, ürün, sepet, satıcı başvurusu, yardım, KVKK, müşteri girişi, satıcı ve yönetim girişi.
Sonuç: hiçbir sayfada yana taşma yok, JavaScript hatası yok. İlk turda 360 px ana sayfada bulunan taşma PR #40 ile düzeltildi.
Araç: `tests/tools/responsive.py`.

## 6. Erişilebilirlik

axe-core 4.10.2, WCAG 2.0/2.1/2.2 A ve AA kuralları, 360 ve 1366 px. Vitrin 10 sayfa, yönetim paneli 6 sayfa, satıcı paneli 5 sayfa.
Sonuç: ciddi ve kritik bulgu 0 (düzeltmeden önce vitrinde 56, panellerde 17). Araç: `tests/tools/a11y.py`, `tests/tools/a11y_panels.py`.

## Denenmedi

- **Natro sunucusunun kendisi:** kurulum Natro'yu taklit eden temiz bir sunucuda denendi; Natro'daki LiteSpeed ve gerçek PHP ayarlarıyla
  ilk kurulum test alan adında yapılmalı.
- **Gerçek ödeme, kargo, SMS ve e-fatura hesapları:** API anahtarı olmadığı için bağlantılar sahte sunucularla denendi. Netgsm ve JetSMS
  bağlantıları resmî belge yerine açık kaynak istemcilere göre yazıldı; canlıda "Deneme SMS'i gönder" ile denenmeli.
- **Ekran okuyucuyla elle erişilebilirlik denemesi:** yalnızca otomatik tarama yapıldı.
- **Yük testi:** aynı anda çok sayıda ziyaretçiyle deneme yapılmadı.
