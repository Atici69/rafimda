# Güncelleme

Yeni sürüm bir zip dosyası (ya da GitHub'daki `develop`/`main` dalı) olarak gelir. Veritabanı değişiklikleri migration'larla, mevcut veriye dokunmadan uygulanır.

## Adımlar

1. **Yedek alın.**
   - Panel › Sistem › Yedekler › **Şimdi yedek al**, sonra yedeği indirin.
   - cPanel › File Manager: site klasörünü sıkıştırıp indirin (ya da cPanel › Backup).
2. **Bakım:** büyük güncellemelerde panelde Sistem › Ayarlar › **Bakım modu**'nu açın (yöneticiler siteyi görmeye devam eder).
3. **Dosyaları yükleyin:** zip'i site klasörüne açın, var olan dosyaların üzerine yazın.
   Şunlara dokunmayın: `config/config.php`, `storage/` (yüklemeler, yedekler, günlükler).
4. **Veritabanını güncelleyin:** Panel › Sistem › Modüller › **Veritabanı güncellemelerini uygula**
   (SSH varsa: `php bin/console upgrade`).
5. **Kontrol edin:** ana sayfa, bir ürün sayfası, sepet, panel. Sistem › Sistem durumu sayfasında hata olmamalı.
6. Bakım modunu kapatın.

## Satıcı katmanı (pazaryeri) güncellemesi

Bu güncelleme yeni bir modül (`modules/vendor`) ekler ve `products` ile `order_items` tablolarına sütun ekler.
4. adımdaki **Veritabanı güncellemelerini uygula** modülü kendiliğinden kurar: Rafımda'nın kendi mağazası açılır ve var olan
bütün ürünler bu mağazaya bağlanır. Sonra Sistem › Ayarlar › Pazaryeri bölümünü doldurun ([PAZARYERI.md](PAZARYERI.md)).

Katalog 1.1 ve satıcı modülü 1.1 kategori özelliklerini, şikâyetleri, kargoya veriliş süresini, desi tablosunu, satıcı girişinde doğrulama
kodunu, IBAN değişikliği taleplerini ve günlük mutabakatı ekler; aynı düğme yeni tabloları kurar ve "Sıralama kuralları" sayfasını açar.
Satıcı girişinde doğrulama kodu varsayılan olarak açıktır: kod SMS firması bağlanana kadar satıcının e-posta adresine gider.

## Geri dönüş

Bir sorun olursa:

1. Site klasörünü indirdiğiniz yedekle değiştirin (`config/config.php` ve `storage/` dahil).
2. phpMyAdmin › veritabanını seçin › **İçe Aktar** › paneldeki yedek dosyasını (`db-....sql.gz`) yükleyin.
   Yedek tabloları silip yeniden oluşturduğu için veritabanı yedeğin alındığı ana döner.

## Yeni modül ekleme

Modül klasörünü `modules/` altına yükleyin, Panel › Sistem › Modüller'den **Kur** deyin. Kapatmak veriyi silmez; **Kaldır** modülün tablolarını siler.

## Sürüm bilgisi

Her modülün sürümü `module.json` içindedir; Sistem › Modüller sayfası kurulu ve dosyadaki sürümü yan yana gösterir.
Değişikliklerin listesi GitHub'daki commit geçmişindedir.
