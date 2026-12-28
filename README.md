# Rafımda Platform

rafimda.com.tr için yazılan, tamamen bize ait, başka bir e-ticaret yazılımına
bağımlı olmayan modüler pazaryeri platformu.

- **Rafımda planı, kararlar ve yapılacaklar:** [docs/RAFIMDA-PLAN.md](docs/RAFIMDA-PLAN.md)
- **Mimari, modül geliştirme, olaylar ve REST API:** [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)
- **Kurulum (Natro / cPanel):** [docs/KURULUM.md](docs/KURULUM.md)
- **Güncelleme ve geri dönüş:** [docs/GUNCELLEME.md](docs/GUNCELLEME.md)
- **Ziyaretçi analizi (kaynak, il, cihaz, ürün, sepet, favori):** [docs/ZIYARETCI-ANALIZI.md](docs/ZIYARETCI-ANALIZI.md)

## Gereksinimler

PHP 8.1+ (pdo_mysql, mbstring, curl, gd, openssl, xmlreader, zip), MySQL 5.7+ / MariaDB 10.3+,
Apache `mod_rewrite`. Composer, Node veya derleme adımı gerekmez; Natro paylaşımlı
hostingde doğrudan çalışır.

## Kurulum (Natro / cPanel)

1. cPanel › MySQL Veritabanları: boş veritabanı + kullanıcı oluşturun, tüm yetkileri verin.
2. Dosyaları sitenin klasörüne yükleyin (test için önce `yeni.rafimda.com.tr` gibi bir alt alan adı).
3. Tarayıcıda siteyi açın; kurulum sihirbazı veritabanı ve yönetici bilgilerini ister.
4. cPanel › Cron Jobs: `*/5 * * * * php /home/KULLANICI/KLASOR/cron.php >/dev/null 2>&1`
5. Panel: `https://ALAN-ADI/yonetim`

## Güncelleme

Yeni dosyaları yükledikten sonra panelde **Modüller › Veritabanı güncellemelerini uygula**
veya SSH ile `php bin/console upgrade`. Güncellemeden önce yedek alın.

## Testler

```
php tests/run.php
SP_TEST_MYSQL="localhost;test_db;kullanici;sifre" php tests/run.php   # MySQL/MariaDB ile
```

## Klasörler

```
core/        çekirdek: yönlendirme, veritabanı, migration, modül sistemi, olaylar, kuyruk, API, görünüm
modules/     bağımsız modüller (her biri module.json + src/ + migrations/ + views/ + assets/)
themes/      vitrin temaları (modül şablonlarını geçersiz kılabilir)
database/    çekirdek migration'ları
storage/     günlükler, önbellek, yüklemeler (web'den erişilemez, uploads hariç)
bin/console  komut satırı aracı
tests/       otomatik testler
```
