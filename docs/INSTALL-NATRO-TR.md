# Rafımda kurulumu (Natro / cPanel)

Bu belge `rafimda-natro-ready.zip` paketini Natro'daki cPanel hostinge kurmak içindir. Sunucuda SSH, Composer ya da Node gerekmez.
Önce bir test alan adına (ör. `test.rafimda.com.tr`) kurup denemeniz, sorun yoksa asıl alan adına almanız önerilir.

## Kısa kontrol listesi

- [ ] PHP 8.1 veya üstü seçildi, eklentiler açık (1. adım)
- [ ] MySQL veritabanı ve kullanıcısı oluşturuldu (2. adım)
- [ ] Zip yüklendi ve açıldı, `.htaccess` dosyası yerinde (3. adım)
- [ ] Kurulum sihirbazı tamamlandı (4. adım)
- [ ] Cron eklendi (5. adım)
- [ ] SSL açık (6. adım)
- [ ] Panelde Sistem › Sistem durumu sayfasında kırmızı satır yok (7. adım)
- [ ] İlk ayarlar yapıldı ve bir deneme siparişi verildi (8. adım)

## 1. PHP ayarları (bir kez)

cPanel › **Select PHP Version** (ya da MultiPHP Manager):

- Sürüm: **8.1 veya üstü** (8.3 önerilir).
- Eklentiler: `pdo_mysql`, `mbstring`, `curl`, `gd`, `openssl`, `fileinfo`, `xmlreader`, `zip`, `exif`.
- **Options** sekmesi:
  - `memory_limit` = 256M
  - `upload_max_filesize` = 64M, `post_max_size` = 80M
  - `max_execution_time` = 120
  - `file_uploads` = On
  - `open_basedir` açıksa listede `/tmp` (ya da `upload_tmp_dir` değeri) bulunmalı; yoksa dosya yüklenemez. Sihirbaz bunu denetler.

## 2. Veritabanı

cPanel › **MySQL Databases**: yeni veritabanı (ör. `kullanici_rafimda`) ve kullanıcı oluşturun, güçlü bir şifre verin, kullanıcıya
veritabanında **ALL PRIVILEGES** yetkisi verin. MySQL 5.7+ ya da MariaDB 10.3+ gerekir.

## 3. Dosyaları yükleme

1. cPanel › **File Manager** › sitenin klasörü (ör. `test.rafimda.com.tr`).
2. `rafimda-natro-ready.zip` dosyasını yükleyin, sağ tıklayıp **Extract** deyin.
3. Aynı klasörde `index.php`, `.htaccess`, `core`, `modules`, `themes`, `storage` görünmeli. `.htaccess` görünmüyorsa sağ üstteki
   **Settings › Show Hidden Files** seçeneğini açın.
4. `storage` klasörü yazılabilir olmalı (755 genelde yeterli).
5. İsterseniz zip'in SHA-256 değerini `rafimda-natro-ready.zip.sha256` dosyasındakiyle karşılaştırın.

## 4. Kurulum sihirbazı

Tarayıcıda siteyi açın, sihirbaz kendiliğinden gelir:

- Sunucu gereksinimleri listesinde kırmızı satır olmamalı. Varsa satırdaki açıklamaya göre 1. adımı düzeltip sayfayı yenileyin.
- Site adresi: `https://test.rafimda.com.tr` (sonunda / olmadan)
- Veritabanı sunucusu (`localhost`), adı, kullanıcısı ve şifresi
- Yönetici adı, e-postası ve şifresi (en az 10 karakter; 12 ve üstü önerilir)

Sihirbaz `config/config.php` dosyasını yazar, tabloları ve kategori ağacını kurar, KVKK, çerez, iade, ödeme ve kargo, hakkımızda ve
satıcı sözleşmesi sayfalarını **taslak** metinlerle açar. Site **boş** gelir: örnek mağaza, ürün ya da sipariş yoktur; ürünleri satıcılar
kendi panelinden yükler. Panel adresi: `https://ALAN-ADI/yonetim`.

Test kurulumunda `config/config.php` içinde `'env' => 'production'` satırını `'env' => 'staging'` yapın; site arama motorlarına kapanır.
Canlıya alırken yeniden `production` yapın.

## 5. Cron

cPanel › **Cron Jobs** › her 5 dakikada bir:

```
*/5 * * * * /usr/local/bin/php /home/KULLANICI/KLASOR/cron.php >/dev/null 2>&1
```

`KULLANICI` ve `KLASOR` yerine File Manager'ın üstünde görünen yolu yazın. Cron; satıcı hakedişlerini, kargo takibini, e-postaları,
yedekleri, satıcı puanlarını ve komisyon faturalarını çalıştırır. Çalışmazsa panelin özet sayfası uyarır.

## 6. SSL

Cloudflare kullanıyorsanız: Cloudflare › SSL/TLS › **Full (strict)**; cPanel › SSL/TLS Status › **AutoSSL** açık.
Site adresi `https://` ile girildiyse http istekleri kendiliğinden https'e yönlenir.

## 7. Kurulum sonrası denetim

Panel › **Sistem › Sistem durumu**:

- Gereksinimlerin hepsi yeşil olmalı.
- "Sunucuda kapalı fonksiyonlar" satırında bir şey yazıyorsa yazılım onlarsız çalışır; yalnızca bilgi içindir.
- "Son cron" 5 dakika içinde dolmalı.

## 8. İlk ayarlar

Sırayla:

1. **Sistem › Ayarlar › Mağaza:** firma unvanı, adres, telefon, e-posta, MERSİS, vergi no, KEP. Yasal sayfalar bu bilgileri buradan alır.
2. **Vitrin › Sayfalar ve SSS:** KVKK, çerez, iade ve değişim, ödeme ve kargo, hakkımızda ve **satıcı sözleşmesi** taslaklarını hukuki
   danışmanınıza gösterip düzeltin, sayfanın başındaki "TASLAK" satırını silin. Satıcı sözleşmesini değiştirdiğinizde Ayarlar › Pazaryeri'deki
   sözleşme sürümünü de değiştirin.
3. **Sistem › Ayarlar › E-posta gönderimi:** Natro e-posta hesabınızın SMTP bilgileri (ör. `mail.rafimda.com.tr`, 587). Gönderim yöntemi **SMTP**.
4. **Ödeme:** Entegrasyonlar › PayTR ya da iyzico API bilgileri. Önce **test modunda** bir sipariş verip ödemeyi deneyin, sonra canlıya alın.
   Ödeme yöntemi girilmeden müşteri ödeme adımında "Şu an ödeme alınamıyor" uyarısı görür.
5. **Sistem › Ayarlar › Pazaryeri:** komisyon (varsayılan %10), hakediş bekleme süresi (15 gün), Rafımda anlaşmalı kargo firması ve
   **kargo anlaşma kodu**, paket başına kargo bedeli, davet ödülleri (davet edene %2 pay, davetliye 2 puan indirim, 12 ay).
   Kategori bazlı oranlar: **Pazaryeri › Komisyon oranları**.
6. **Kargo entegrasyonu:** Aras, Yurtiçi, PTT, MNG, DHL API bilgileri. API anlaşması yoksa satıcılar takip numarasını elle girer.
7. **Müşteri iletişimi › SMS firmaları:** Netgsm, İleti Merkezi, Mutlucell, JetSMS, Verimor. Anlaşmanız olanları açıp sıralayın, her birini
   **Deneme SMS'i gönder** ile kendi telefonunuza bir kez deneyin. Açık firma yokken satıcı giriş kodları e-postayla gider.
8. **Entegrasyonlar › E-fatura:** entegratör bilgileri ve fatura seri ön eki.
9. **Sistem › Ayarlar › Satış:** sipariş numarası ön eki (varsayılan `RFM`, ör. RFM100245).
10. **ETBİS:** ETBİS doğrulama kodunu Ayarlar'daki alana yapıştırın.
11. **Sistem › Yedekler:** otomatik yedek günde bir; ilk yedeği elle alıp indirin.
12. **Sistem › Kullanıcılar ve roller:** çalışanlara yalnızca gereken yetkileri verin.
13. **Pazaryeri › Satıcı aktarımları:** Süpürgeci mağazasının ürünleri (yalnızca robot ve dikey süpürgeler) buradan gelir. İlk aktarım
    cron'la kendiliğinden başlar; beklemeden almak için Süpürgeci satırındaki **Şimdi başlat**'a basın ve açılan sayfayı ürünler ve görseller
    bitene kadar açık tutun. Sonrasında cron her gün fiyat ve stoku günceller.

Satıcı başvuru adresi `https://ALAN-ADI/satici-ol`, satıcı paneli `https://ALAN-ADI/satici-paneli`. Ayrıntılar: [PAZARYERI.md](PAZARYERI.md).

## 9. Deneme siparişi (canlıya almadan önce)

1. Kendi adınıza `/satici-ol` adresinden satıcı başvurusu yapın, panelden onaylayın.
2. Satıcı panelinden bir ürün ekleyin, yönetimden onaylayın.
3. Başka bir tarayıcıda müşteri olarak ürünü sepete ekleyip ödeme kuruluşunun test kartıyla ödeyin.
4. Satıcı panelinde paketin geldiğini, kargo kodu oluşturulabildiğini, müşteriye ve satıcıya e-posta gittiğini kontrol edin.
5. Panelde siparişi teslim edildi yapın; satıcının cüzdanında komisyon düşülmüş hakedişin 15 gün sonrası için göründüğünü kontrol edin.

## Sorun giderme

| Belirti | Çözüm |
|---|---|
| Sihirbazda "Dosya yükleme" kırmızı | `file_uploads` açık mı; `open_basedir` listesinde `/tmp` var mı (1. adım) |
| Beyaz sayfa ya da 500 hatası | PHP sürümü ve eklentiler; `storage/logs` altındaki son günlük |
| Sayfalar 404 veriyor | `.htaccess` yüklenmemiş (gizli dosyaları gösterin) |
| "Site güncelleniyor" sayfası gitmiyor | 10 dakika içinde kendiliğinden geçer; geçmezse `storage/tmp/upgrade.lock` dosyasını silin |
| Panelde "cron çalışmadı" uyarısı | Cron komutundaki yol ve PHP yolu |
| Süpürgeci ürünleri gelmedi | Pazaryeri › Satıcı aktarımları'nda durum "Başlatılmadı" ise **Şimdi başlat**. Hata "web sayfası döndü… bot koruması" ise kaynak sitenin (supurgeci.com.tr) barındırma panelinde bot/reCAPTCHA korumasını `/feed/urunler.xml` için kapatın ya da Natro destekten Rafımda sunucusunun IP'sini izinli listeye ekletin |
| E-posta gitmiyor | SMTP bilgileri ve e-posta hesabının şifresi |
| Şifreli ayarlar okunamıyor | `config/config.php` içindeki `app.key` değişmiş; API bilgilerini yeniden girin |
