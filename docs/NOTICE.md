# Üçüncü taraf bileşenler ve lisanslar

Rafımda Platform'un PHP, JavaScript ve CSS kodu Rafımda'ya aittir; pakette Composer, npm ya da başka bir üçüncü taraf kod kütüphanesi yoktur.
Pakette ya da çalışırken kullanılan üçüncü taraf bileşenler:

| Bileşen | Nerede | Lisans | Not |
|---|---|---|---|
| Poppins yazı tipi (Indian Type Foundry) | `themes/rafimda/assets/fonts/` | SIL Open Font License 1.1 | Lisans metni aynı klasörde `OFL.txt` |
| Ana kategori simgeleri, boş vitrindeki raf çizimi | `themes/rafimda/icons.php`, `themes/rafimda/sections/hero.php` | Rafımda'ya ait | Bu proje için çizildi; panelden kategori görseli ve slider yüklenince yerlerini alır |
| Rafımda logosu ("Açılan Kutu"), favicon ve uygulama simgeleri | `themes/rafimda/assets/img/logo*.svg`, `favicon*`, `icon-*.png`, `apple-touch-icon.png` | Rafımda'ya ait | Bu proje için çizildi (29 Aralık 2026); yazılar yola çevrildi, yazı tipi gerekmez |
| Tanıtım slider ve bannerları (12 görsel, masaüstü ve telefon) | `modules/storefront/data/promo/*.webp` | Rafımda'ya ait | Bu proje için SVG olarak çizildi (29 Aralık 2026), fotoğraf ya da stok görsel yok; yazılar Poppins (OFL 1.1). Ayrıntı: `docs/GORSEL-LISANSLARI.md` |
| DB-IP "IP to City Lite" verisi | Pakette yok; yönetici isterse Ziyaretçi analizi ekranından indirilir | CC BY 4.0 | Veri yüklüyken analiz ekranında "IP Geolocation by DB-IP" atfı gösterilir |

Pakette olmayan, yöneticinin bağladığı dış hizmetler (PayTR, iyzico, banka sanal POS, kargo firmaları, SMS firmaları, e-fatura entegratörleri)
her biri kendi sözleşmesiyle kullanılır; bunların API bilgileri `config/config.php` dışında, şifreli ayarlarda saklanır.

Geliştirme sırasında kullanılan araçlar (test çalıştırıcı, `tests/tools/` altındaki tarayıcı denetim betikleri, axe-core, Chrome for Testing)
pakete girmez ve sunucuda gerekmez.
