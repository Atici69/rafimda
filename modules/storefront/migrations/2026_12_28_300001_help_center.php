<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Yardım merkezi: sorular alıcı ve satıcı için ayrı (audience). Metinlerde {komisyon} ve {hakedis_gun} güncel ayarla doldurulur.
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasColumn('faqs', 'audience')) {
            $schema->addColumn('faqs', fn(Blueprint $t) => $t->string('audience', 10)->default('buyer'));
        }
        $db = $schema->db();
        $rows = [
            ['buyer', 'Kargo ve teslimat', 'Siparişim birden fazla pakette mi gelir?', '<p>Farklı satıcılardan aldığınız ürünler ayrı paketlerde gelir. Her paketin kargo bilgisi ve takip numarası sipariş sayfanızda ayrı görünür; her paket kargoya verildiğinde e-posta ve SMS alırsınız.</p>'],
            ['buyer', 'Kargo ve teslimat', 'Tahmini teslim tarihi nasıl hesaplanır?', '<p>Satıcının kargoya veriliş süresi ve kargo firmasının ortalama yol süresi toplanır; hafta sonu ve resmî tatiller sayılmaz. Tarih ürün sayfasında ve sepette yazar.</p>'],
            ['buyer', 'Kargo ve teslimat', 'Paketim teslim edilemezse ne olur?', '<p>Kargo firması paketi teslim edemezse paket satıcıya geri döner. Paket satıcıya ulaşınca o paketin tutarı ödeme yaptığınız karta ya da hesaba kendiliğinden iade edilir.</p>'],
            ['buyer', 'İade ve iptal', 'Siparişimi nasıl iptal ederim?', '<p>Paket kargoya verilmediyse sipariş sayfanızdaki "İptal et" düğmesiyle siparişin tamamını ya da bazı ürünleri iptal edebilirsiniz. Ödemeniz kendiliğinden iade edilir.</p>'],
            ['buyer', 'İade ve iptal', 'Ürünü nasıl iade ederim?', '<p>Teslimden sonraki 14 gün içinde sipariş sayfanızdan iade talebi açın, sebebi seçin ve gerekiyorsa fotoğraf ekleyin. Satıcı onaylayınca iade adresi ve ücretsiz gönderim kodu size iletilir. Hijyen ürünleri gibi bazı ürünler "vazgeçtim" sebebiyle iade edilemez; bu bilgi ürün sayfasında yazar.</p>'],
            ['buyer', 'İade ve iptal', 'Satıcı iademi reddederse ne yapabilirim?', '<p>Ret sebebi ve satıcının eklediği fotoğraflar sipariş sayfanızda görünür. Katılmıyorsanız destek talebi açın; Rafımda talebi inceler.</p>'],
            ['buyer', 'Ödeme ve fatura', 'Para iadem ne zaman hesabıma geçer?', '<p>İade, ödemeyi yaptığınız karta ya da hesaba yapılır. Rafımda iadeyi başlattıktan sonra bankanıza göre hesabınıza geçmesi birkaç iş günü sürebilir.</p>'],
            ['buyer', 'Ödeme ve fatura', 'Faturamı nereden alırım?', '<p>Her satıcı kendi ürünlerinin faturasını keser. Satıcının yüklediği fatura sipariş sayfanızda paketin altında görünür.</p>'],
            ['buyer', 'Hesap ve güvenlik', 'Kişisel verilerimi nasıl indirir ya da silerim?', '<p>Hesabım › Verilerim sayfasından bilgilerinizi indirebilir ya da hesabınızı silebilirsiniz. Açık siparişiniz ya da iadeniz varsa silme bunlar tamamlanınca yapılabilir.</p>'],
            ['buyer', 'Hesap ve güvenlik', 'Bir ürünü ya da yorumu nasıl şikâyet ederim?', '<p>Ürün sayfasındaki "Şikâyet et" bağlantısıyla sahte ürün, hak ihlali ya da yanıltıcı bilgi bildirebilirsiniz. Yorum ve soru-cevapların altında da "Bildir" bağlantısı vardır.</p>'],
            ['seller', 'Başvuru ve mağaza', 'Rafımda\'da mağaza açmak ücretli mi?', '<p>Hayır. Mağaza açmak, ürün listelemek ve satış paneli ücretsizdir; aylık aidat ya da paket yoktur. Yalnızca satılan ürünlerden komisyon alınır.</p>'],
            ['seller', 'Başvuru ve mağaza', 'Başvurumda hangi belgeler istenir?', '<p>Şirketler ve şahıs şirketleri başvurabilir. Vergi levhası, imza sirküleri ya da imza beyannamesi, kimlik ve firmanıza ait IBAN istenir. Her başvuru Rafımda tarafından incelenip onaylanır.</p>'],
            ['seller', 'Başvuru ve mağaza', 'Tatile çıkarsam ne yapmalıyım?', '<p>Mağaza bilgileri sayfasından tatil modunu açın. Ürünleriniz tatil süresince satışa kapanır, dönüş tarihinde kendiliğinden açılır.</p>'],
            ['seller', 'Ürün ve onay', 'Ürünüm neden onay bekliyor?', '<p>Yeni ürünler ve onaylı ürünün adı, açıklaması, kategorisi ya da görseli değişince ürün Rafımda onayına gider. Fiyat ve stok değişikliği onay gerektirmez; düzenleme incelenirken onaylı ürün satışta kalır.</p>'],
            ['seller', 'Ürün ve onay', 'Ürünüm kilitlendi, ne yapmalıyım?', '<p>Rafımda kural ihlali ya da şikâyet nedeniyle ürünü kaldırdıysa ürün kilitlenir ve düzenlenemez. Ürün sayfasından açıklama ve belgenizle kilit açma talebi gönderin; sonuç e-postayla bildirilir.</p>'],
            ['seller', 'Ürün ve onay', 'Çok sayıda ürünü nasıl yüklerim?', '<p>Toplu işlemler sayfasından kategoriye uygun Excel şablonunu indirin, doldurup yükleyin. Fiyat ve stok güncellemesi için ayrı Excel dosyası kullanabilirsiniz.</p>'],
            ['seller', 'Sipariş ve kargo', 'Kargoyu nasıl gönderirim?', '<p>Siparişler sayfasında paketi açın ve "Gönderi ve etiket oluştur" düğmesine basın; Rafımda\'nın anlaşmalı kargosunda gönderi açılır, barkodlu etiketi yazdırıp pakete yapıştırırsınız. Kargo bedeli hakedişinizden düşülür.</p>'],
            ['seller', 'Sipariş ve kargo', 'Kargoya veriliş süresini kaçırırsam ne olur?', '<p>Süre dolmadan önce e-posta ve SMS ile hatırlatılırsınız. İlk gecikmeniz puanınıza yazılmaz; sonraki gecikmeler zamanında kargo oranınızı ve mağaza puanınızı düşürür.</p>'],
            ['seller', 'Komisyon ve ödemeler', 'Komisyon oranı ne kadar?', '<p>Varsayılan komisyon oranı %{komisyon}; bazı kategorilerde farklı olabilir. Ürünler listesinde her ürünün oranı yazar. Müşterinin ödediği kargo ücretinden komisyon alınmaz.</p>'],
            ['seller', 'Komisyon ve ödemeler', 'Satışlarımın parası ne zaman ödenir?', '<p>Paket müşteriye teslim edildikten {hakedis_gun} gün sonra tutar ödenebilir bakiyenize geçer ve IBAN\'ınıza gönderilir. Finans sayfasında her siparişin ne zaman ve ne kadar ödeneceği görünür; komisyon ve kargo kesintileri tek tek yazar.</p>'],
            ['seller', 'Komisyon ve ödemeler', 'Komisyon faturasını nereden alırım?', '<p>Rafımda her dönem kestiği komisyonun faturasını size düzenler; Finans › Faturalar bölümünde görünür.</p>'],
            ['seller', 'İade ve şikâyet', 'İade talebine nasıl yanıt veririm?', '<p>İadeler sayfasında talebi onaylayın ya da sebebiyle reddedin. Ürün size ulaştıktan sonra reddederken ürünün durumunu gösteren fotoğraf eklemeniz gerekir. Süresi içinde yanıt verilmeyen talep kendiliğinden onaylanır.</p>'],
            ['seller', 'Davet', 'Davet et, kazan nasıl çalışır?', '<p>Davet et, kazan sayfasındaki bağlantınızla gelen satıcı onaylanınca, onun satışlarından belirli bir süre pay kazanırsınız. Pay Rafımda\'nın komisyonundan ödenir; davet ettiğiniz satıcının kazancından bir şey kesilmez.</p>'],
        ];
        $base = (int) $db->value('SELECT COALESCE(MAX(sort), 0) FROM faqs');
        foreach ($rows as $i => [$aud, $g, $q, $a]) {
            if (!$db->value('SELECT id FROM faqs WHERE question = ?', [$q])) {
                $db->insert('faqs', ['audience' => $aud, 'grp' => $g, 'question' => $q, 'answer' => $a, 'sort' => $base + 1 + $i, 'active' => 1]);
            }
        }
    },
    'down' => function (Schema $schema) {
    },
];
