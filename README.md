# Rafımda Platform

rafimda.com.tr için yazılan, tamamen bize ait, başka bir e-ticaret yazılımına
bağımlı olmayan modüler, çok satıcılı pazaryeri platformu.

- **Kurulum (Natro / cPanel):** [docs/INSTALL-NATRO-TR.md](docs/INSTALL-NATRO-TR.md)
- **Güncelleme ve geri alma:** [docs/UPDATE-ROLLBACK-TR.md](docs/UPDATE-ROLLBACK-TR.md)
- **Test sonuçları:** [docs/TEST-SONUCLARI.md](docs/TEST-SONUCLARI.md)
- **Pazaryeri (satıcı, komisyon, hakediş, kargo):** [docs/PAZARYERI.md](docs/PAZARYERI.md)
- **Rafımda planı, kararlar ve yapılacaklar:** [docs/RAFIMDA-PLAN.md](docs/RAFIMDA-PLAN.md), iş listesi [docs/BACKLOG.md](docs/BACKLOG.md)
- **Mimari, modül geliştirme, olaylar ve REST API:** [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)
- **Ziyaretçi analizi:** [docs/ZIYARETCI-ANALIZI.md](docs/ZIYARETCI-ANALIZI.md)
- **Üçüncü taraf lisansları:** [docs/NOTICE.md](docs/NOTICE.md)

## Gereksinimler

PHP 8.1+ (pdo_mysql, mbstring, curl, gd, openssl, fileinfo, xmlreader, zip), MySQL 5.7+ / MariaDB 10.3+,
Apache `mod_rewrite` (LiteSpeed uyumlu). Composer, Node veya derleme adımı gerekmez; Natro paylaşımlı
hostingde doğrudan çalışır.

## Dağıtım paketi

```
php bin/build-release.php    # dist/rafimda-natro-ready.zip ve .sha256
```

Pakete git'te kayıtlı dosyalar girer; testler, mobil uygulama kaynağı ve geliştirici belgeleri girmez.
Kurulum, güncelleme ve test sonuçları belgeleri paketin kök klasörüne konur, sürüm bilgisi `VERSION.json` içindedir.
Yeni paket mevcut kurulumun üstüne açılınca ilk istek yedek alıp veritabanını kendiliğinden günceller.

## Testler

```
php tests/run.php
SP_TEST_MYSQL="localhost;test_db;kullanici;sifre" php tests/run.php   # MySQL/MariaDB ile
```

Tarayıcı denetimleri (ekran genişlikleri, erişilebilirlik): `tests/tools/`.

## Klasörler

```
core/        çekirdek: yönlendirme, veritabanı, migration, modül sistemi, olaylar, kuyruk, API, görünüm, kurulum
modules/     bağımsız modüller (her biri module.json + src/ + migrations/ + views/ + assets/)
themes/      vitrin temaları (modül şablonlarını geçersiz kılabilir)
database/    çekirdek migration'ları
storage/     günlükler, önbellek, yüklemeler, özel belgeler (web'den erişilemez, uploads hariç)
bin/         komut satırı aracı ve paket oluşturucu
tests/       otomatik testler
```
