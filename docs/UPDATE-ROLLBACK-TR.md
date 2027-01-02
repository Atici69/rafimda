# Rafımda güncelleme ve geri alma (Natro / cPanel)

Yeni sürüm yine `rafimda-natro-ready.zip` olarak gelir. Veritabanı değişiklikleri mevcut veriye dokunmadan, ekleyerek uygulanır.

## Güncelleme

1. **Yedek alın**
   - Panel › Sistem › Yedekler › **Şimdi yedek al**, sonra yedeği bilgisayarınıza indirin.
   - cPanel › File Manager: site klasörünü sağ tıklayıp **Compress** deyin ve zip'i indirin (ya da cPanel › Backup).
2. **İsteğe bağlı bakım modu:** Sistem › Ayarlar › Mağaza › **Bakım modu** (yöneticiler siteyi görmeye devam eder).
3. **Dosyaları yükleyin:** yeni zip'i site klasörüne yükleyip **Extract** deyin, var olan dosyaların üzerine yazılsın.
   `config/config.php` ve `storage/` (yüklemeler, belgeler, yedekler, günlükler) pakette olmadığı için olduğu gibi kalır.
4. **Siteyi açın.** Paketteki sürüm veritabanındakinden farklıysa ilk istek önce veritabanının yedeğini `storage/backups` klasörüne alır,
   sonra güncellemeleri kendiliğinden uygular. Bu birkaç saniye sürer; o sırada gelen ziyaretçiler "Site güncelleniyor" sayfası görür
   ve sayfa kendiliğinden yenilenir. Cron önce çalışırsa güncellemeyi o yapar.
   Elle uygulamak isterseniz: Panel › Sistem › Modüller › **Veritabanı güncellemelerini uygula**.
   Sunucunun PHP önbelleği (OPcache) değişen dosyaların eski hâlini çalıştırmayı sürdürebilir (1 Ocak 2027'de canlıda görüldü:
   yeni dosyalar sunucudaydı ama yeni sayfalar 404 veriyordu). 2 Ocak 2027 ve sonraki paketler güncelleme sırasında bu önbelleği
   kendiliğinden yeniler; eski kod çalışırsa da bunu fark edip yeniler. Önbellek yenilemesi sunucuda kapalıysa ve yeni sürüm hâlâ
   görünmüyorsa cPanel › Select PHP Version'da PHP sürümünü bir kez değiştirip geri almak PHP'yi yeniden başlatır.
5. **Kontrol edin:** ana sayfa, bir ürün sayfası, sepet, yönetim ve satıcı paneli. Yeni sürümün çalıştığını yönetim panelinin üst
   çubuğundaki "Panelde ara" kutusundan ve Katalog menüsündeki "Ürün açıklaması şablonu" sayfasından anlayabilirsiniz. Sistem › Sistem durumu'nda kırmızı satır olmamalı.
   Sistem › Modüller sayfasında "kurulu" ve dosyadaki sürüm aynı görünmeli.
6. Bakım modunu kapatın.

Güncellemede yöneticinin yazdığı sayfa metinleri, ayarlar ve satıcı verileri değişmez. Yalnızca boş kalmış yasal sayfalar taslakla doldurulur
ve eksik sayfalar (ör. satıcı sözleşmesi) açılır.

## Geri alma

Güncellemeden sonra bir sorun olursa:

1. Bakım modunu açın.
2. **Dosyalar:** site klasöründe `config/` ve `storage/` dışındaki her şeyi silin, 1. adımda indirdiğiniz klasör zip'ini açın.
   `config/config.php` dosyasını ve `storage/` klasörünü yerinde bırakın (siparişlerden sonra yüklenen görseller ve belgeler oradadır).
3. **Veritabanı:** cPanel › phpMyAdmin › veritabanını seçin › **İçe Aktar** › güncellemeden önce alınan yedeği yükleyin:
   - kendiliğinden alınan: `storage/backups/db-TARİH-SAAT-xxxx.sql.gz` (güncellemenin yapıldığı dakikaya ait olan),
   - ya da 1. adımda panelden indirdiğiniz yedek.
   Yedek tabloları silip yeniden oluşturur; veritabanı yedeğin alındığı ana döner. Yedekten sonra gelen siparişler kaybolur, bu yüzden
   geri almadan önce o aradaki siparişleri panelden not edin.
4. Siteyi açıp kontrol edin, bakım modunu kapatın.

## Neler denendi

Güncelleme ve geri alma, temiz bir Apache + PHP 8.1 + MariaDB 10.11 sunucusunda, kapalı işlevler ve `open_basedir` kısıtı ile denendi:
eski sürüm kuruldu, satıcı, ürün, sipariş ve hakediş verisi oluşturuldu; yeni paket üstüne açıldı, ilk istek yedek alıp güncelledi, veri
korundu; sonra eski dosyalar ve kendiliğinden alınan yedekle geri dönüldü, site eski sürümde sorunsuz açıldı. Ayrıntı: `TEST-SONUCLARI.md`.
