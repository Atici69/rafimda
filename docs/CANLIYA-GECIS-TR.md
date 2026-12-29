# Rafımda canlıya geçiş kontrol listesi

Siteyi müşteriye ve satıcıya açmadan önce sırayla işaretleyin. Kurulum adımları [INSTALL-NATRO-TR.md](INSTALL-NATRO-TR.md),
güncelleme ve geri dönüş [UPDATE-ROLLBACK-TR.md](UPDATE-ROLLBACK-TR.md) belgesindedir.

## 1. Hazırlık süresince

- [ ] Site hazır olana kadar **Sistem › Ayarlar › Görünüm › Bakım modu** açık (ziyaretçi bakım sayfası görür, yönetici siteyi görür).
- [ ] `config/config.php` içinde `'env' => 'staging'`: site arama motorlarına kapalı.
- [ ] Panelde **Sistem › Sistem durumu** sayfasında kırmızı satır yok, "Son cron" 5 dakikadan eski değil.

## 2. Hesaplar ve anahtarlar (sizin sağlamanız gerekenler)

- [ ] Ödeme: PayTR ya da iyzico üye işyeri hesabı ve API bilgileri. Önce test modunda deneme ödemesi.
- [ ] Kargo: anlaşmalı kargo firması, **kargo anlaşma kodu**, paket başına kargo bedeli; varsa firmanın API bilgileri.
- [ ] SMS: Netgsm, İleti Merkezi, Mutlucell, JetSMS ya da Verimor hesabı ve onaylı başlık. Her birini "Deneme SMS'i gönder" ile bir kez deneyin.
- [ ] E-posta: Natro e-posta hesabının SMTP bilgileri; panelden deneme e-postası.
- [ ] E-fatura / e-arşiv: entegratör hesabı ve API bilgileri.
- [ ] ETBİS kaydı ve doğrulama kodu.
- [ ] Ticari ileti (İYS) kaydı: kampanya e-postası ve SMS göndermeden önce.

## 3. Yasal metinler

- [ ] KVKK aydınlatma metni, çerez politikası, iade ve değişim, ödeme ve kargo, hakkımızda, mesafeli satış ve ön bilgilendirme,
      **satıcı sözleşmesi** avukata gösterildi; sayfaların başındaki "TASLAK" satırı silindi.
- [ ] Satıcı sözleşmesi değiştiyse Ayarlar › Pazaryeri'deki sözleşme sürümü yükseltildi.
- [ ] Firma bilgileri (unvan, adres, MERSİS, vergi no, KEP, telefon, e-posta) Ayarlar › Mağaza'da tam; altbilgide ve sözleşmelerde görünüyor.

## 4. Pazaryeri ayarları

- [ ] Komisyon oranları (varsayılan %10, kategori bazlı oranlar Pazaryeri › Komisyon oranları).
- [ ] Hakediş bekleme süresi 15 gün, kargo bedelinin satıcı bakiyesinden düşmesi açık.
- [ ] Davet programı oranları (davet edene %2, davetliye 2 puan indirim, 12 ay) doğru.
- [ ] Ana sayfa bölümleri (Vitrin › Ana sayfa ve slider): hazır gelen tanıtım sliderları (Satıcı ol, Davet et, Güvenli alışveriş vb.) istenen gibi; istemediğiniz kapatıldı ya da kendi görselinizle değiştirildi.
- [ ] Pazaryeri › Vitrin ve sponsorluk: ana sayfa ve kategori paket fiyatları onaylandı (varsayılan 15/20/30 gün: ana sayfa 7.500/10.000/14.000 TL, kategori 2.500/3.250/4.500 TL); gerekiyorsa kategori çarpanları girildi.
- [ ] Ayarlar › Pazaryeri: vitrin için havale bilgisi (banka, IBAN) yazıldı; aynı anda gösterilen mağaza sınırı ve 6 kartta 1 karıştırma ayarı istenen gibi.
- [ ] Kategori görselleri ya da simgeleri kontrol edildi.
- [ ] Süpürgeci mağazası (Pazaryeri › Satıcılar › Süpürgeci): unvan, vergi dairesi ve numarası, IBAN, iletişim bilgileri dolduruldu. Bunlar dolmadan Süpürgeci'ye hakediş ödenmez.
- [ ] Süpürgeci aktarımı (Pazaryeri › Ürün aktarımları): cron çalıştıktan sonra ilk aktarım "tamamlandı" görünüyor; gelen robot ve dikey süpürge sayısı ve atlanan yedek parça sayısı sonuç sayfasında.
- [ ] Buybox kuralı (Ayarlar › Pazaryeri): "Fiyat, satıcı puanı ve kargo hızı birlikte" ya da "Yalnızca en düşük fiyat".
- [ ] Rafi alışveriş asistanı açık mı kapalı mı (Ayarlar › Vitrin).

## 5. Uçtan uca deneme (gerçek hesaplarla, test modunda)

- [ ] Kendi adınıza satıcı başvurusu, yönetimden onay, satıcı girişinde doğrulama kodu geldi.
- [ ] Satıcı panelinden ürün eklendi, yönetimden onaylandı, vitrinde ve aramada göründü.
- [ ] Müşteri hesabıyla sepet, ödeme (test kartı), sipariş e-postası.
- [ ] Satıcı panelinde paket, kargo kodu ve takip numarası; müşteriye kargo bildirimi.
- [ ] Teslim sonrası satıcı cüzdanında komisyon düşülmüş hakediş 15 gün sonrasına yazıldı.
- [ ] İptal ve iade denemesi: para iadesi ödeme kuruluşunda göründü, hakediş geri alındı.

## 6. Açılış günü

- [ ] Panelden elle yedek alındı ve indirildi (Sistem › Yedekler).
- [ ] `'env' => 'production'` yapıldı; `/robots.txt` arama motorlarına açık.
- [ ] Bakım modu kapatıldı.
- [ ] Google Search Console'a site ve `/sitemap.xml` eklendi.
- [ ] Ödeme kuruluşu canlı moda alındı; küçük tutarlı gerçek bir sipariş verilip iade edildi.
- [ ] Yönetici ve personel hesaplarının şifreleri güçlü; gereksiz yetkiler kaldırıldı.

## 7. İlk hafta

- [ ] Her gün: Sistem durumu, hata günlüğü, son cron, bekleyen satıcı başvuruları ve ürün onayları.
- [ ] Vitrin › Arama terimleri: sonuç vermeyen aramalar satıcılara hangi ürünlerin arandığını gösterir.
- [ ] Günlük mutabakat ekranında tahsilat ve hakediş farkı yok.
