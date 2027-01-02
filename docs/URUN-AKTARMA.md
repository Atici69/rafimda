# Ürün aktarma merkezi (satıcı)

`modules/feeds`. Satıcının kendi sitesi ile Rafımda arasında iki yönlü ürün aktarımı. Panel: **Satıcı paneli › Ürün aktarma**.

## Kendi sitesinden Rafımda'ya

1. Satıcı dosya yükler (.xlsx, .xls, .csv, .xml) ya da XML bağlantısını yapıştırır. Tür, dosyanın içeriğinden bulunur (`FileKind`).
2. Alanlar kendiliğinden tanınır (`AutoMap`); kategori Rafımda ağacıyla eşleştirilir (`CategoryMatcher`). Emin olunamayan kategori
   satıcıya sorulur ve hatırlanır; iki satıcı aynı seçimi yaptıysa herkes için kullanılır. Yeni kategori açılmaz.
   Satıcı üçüncü seviyeyi yazdıysa ("Elbise") alt tür ürün adından bulunur ("Abiye Elbise"); bulunamazsa ürün "Elbise"de kalır.
3. Aktarım parça parça kuyrukta çalışır (sayfa açıkken sayfa, kapalıyken cron ilerletir). Bağlantı varsayılan 6 saatte bir güncellenir.

Kurallar:

- Satıcı yalnızca kendi ürününe yazabilir. Ürün barkod ya da stok kodundan tanınır, iki kez açılmaz.
- Yeni ürün onaya gider. Kategorinin zorunlu özelliği eksikse ürün **taslakta** (`approval_status = draft`) bekler.
- Varyant: iç içe XML (`UrunSecenek/Secenek`, `variants/variant`…) ve aynı grup/model kodlu satırlar tek ürünün seçenekleri olur.
  WooCommerce ve Shopify CSV çıktıları da okunur.
- Fiyat bir seferde %60'tan fazla düşerse uygulanmaz (kapatılabilir).
- Bağlantıdan çıkan ürünün stoğu sıfırlanır; dosyanın yarısından fazlası eksikse dokunulmaz. Elle yüklenen dosyada varsayılan: dokunma.
- Yalnızca barkod + fiyat + stok içeren dosya, var olan ürünleri günceller.
- Sınırlar: dosya 100 MB, 50.000 ürün (ayar `feeds.max_items`), satıcı başına 10 aktarım.
- ENTITY içeren XML, iç ağ adresleri ve şifreli Excel reddedilir.

## Rafımda'dan kendi sitesine

**Kendi siteme çek**: satıcıya özel gizli adres `/satici-feed/{anahtar}.xml` (XML, Google Merchant XML, Excel, CSV). Yalnızca yayındaki ürünler;
fiyata yüzde eklenebilir; dosya en fazla 15 dakika eskidir. Adres yenilenince eskisi kapanır, mağaza askıya alınınca çalışmaz.
Cloudflare ya da hosting bot koruması `/satici-feed/` adresini engellememeli.

## Yönetim

- **Pazaryeri › Satıcı aktarımları:** bütün aktarımlar, durdur/aç.
- **Pazaryeri › Ürün onayı:** seçilenleri ya da bir satıcının bekleyen bütün ürünlerini tek seferde onayla.

## Ürünleri toplu silme (2 Ocak 2027)

Katalog › **Ürünleri toplu sil**: kategori seçilir (alt kategoriler dahil) ya da "Bütün ürünler" işaretlenir. Sayfa silinecek ürün sayısını,
satıcılara göre dağılımını ve birkaç örnek adı gösterir; kutuya **SİL** yazılınca ürünler parça parça (her turda en çok 200 ürün ya da
15 saniye) fotoğrafları, seçenekleri, yorumları, soruları, favori ve sepet kayıtlarıyla kalıcı olarak silinir. Çöp kutusuna kopya bırakılmaz.
Geçmiş siparişler, satıcı hakedişleri, şikâyet ve itiraz kayıtları kalır.

Aktarımla gelmiş ürünleri aktarım bir daha eklemez (Yakup'un kararı: "Bir daha getirmesin"): bağlantı kaydı `blocked` olarak kalır,
aktarım raporunda "atlandı" sayılır. Kaynakta yeni çıkan ürünler yine gelir. Silinen ürünler "kaynakta görünmedi" sayılıp öteki ürünleri
stoksuz bırakmaz. Yetki: `catalog.delete`.
