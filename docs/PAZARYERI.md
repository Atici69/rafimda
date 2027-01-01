# Pazaryeri: satıcı katmanı

Rafımda çok satıcılı bir pazaryeridir. Bu belge `modules/vendor` modülünün ne yaptığını ve nasıl ayarlandığını anlatır.

## Verilen kararlar (Yakup, 28 Aralık 2026)

- Müşterinin ödemesini **Rafımda tahsil eder**, satıcıya hakedişini kendisi öder.
- Aynı ürünü satan her satıcının **kendi ürün sayfası** vardır; ürün sayfasında aynı barkodlu ürün için
  **"Tüm satıcılar"** tablosu çıkar: aynı barkodlu ürünler tek sayfada birleşir, listede yalnızca öne çıkan teklif (Buybox) görünür. Kural Ayarlar › Pazaryeri'nde; satıcı var olan ürüne Ürünlerim › Var olan ürüne teklif ver ekranından barkodla teklif ekler.
- Komisyon **kategoriye göre**, varsayılan **%10**; yönetimden değiştirilir, ürüne özel oran verilebilir.
  Kargo ücretine varsayılan olarak komisyon uygulanmaz (ayar).
- Bütün satıcılar **Rafımda'nın kargo anlaşma kodu** ile gönderir; kargo bedeli satıcının bakiyesinden düşülür.
- Satıcının parası **teslimden 15 gün sonra** ödenebilir olur.
- Satıcılar **şirketler ve şahıs şirketleri**; her başvuru yönetici tarafından **elle onaylanır**.
- Mağaza açmak ücretsiz, abonelik ya da paket yok.
- **Davet sistemi:** davet eden satıcı, davet ettiği satıcının ilk 12 ayındaki her satışının **%2**'sini alır
  (Rafımda'nın komisyonundan); davetle gelen satıcının komisyonu ilk 12 ay **2 puan** indirimlidir (%10 → %8).
  İkisi de ayardır.

## Akış

1. **Başvuru** (`/satici-ol`): mağaza adı, şirket türü, ünvan, vergi dairesi ve numarası, MERSİS/KEP (varsa), yetkili, adres,
   IBAN (TR + 24 hane, doğrulanır), belgeler (vergi levhası ve imza sirküleri zorunlu; sicil gazetesi, kimlik isteğe bağlı; PDF/JPG/PNG,
   en fazla 5 MB), panel e-postası ve şifresi, davet kodu (varsa), satıcı sözleşmesi ve aydınlatma metni onayı.
   Sözleşme sürümü, onay zamanı ve IP kaydedilir. Belgeler web'den erişilemeyen `storage/private/vendor-docs` altında, rastgele adla durur.
2. **Yönetici incelemesi** (Pazaryeri › Satıcılar): belgeleri açar, **onaylar** ya da **sebep yazarak reddeder**. Açık mağaza
   sebep yazılarak **askıya alınır** (ürünleri vitrinden kalkar, açılınca geri döner). Satıcıya her adımda e-posta gider.
   Ünvan, vergi ve IBAN bilgisini yalnızca yönetim değiştirir.
3. **Satıcı paneli** (`/satici-paneli`): yönetim panelinden ayrı giriş, şifre yenileme. Bölümler: Özet, Ürünler, Siparişler, Finans,
   Mağaza bilgileri, Davet et, kazan, Personel. Roller: mağaza sahibi, yönetici, ürün sorumlusu, sipariş ve kargo, muhasebe.
4. **Ürünler:** her ürün bir satıcıya aittir. Yönetimden ya da XML/Excel aktarımıyla eklenen ürünler Rafımda'nın kendi mağazasına
   bağlanır. Satıcının eklediği ürün, ayar açıksa (varsayılan) **Pazaryeri › Ürün onayı** ekranında bekler;
   onaylanınca yayına girer, reddedilirse sebep satıcı panelinde görünür ve satıcı düzeltip yeniden gönderir.
5. **Mağaza sayfası** (`/magaza/{adres}`): satıcının ürünleri, şehri, puan ortalaması ve tanıtımı.
6. **Sepet ve kargo:** müşteri tek sepetle öder. Her satıcının ürünleri ayrı paket olur; kargo ücreti ve ücretsiz kargo sınırı paket
   başına hesaplanır (Rafımda'nın genel ücreti ve sınırı; satıcı kendi ücretsiz kargo sınırını girebilir). Sepette paketler listelenir.
7. **Sipariş bölme:** sipariş oluşunca satıcı başına **alt sipariş (paket)** açılır: `RFM100245-1`, `-2`… Ödeme alınınca paketler
   "hazırlanacak" olur ve satıcılara e-posta gider. Satıcı takip numarasıyla **kargoya verir**, sonra **teslim edildi** işaretlenir.
   Bütün paketler kargodaysa ana sipariş "kargoya verildi", hepsi teslim edildiyse "teslim edildi" olur. Tek paket kargoya
   verilince müşteriye ayrıca bilgi gider. Satıcı, kargoya vermeden önce paketi sebep yazarak iptal edebilir: stok geri eklenir ve
   müşteriye yapılacak iade tutarı siparişe not düşülür (iadeyi ödeme kuruluşu panelinden yönetim yapar).
   Yönetim ana siparişi iptal ederse ya da iade ederse paketler de iptal/iade olur. Yönetim, sipariş ekranındaki **Satıcı paketleri**
   bölümünden paket durumunu, takip numarasını ve kargo bedelini değiştirebilir.
8. **Komisyon:** satır tutarı (KDV dahil) × oran. Oran sırası: ürüne özel oran → en yakın kategori oranı (alt kategoriden ana kategoriye)
   → varsayılan oran. Davetle gelen satıcıya süre içinde puan indirimi uygulanır. Rafımda'nın kendi mağazasından komisyon alınmaz.
   Oran sipariş anında satıra yazılır; sonradan oran değişse de eski siparişler değişmez.
9. **Cüzdan (hakediş defteri):** kayıtlar yalnızca eklenir, değiştirilmez ve silinmez. Paket teslim edilince satış (+),
   müşterinin ödediği kargo (+), komisyon (−) ve Rafımda kargo bedeli (−) yazılır; bunlar teslimden 15 gün sonra **ödenebilir** olur.
   Teslimden sonra iade: satış ve komisyon ters kayıtla hemen düşer, kargo bedeli satıcıda kalır. Tek ürün iadesi (İade ve değişim
   ekranında "iade edildi") yalnızca o ürünün tutarını düşer.
10. **Ödeme** (Pazaryeri › Hakediş ve ödemeler): ödenebilir bakiyesi olan satıcılar, bankaya toplu ödeme için **CSV** listesi.
    Havaleyi bankadan yaptıktan sonra dekont numarasıyla **Ödendi olarak kaydet**; bakiye düşer, satıcıya e-posta gider.
    Ceza ya da telafi için **düzeltme kaydı** eklenebilir. Ekranın başındaki **Mutabakat** tablosu tahsil edilen tutarı,
    satıcılara borcu, ödenenleri, komisyon gelirini ve davet paylarını yan yana gösterir.
11. **Davet** (Pazaryeri › Satıcı davetleri ve satıcı panelindeki Davet et, kazan): her satıcının ve Rafımda'nın kendi bağlantısı
    (`/satici-ol?davet=KOD`) ve kodu vardır. Davet payı paket teslim edilince aynı 15 günlük bekleme ile yazılır, iade olursa geri alınır.
    Toplu e-posta ya da SMS gönderimi yoktur (İYS ve ticari ileti kuralları).

## Ayarlar (Sistem › Ayarlar › Pazaryeri)

| Ayar | Varsayılan |
|---|---|
| Varsayılan komisyon oranı | %10 |
| Kargo ücretine de komisyon | kapalı |
| Hakediş bekleme süresi | 15 gün |
| Satıcı ürünleri onaylansın | açık |
| Rafımda anlaşmalı kargo firması (kod) | boş (ör. `aras`) |
| Rafımda kargo anlaşma kodu | boş |
| Paket başına sabit kargo bedeli (desi tablosu boşsa) | 0 |
| Satıcı girişinde doğrulama kodu | açık |
| Kargo süresi en az / en çok (tahmini teslim için) | 1 / 3 iş günü |
| Satıcının şikâyete yanıt süresi | 3 iş günü |
| Davetliye komisyon indirimi / süresi | 2 puan / 365 gün |
| Davet edene satış payı / süresi | %2 / 365 gün |
| Satıcı sözleşmesi sürümü | 1 |

## Uyum ve güvenlik (28 Aralık 2026)

- **Satıcı kimliği:** ürün sayfasında "Satıcı bilgileri" ve mağaza sayfasının üstünde ünvan, vergi no, MERSİS, KEP, adres görünür.
- **Şikâyet ve hak ihlali:** her ürün sayfasında "Şikâyet et" formu (sahte ürün, fikri mülkiyet, yanıltıcı içerik, yasaklı ürün, fiyat, diğer; belge eklenebilir).
  Yönetim Pazaryeri › Şikâyetler'de inceler, satıcıya iletir (yanıt süresi iş günü olarak), satıcı panelinden yanıt verir, yönetim gerekçeli karar verir ve
  gerekirse ürünü yayından kaldırır; şikâyet edene ve satıcıya e-posta gider.
- **Sıralama kuralları:** kurulumda ve güncellemede "Sıralama kuralları" sayfası (adres `siralama-kurallari`) açılır, alt menüde Yardım grubunda görünür.
- **Kargoya veriliş süresi ve tahmini teslim:** satıcı mağaza ayarında varsayılan süreyi, ürün formunda ürüne özel süreyi girer. Ürün sayfası
  15:00'dan sonraki siparişi ertesi günden sayıp hafta sonunu atlayarak tahmini teslim aralığını gösterir. Her pakete "son kargo tarihi" yazılır;
  geçen paketler panelde gecikmiş görünür.
- **Desi tablosu:** Pazaryeri › Kargo desi tablosu. Paket desisi = ürün desisi × adet; satıcıdan düşülen kargo bedeli tablodan bulunur.
  Tablo boşsa paket başına sabit bedel kullanılır.
- **Satıcı girişinde doğrulama kodu:** şifreden sonra 6 haneli kod (10 dakika, 5 deneme). Müşteri iletişimi › SMS firmaları'nda açık bir firma
  varsa kod mağaza sahibinin başvurudaki telefonuna ya da personelin telefonuna SMS ile gider; yoksa ya da SMS gidemezse e-postayla gider.
- **IBAN değişikliği:** satıcı Finans sayfasından belgeyle talep eder; kayıtlı e-posta adresine uyarı, yönetime bildirim gider. Yönetici satıcı
  sayfasında belgeyi açıp onaylar ya da gerekçeyle reddeder. Onaylanana kadar ödemeler eski hesaba yapılır.
- **Günlük mutabakat:** Pazaryeri › Günlük mutabakat. Yönetici ödeme kuruluşunun yatırdığı tutarı ve kesintisini gün gün girer; ekran son 30 günde
  tahsilatla farkı, satıcılara doğan hakedişi ve yapılan ödemeleri gösterir.

## Satıcı ürün araçları (28 Aralık 2026)

- **Varyant:** satıcı ürün formunda en çok iki seçenek (ör. Renk, Beden) yazıp "Varyantları oluştur"a basar; her varyantın barkodu, fiyatı ve stoğu
  ayrı girilir. Seçenek adı kategorinin varyant özelliğiyle aynıysa değerler o özelliğin listesinden olmalı ve liste filtresine yazılır.
- **Düzenlemede yeniden onay:** onaylı ürünün adı, açıklaması, kategorisi, markası, barkodu, özellikleri ya da görseli değişince düzenleme
  onay kuyruğuna düşer ("Düzenleme, yayında"); ürün bu sırada satışta kalır. Fiyat ve stok onaya gitmez. Ayar: `vendor.reapprove_on_edit`.
- **Arşiv ve silme:** satıcı ürünü arşive alır (satıştan kalkar); hiç satılmamış ürünü silebilir.
- **Ürün güvenliği:** menşei, üretici, ithalatçı ve uyarılar ürün sayfasında "Ürün güvenliği bilgileri" altında görünür.
- **Tatil modu:** Mağaza bilgileri'nde en çok 60 gün; ürünler satıştan kalkar, mağaza sayfasında not görünür, süre bitince ürünler kendiliğinden döner.
- **Toplu işlemler:** kategoriye özel Excel şablonu (özellikler sütun olarak gelir), aynı "Model kodu" satırları tek ürünün varyantları olur,
  aynı model kodu ya da stok koduyla yeniden yükleme günceller; satır satır sonuç raporu. Fiyat-stok listesini indirip güncelleme.
- **Komisyon:** satıcı her ürününün komisyon oranını ürün listesinde ve formunda görür.

## İptal, iade ve para iadesi (28 Aralık 2026)

- **Para iadesi:** iyzico ve PayTR ile ödenen siparişte iade ödeme kuruluşunun API'siyle kendiliğinden yapılır (iyzico: ödeme kalemlerine dağıtarak,
  PayTR: imzalı iade isteği). Kapıda ödeme, havale ya da reddedilen iade **Satış › Para iadeleri**'nde "Yapılacak" olarak durur; yönetim yapıp
  işaretler, müşteriye e-posta gider. Her iade bir kez yapılır, toplam iade ödenen tutarı geçmez.
- **Müşteri iptali:** sipariş sayfasında kargoya verilmemiş ürünler sebep seçilerek iptal edilir; satıcıya e-posta gider.
- **Satıcı iptali:** paketin tamamı ya da bazı ürünleri (stok yok, fiyat hatası…); müşteriye bildirilir.
- **Kısmi iptalde** paket tutarı ve komisyon yeniden hesaplanır, stok geri eklenir, kalemin (indirim payı düşülmüş) tutarı iade edilir.
- **İade talebi:** müşteri en çok 3 fotoğraf ekleyebilir; "iade edilemez" işaretli kategorilerde (hijyen, kişiye özel) kusurlu ya da yanlış ürün
  dışında iade alınmaz (Katalog › Kategoriler'de işaret; alt kategorilere geçer).
- **Satıcı iade ekranı (Satıcı paneli › İadeler):** onay (müşteriye iade adresi ve Rafımda kargo kodu gider), sebepli ret, "ürün ulaştı", "iadeyi
  tamamla" (müşteriye para iadesi ve hakedişten düşüm). Satıcı 48 saatte (ayar) yanıt vermezse talep kendiliğinden onaylanır.

## Satıcıya sor, satıcı değerlendirmesi, mağaza takibi, satıcı puanı (28 Aralık 2026)

- **Satıcıya sor:** ürün sorusu ürünün satıcısına düşer ve satıcıya e-posta gider (Rafımda'nın kendi ürününde yönetime). Satıcı **Satıcı paneli ›
  Müşteri soruları**'ndan cevaplar; cevap ürün sayfasında satıcının adıyla yayınlanır, soran müşteriye e-posta gider. Cevapta telefon, e-posta ve
  internet adresi engellenir. Yönetim bütün soruları **Ürün soruları** ekranında görmeye ve gizlemeye devam eder.
- **Satıcı değerlendirmesi:** müşteri sipariş sayfasından teslim edilen her paketi bir kez 1-5 puanla değerlendirir. Yorumlu değerlendirme
  **Pazaryeri › Satıcı değerlendirmeleri**'nde onaydan sonra yayınlanır (ayar), yorumsuz puan hemen sayılır. Satıcı bir kez cevap yazabilir.
  Mağaza sayfasında müşteri adı "Ayşe Y." biçiminde görünür.
- **Mağaza takibi:** üye müşteri mağaza sayfasından takip eder; takipçi sayısı mağaza sayfasında ve satıcı panelinde, takip edilen mağazalar
  Hesabım sayfasında görünür. Takipçiye yeni ürün bildirimi ve takipçiye özel kupon henüz yok.
- **Satıcı puanı (0-10):** son 90 günden her gün hesaplanır: zamanında kargo %35, satıcı iptali %25 (%10 ve üstü bu kalemde 0), 24 saatte
  soru cevaplama %15, müşteri puanı %25. 5 paketten azsa "Yeni satıcı". Kurallar "Sıralama kuralları" sayfasında yazılı; puan şimdilik
  sıralamayı değiştirmez. Satıcı kendi puanının dökümünü **Değerlendirmeler ve puan** sayfasında görür.

## Finans ve faturalar (28 Aralık 2026)

- **Hesap ekstresi:** satıcı paneli › Finans › Hesap ekstresi; tarih aralığı, açılış ve kapanış bakiyesi, her hareketin ardından bakiye, Excel.
  Yönetim aynı ekstreyi Hakediş › satıcı sayfasından açar.
- **Ödeme takvimi:** ödeme günleri ayardan (varsayılan pazartesi ve perşembe). Satıcı ödenebilir bakiyenin ve bekleme süresindeki tutarların
  hangi ödeme gününe düştüğünü görür. Ödemenin kendisi yine yönetimce yapılır (Hakediş ve ödemeler).
- **Müşteri faturası:** pazaryerinde ürünün faturasını satıcı keser. Satıcı paketine PDF ya da e-arşiv bağlantısı ekler; müşteri sipariş sayfasından
  indirir. Faturası eksik paketler satıcının sipariş listesinde ve **Pazaryeri › Komisyon faturaları** ekranında, 3 günü geçenler yönetim özetinde.
  Rafımda'nın e-fatura modülü artık yalnızca Rafımda'nın kendi sattığı ürünlerin (ve kendi paketinin kargosunun) faturasını keser.
- **Komisyon faturası:** her ayın ilk günü önceki ayın komisyonu (iadede geri verilen düşülür) ve Rafımda kargo bedeli için satıcı başına fatura
  hazırlanır. E-fatura entegratörü açıksa kendiliğinden kesilir ve satıcıya gider; değilse ekranda bekler, muhasebeden kesilip numarasıyla
  "Kesildi" işaretlenir. Satıcı Finans › Faturalarım'dan indirir. Tutarlar KDV dahil kabul edilir (komisyonun üstüne ayrıca KDV eklenmez).

## Destek ve duyurular (28 Aralık 2026, `modules/support`)

- **Müşteri:** /destek formu (üye olmadan da), sipariş sayfasından siparişe bağlı açılır; en çok 3 ekran görüntüsü ya da PDF. Üye olmayan
  müşteri talebi e-postasındaki gizli bağlantıdan takip eder; üye Hesabım › Destek taleplerim'den görür.
- **Satıcı:** Satıcı paneli › Destek'ten Rafımda'ya talep açar.
- **Ekip:** Müşteri iletişimi › Destek talepleri: açık, süresi geçen, yanıtlanan, kapanan, bana atanan; öncelik, iç not (müşteri görmez), yanıtta
  müşteriye e-posta. İlk yanıt hedefi ayardan (varsayılan 24 saat).
- **Duyurular:** Pazaryeri › Satıcı duyuruları; satıcı panelinde okunmamış duyuru uyarısı, isteğe bağlı bütün onaylı satıcılara e-posta.

## Uyum ve denetim (28 Aralık 2026)

- **Karar kayıtları** (Pazaryeri › Karar kayıtları): satıcı onayı, reddi, askısı, kalıcı kapatma, ürün onayı ve reddi, şikâyet kararı, IBAN değişikliği, ödeme bekletme, belge kısıtı ve marka yetkisi kararları kim, ne zaman, neden bilgisiyle yazılır. Kayıtlar silinmez ve değiştirilmez; süzülür ve CSV olarak indirilir. Satıcı sayfasında da son 50 karar görünür.
- **Yasaklı kelimeler** (Ayarlar › Pazaryeri): satıcı ürün adında ya da açıklamasında geçen kelime ürünün kaydını durdurur (panel ve Excel ile toplu yükleme). Yalnızca tam kelime eşleşir; büyük/küçük harf ve Türkçe karakter farkı gözetilmez. Onay listesinde de uyarı rozeti çıkar.
- **Kalıcı kapatma**: satıcı sayfasında "Kalıcı kapat", sebep ve KAPAT onayı ister. Ürünler yayından kalkar, ödemeler bekletilir, satıcıya e-posta gider. Kapatılan mağaza yeniden onaylanamaz; aynı vergi numarasıyla yeni başvuru yapılamaz.
- **Ödeme bekletme**: şüpheli satıcının hakedişi ödeme listesine girmez ve elle ödeme de reddedilir. Bakiye korunur; satıcı panelinde uyarı görünür.
- **Belge süresi**: yönetici her belgeye geçerlilik tarihi girer. Süresi 30 gün içinde dolacak belge için satıcıya bir kez e-posta gider; süresi geçince satıcı yeni ürün açamaz (mevcut ürünler satışta kalır). Satıcı Belgeler ve markalar sayfasından güncel belgeyi yükleyince kısıt kalkar ve yöneticiye haber gider.
- **Marka yetkisi**: korumalı markada yalnızca yetkisi onaylanan satıcı ürün ekler ya da düzenler. Satıcı marka sahibi ya da yetkili satıcı olarak belge yükler; yönetici Pazaryeri › Marka yetkileri ekranında onaylar ya da sebep yazarak reddeder, onayda markayı korumaya alabilir.

## Raporlar (28 Aralık 2026)

- **Pazaryeri raporları** (Pazaryeri › Pazaryeri raporları): seçilen tarih aralığında ciro, komisyon geliri ve ortalama komisyon oranı, sipariş ve paket sayısı, sepet ortalaması, satıcı hakedişi, kargo kesintisi, iptal ve iade tutarı; satıcılara ve ana kategorilere göre kırılım. Ödemesi alınmamış paketler sayılmaz; tarih paketin oluştuğu gündür.
- **Satıcı performansı**: satıcı başına paket, zamanında kargo oranı, geç paket, satıcı iptali, iade oranı, ortalama kargolama süresi, şikâyet ve puan. Geç kargo %10'u, satıcı iptali %5'i ya da iade %15'i geçen satıcı "Dikkat" ile en üstte.
- **Satıcının satış raporu** (satıcı paneli › Satış raporu, Muhasebe yetkisi): günlük satış, en çok satan ürünler ve güncel stokları, kategori ve marka kırılımı, kendi performansı. Satıcı yalnızca kendi satışlarını görür.
- Bütün raporlar Excel olarak indirilir; aralık en çok bir yıldır.

## Satıcının günlük iş listesi ve cezadan önce uyarı (28 Aralık 2026)

- Satıcı panelinin Özet sayfasında **Yapılacaklar** listesi: kargolanacak paketler, cevaplanacak sorular (24 saat), iade ve değişim kararları (süre dolunca otomatik onay), şikâyet yanıtları, süresi dolan belgeler, eksik faturalar ve stoğu biten ürünler; son tarihi en yakın olan en üstte, kalan süreyle.
- **Kargo hatırlatması**: son kargolama saatine 6 saat kala (Ayarlar › Pazaryeri'den değişir) satıcıya bir kez e-posta ve SMS gider.
- **Gecikme uyarısı**: süre geçince bir kez e-posta ve SMS gider. Satıcının ilk gecikmesi puanına ve performans raporuna yazılmaz, karar kayıtlarına "Uyarı verildi" olarak geçer (ayardan kapatılabilir).

## Hesap, KVKK ve bildirimler (28 Aralık 2026)

- **Kişisel verilerim** (Hesabım › Kişisel verilerim): "Verilerimi indir" hesap, adres, sipariş, favori, iade, yorum, alarm ve ileti izni kayıtlarını JSON dosyası olarak verir. "Hesabımı sil" şifre ve SİL onayı ister; ad, e-posta, telefon, adres, favori ve izinler silinir, yorumlar "Silinmiş üye" adıyla kalır, sipariş ve fatura kayıtları vergi mevzuatı gereği saklanır. Teslim edilmemiş sipariş ya da sonuçlanmamış iade varken silme yapılmaz. Talepler `privacy_requests` tablosuna e-posta açık yazılmadan kaydedilir.
- **Mobil uygulama**: `POST /api/app/v1/me/delete` (şifreyle hesap silme, App Store ve Google Play kuralı) ve `GET /api/app/v1/me/data` (verilerimi indir).
- **Bildirim tercihleri** (Hesabım › Bildirimler): kampanya e-postası ve SMS izni (İYS'ye bildirilir) ve "favorimdeki ürünün fiyatı düşünce e-posta" (varsayılan açık). Favoriye eklenen ürün için fiyat alarmı kendiliğinden kurulur; fiyat düşünce e-posta gider, aynı ürün için 7 gün içinde yeniden gönderilmez.
- **Hoş geldin kuponu**: Ayarlar › Hoş geldin kuponu alanına bir kupon kodu yazılırsa yeni üyeye e-postayla gönderilir. Kuponu Pazarlama › Kuponlar'da "yalnızca ilk sipariş" ve "kişi başı 1" seçerek oluşturun. Tutar sizin kararınız; alan boşken kupon gönderilmez.

## Ön bilgilendirme formu ve mesafeli satış sözleşmesi (28 Aralık 2026)

- Ödeme sayfasındaki bağlantılar artık sepete özel metni açar (`/odeme/sozlesme/preinfo`, `/odeme/sozlesme/contract`): her paketin satıcısı yasal unvanı, vergi bilgisi, MERSİS, KEP, adres, telefon ve e-postasıyla ayrı yazılır; Rafımda "aracı hizmet sağlayıcı" olarak yer alır. Ürünler satıcı satıcı, fiyatlar KDV dahil, toplam, ödeme yöntemi, teslimat, cayma hakkı (cayma hakkı olmayan ürünler kategoriden) ve şikâyet yolları yazılır.
- Sipariş oluşunca iki metin değişmez kopya olarak saklanır (`order_documents`, SHA-256 özetiyle). Müşteri sipariş sayfasından ve sipariş e-postasındaki bağlantıdan açar, yazdırır ya da PDF kaydeder.
- Yönetimdeki "Mesafeli Satış Sözleşmesi" ve "Ön Bilgilendirme Formu" sayfa metinleri "Genel hükümler" olarak sona eklenir.
- **Metinler taslaktır.** Yayına almadan önce bir hukukçunun kontrol etmesi gerekir.

## Vitrin: mega menü, arama önerisi, popüler ve öne çıkan mağazalar (28 Aralık 2026)

- **Mega menü**: "Tüm kategoriler" solda ana kategorileri, sağda üzerine gelinen ana kategorinin 2. seviye başlıklarını ve altlarında 3. seviye bağlantıları (en çok 8, fazlası "Tümü") gösterir. Yalnızca ürünü olan kategoriler görünür; sıra yönetimdeki kategori sırasıdır.
- **Arama önerisi**: ürünlerin yanında eşleşen kategoriler (üst kategori yoluyla), markalar ve mağazalar.
- **Ana sayfa bölümleri** (Vitrin › Ana sayfa): "Popüler markalar ve kategoriler" (son 30 günün satış adedine göre; satış yoksa ürün sayısına göre) ve "Öne çıkan mağazalar" (satıcı sayfasında "Ana sayfada öne çıkar" ile seçilir; seçili yoksa puanı yüksek mağazalar).
- **Mağazalar sayfası** (`/magazalar`): ürünü olan onaylı mağazalar, arama kutusuyla.
- Eski tek mağaza (süpürge) menü düzeni yalnızca o düzen uygulanmışsa (`catalog.layout_applied`) çalışır; pazaryeri ağacında ana kategoriler olduğu gibi kalır.

## Ürün sayfası ve kart eklemeleri (28 Aralık 2026)

- **Birim fiyat**: ürün formunda (yönetim ve satıcı paneli) "Paket içeriği" alanı: sayı ve birim (adet, gram, kilogram, mililitre, litre, metre). Kartta ve ürün sayfasında "25,00 TL / adet", "80,00 TL / kg" gibi gösterilir; gram ve mililitre kilogram ve litreye çevrilir.
- **Ücretsiz kargo**: satıcının kendi ücretsiz kargo sınırı varsa kartta ve ürün sayfasında o sınır kullanılır.
- **Kargo, iptal ve iade sekmesi**: kargoya verilene kadar iptal; cayma hakkı olmayan kategoride (hijyen, kişiye özel) bunu açıkça yazar.
- **Taksit seçenekleri**: Ayarlar › Mağaza › Taksit tablosu alanına kart programları ve vade farkı oranları yazılırsa ürün sayfasında banka banka aylık tutarlar gösterilir. Oranları ödeme kuruluşunuzun oranlarıyla aynı girmeniz gerekir; boşken sekme çıkmaz.
- **Fotoğraflı yorum işareti**: onaylı fotoğraflı yorumu olan üründe kartta "Fotoğraflı yorum" etiketi.

## Pazaryeri ana sayfası ve Süpürgeci kalıntılarının temizliği (28 Aralık 2026)

- **Ana sayfa sırası** (ilk kurulumda ve hiç değiştirilmemiş ana sayfada): slider, yuvarlak kategori şeridi, günün fırsatı, ürün sekmeleri, popüler markalar ve kategoriler, öne çıkan mağazalar, kampanya alanı, kategori vitrini, markalar, hizmet şeridi, e-bülten. "Neden Rafımda?" ve SSS kapatılır, silinmez. Yönetici ana sayfayı değiştirdiyse dokunulmaz.
- **Yuvarlak kategori şeridi**: ana kategoriler, kaydırmalı; görsel kategorinin kendi görseli ya da kategorideki fotoğraflı bir ürün.
- **Hizmet şeridi**: pazaryeri yazıları (iade günü ayardan, onaylı satıcılar, güvenli ödeme, destek).
- **Hiç onaylanmamış satıcı ürünü** (onay bekleyen, taslak, reddedilen) yayında işaretli olsa bile vitrinde listelenmez ve kategori sayılarına katılmaz. Yönetimdeki kategori listesinde yayındaki ürün sayısının yanında onay bekleyen/kapalı ürünler "+N" olarak ayrı görünür.
- **Eski tek mağaza (süpürge) kuralları** yalnızca o düzen uygulanmışsa (`catalog.layout_applied`) çalışır: süpürge büyük kartları, robot/dikey vitrin karışımı, marka sayfasındaki robot/dikey/parça bölümleri ve marka adlı kategoriden marka sayfasına yönlendirme. Ürün anahtar kelimesi "X yedek parça" yerine "X uyumlu".

## Ücretli vitrin: ana sayfa vitrini ve kategori sponsorluğu (29 Aralık 2026)

Yakup'un kararı: satıcı sabit ücretli paket alır, paket süresince bütün ürünleri öne çıkar.

- **Paketler** (Pazaryeri › Vitrin ve sponsorluk; varsayılanlar onayına sunuldu, hepsi düzenlenir): ana sayfa 15 gün 7.500 TL, 20 gün 10.000 TL, 30 gün 14.000 TL; kategori 15 gün 2.500 TL, 20 gün 3.250 TL, 30 gün 4.500 TL.
- **Kategori fiyatı:** paket fiyatı × kategori çarpanı. Çarpanı olmayan kategori en yakın üst kategorininkini kullanır, hiçbirinde yoksa 1. Üst kategori için alınan sponsorluk alt kategorilerin sayfasında da görünür (satıcının o alt kategorideki ürünleriyle).
- **Ödeme:** satıcı bakiyesinden (kayıt hemen düşer; ret ve iptalde iade bakiyeye yazılır) ya da havale/EFT (yönetim "Ödeme alındı" deyince başlar). Kartla ödeme yok: PayTR, iyzico ve banka sanal POS bağlantıları siparişe bağlı.
- **Onay ve sıra:** yönetim onaylar. Aynı anda ana sayfada en çok 10, bir kategoride en çok 5 mağaza (ayar); sıra doluysa kampanya ilk boşalan zamana planlanır. Süresi dolan kampanya saatlik görevle kapanır, satıcıya sonuç e-postası gider.
- **Gösterim:** ana sayfada tek bir "Öne çıkan mağaza ürünleri" bandı (bölüm ayarında kart sayısı, varsayılan 12), kategori sayfasının ilk sayfasında üstte "Sponsorlu ürünler" bandı (varsayılan 4 kart). Her açılışta sıradaki ürünler gelir, süre içinde satıcının bütün ürünleri döner; birden çok satıcı bandı sırayla paylaşır. Kampanya yoksa bant görünmez. Diğer bölümler organik kalır.
- **Karıştırma (varsayılan kapalı):** açılırsa ana sayfa ürün vitrinlerinde ve kategori sonuçlarında 6 kartta en çok 1 sponsorlu kart.
- **Şeffaflık:** kartta "Sponsorlu" rozeti, bant başlığında etiket, bağlantılarda `rel="sponsored nofollow"`. `/one-cikan-magaza-urunleri` sayfası ana sayfa vitrinindeki bütün ürünleri listeler (arama motorlarına kapalı).
- **Ölçüm:** gösterim (gösterilen kart), tıklama (aynı ziyaretçi bir kez), vitrinden tıklanıp 7 gün içinde verilen sipariş adedi ve tutarı. Satıcı panelinde Vitrin ve sponsorluk sayfasında faydalar, satın alma ve kampanya sonuçları.

## Ziyaretçi analizi, satıcı ekle/sil, Rafi hazır soruları, mağaza tasarımı, değerlendirmeler ve soru-cevap (1 Ocak 2027)

- **Satıcı paneli › Ürün analizi:** satıcının yalnız kendi ürünleri için görüntülenme, bakan ziyaret, sepete ekleme, favori, sipariş, dönüşüm oranı, trafik kaynağı ve cihaz. Kişisel veri yok, yalnız toplu sayılar. Yönetim › Ziyaretçi analizi › "Satıcı ve kategori" sekmesi.
- **Yönetim › Satıcılar › Satıcı ekle:** onaylı açılır; şifre bir kez gösterilir ya da satıcıya 3 gün geçerli şifre belirleme bağlantısı gider; satıcı ilk girişte sözleşmeyi onaylar.
- **Satıcıyı sil (Yakup'un kararı, 1 Ocak 2027):** satıcı, ürünleri, belgeleri, sipariş paketleri, cüzdan defteri, hakediş ve komisyon faturası kayıtlarıyla **tamamen** silinir. Açık sipariş, sonuçlanmamış iade ya da bakiye varken silinmez. Müşterinin kendi siparişi kalır. Vergi ve ticaret mevzuatı bu kayıtların saklanmasını ister; silmeden önce dışa aktarma önerilir.
- **Rafi hazır soruları:** İndirimli ürünler, Çok satanlar, Yeni gelenler, En beğenilenler, Hızlı kargo, Kargo bedava, 1.000 TL altı, 5.000 TL altı. Vitrin › Rafi hazır soruları'ndan düzenlenir. Yapay zekâ kullanılmaz.
- **Mağaza sayfası:** satıcının renginde üst bant (logo, puan, takip), sekmeler (Ana sayfa, Tüm ürünler, Fırsat ürünleri), mağaza içi arama. Satıcı paneli › Mağaza tasarımı: en fazla 5 kayan görsel, en fazla 10 bölüm (ürün sırası, afiş, yazı). Bağlantılar yalnız site içine. Yönetim uygunsuz görseli kaldırır.
- **Ürün değerlendirmeleri:** puan özeti ve dağılım, yana kayan yorum kartları (gizlenmiş ad, "X satıcısından alındı", faydalı oyu, bildir), tüm yorumlar sayfası (/urun/{no}/yorumlar). Müşteri yalnızca puan da verebilir.
- **Yorum özeti:** Ayarlar › Yorumlar'a Google Gemini anahtarı girilirse günde bir kez, en az 3 yazılı yorumu olan ürünlere yazılır. Google'a yalnız ürün adı ile yorum puanı ve metni gider. Anahtar yoksa gösterilmez.
- **Soru & Cevap:** konular kendiliğinden (Garanti, Kargo ve teslimat, İade, Kullanım, Uyumluluk, Ürün özellikleri, Fiyat), satıcı logosu ve cevap süresi, tüm sorular sayfası (/urun/{no}/sorular).

## Ürün açıklaması şablonu, fırsat kartları, iyzico sınırı, müşteri ekle/sil, kâr-zarar (1 Ocak 2027 akşam)

- **Ürün açıklaması şablonu:** bütün ürünler ürün sayfasında aynı düzende: Öne çıkanlar, Ürün hakkında, Teknik özellikler, Kutu içeriği, Garanti ve teslimat, Ürün bilgileri. Yalnız ürünün gerçekten sahip olduğu bilgiyle dolar (açıklamadaki özellik tabloları, özellik listesi, marka, model, barkod); boş bölüm görünmez. Saklı açıklama değişmez. Katalog › Ürün açıklaması şablonu: sıra, başlık, göster/gizle, öne çıkan özellik adları, ortak not, önizleme.
- **Garanti:** yalnız bilinen kaynaktan (açıklamadaki "garanti" satırı ya da satıcının girdiği süre). Aktarılan üründe kaynakta yazmıyorsa gösterilmez.
- **Günün fırsatları:** kayan şeritteki kopya kartlar da tıklanır (ekran okuyucu ve sekme tuşu kopyaları atlar).
- **iyzico tek ödeme sınırı:** iyzico hesapları çoğunlukla 100.000 TL ve üstünü almaz (hata 5008); müşteri ham hata yerine açık bir yazı görür. Ayarlar › Ödeme: iyzico › "Bir ödemede en yüksek tutar": bu tutarı aşan sepette iyzico ödeme adımında gösterilmez (boş: 1.000.000 TL, PR #74; 0: sınır yok). Hesabın sınırı 100.000 TL ise buraya 100000 yazılır; sınırı iyzico destek ekibi yükseltir.
- **Müşteri ekle:** Satış › Müşteriler › Müşteri ekle. Şifre boşsa rastgele konur, müşteriye şifre belirleme e-postası gider. Kampanya izni yönetimden verilmez.
- **Müşteriyi sil (Yakup'un kararı, 1 Ocak 2027: "Tamamen silinsin"):** hesap, adresler, sepet, favoriler, puanlar, yorum ve sorular, destek talepleri ve bütün siparişleri silinir. Açık sipariş, sonuçlanmamış iade, tamamlanmamış para iadesi ya da satıcıya ödenmemiş hakediş varken silinmez. Satıcı cüzdan defteri ve hakediş ödemeleri kalır, siparişle bağı kesilir. Kayıtta kişisel bilgi tutulmaz.
- **Kâr-zarar:** satıcı ürünlerinin satışı ayrı kartta; Rafımda geliri = kendi satışı (KDV hariç) + satıcıdan kesilen komisyon. Satıcı ürününün maliyeti ve kargosu Rafımda'ya yazılmaz. Ödeme kuruluşu kesintisi bütün tahsilat üzerinden, bu adla gösterilir.

## Bilinen sınırlar (bu sürüm)

- Yasaklı ürün listesi kelimeyle çalışır; kategori bazlı satış yasağı henüz yok.

- Satıcının XML ile otomatik ürün aktarımı ve öğrenen kategori eşleme sonraki iş (Excel ile toplu yükleme var).
- Varyant ürünlerde varyant başına görsel henüz yok.
- Kupon ve Rafımda puanı indirimi Rafımda'nın cebinden çıkar; satıcının hakedişi ürünün liste fiyatı üzerinden hesaplanır.
- Paket kargo ücreti indirim öncesi paket tutarıyla hesaplanır. Ücretsiz kargo kuponu kullanılırsa ana siparişteki kargo paketlere oransal dağıtılır.
- Komisyon oranının KDV dahil mi hariç mi olduğu bir iş kararıdır; şu an KDV dahil hesaplanıyor (satıcıdan %10'dan fazlası kesilmiyor).
- iyzico ve PayTR iadeleri sahte yanıtlarla denendi; canlıya geçmeden önce test (sandbox) hesabıyla bir iade denenmeli.
- Teslim edildi bilgisini şimdilik satıcı ya da yönetim işaretler; kargo firmasının API'sinden otomatik teslim bilgisi sonraki iş.
  Kargo modülünün "ödeme alınınca gönderiyi otomatik oluştur" ayarı siparişin tamamı için tek gönderi açar; pazaryerinde kapalı tutun.
- Satıcı puanı şimdilik satıcının ürün yorumlarının ortalaması; sipariş sonrası satıcı değerlendirmesi sonraki iş.
- Satıcıya müşteri faturası kesme, Rafımda'nın komisyon faturası ve e-fatura bağlantısı sonraki iş.
- Tahmini teslim tarihinde resmî tatiller sayılmıyor, yalnızca hafta sonu atlanıyor.
- Şikâyette satıcının belgeyle itirazı ve kaldırılan ürünün yeniden yayını henüz yok.
- Bütün testler SQLite ile; MySQL'de ve canlıda denenmedi.
