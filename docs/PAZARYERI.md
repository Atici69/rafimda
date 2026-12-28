# Pazaryeri: satıcı katmanı

Rafımda çok satıcılı bir pazaryeridir. Bu belge `modules/vendor` modülünün ne yaptığını ve nasıl ayarlandığını anlatır.

## Verilen kararlar (Yakup, 28 Aralık 2026)

- Müşterinin ödemesini **Rafımda tahsil eder**, satıcıya hakedişini kendisi öder.
- Aynı ürünü satan her satıcının **kendi ürün sayfası** vardır; ürün sayfasında aynı barkodlu ürün için
  **"Bu ürün diğer satıcılarda"** kutusu çıkar (Trendyol gibi tek sayfada birleştirme yok).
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
   bağlanır (Bezos ürünleri burada). Satıcının eklediği ürün, ayar açıksa (varsayılan) **Pazaryeri › Ürün onayı** ekranında bekler;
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
| Paket başına kargo bedeli (satıcıdan düşülür) | 0 |
| Davetliye komisyon indirimi / süresi | 2 puan / 365 gün |
| Davet edene satış payı / süresi | %2 / 365 gün |
| Satıcı sözleşmesi sürümü | 1 |

## Bilinen sınırlar (bu sürüm)

- Satıcı ürün formunda varyant (renk/beden seçenekleri) yok; varyantlı ürünü şimdilik yönetim ekler. Satıcının XML/Excel aktarımı sonraki iş.
- Onaylı ürün sonradan düzenlenince yeniden onaya gitmez (yalnızca reddedilen ürün düzeltilince gider).
- Kupon ve Rafımda puanı indirimi Rafımda'nın cebinden çıkar; satıcının hakedişi ürünün liste fiyatı üzerinden hesaplanır.
- Paket kargo ücreti indirim öncesi paket tutarıyla hesaplanır. Ücretsiz kargo kuponu kullanılırsa ana siparişteki kargo paketlere oransal dağıtılır.
- Teslim edildi bilgisini şimdilik satıcı ya da yönetim işaretler; kargo firmasının API'sinden otomatik teslim bilgisi sonraki iş.
  Kargo modülünün "ödeme alınınca gönderiyi otomatik oluştur" ayarı siparişin tamamı için tek gönderi açar; pazaryerinde kapalı tutun.
- Satıcı puanı şimdilik satıcının ürün yorumlarının ortalaması; sipariş sonrası satıcı değerlendirmesi sonraki iş.
- Satıcıya müşteri faturası kesme, Rafımda'nın komisyon faturası ve e-fatura bağlantısı sonraki iş.
- Bütün testler SQLite ile; MySQL'de ve canlıda denenmedi.
