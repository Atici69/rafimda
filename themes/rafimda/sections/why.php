<?php
/** @var array $section */
require_once dirname(__DIR__) . '/icons.php';
$items = [
    ['shield', 'Güvenli alışveriş', 'Ödemen Rafımda güvencesinde; ürün sana ulaşmadan satıcıya aktarılmaz.'],
    ['star', 'Puanlı satıcılar', 'Satıcı puanları ve gerçek alıcı yorumlarıyla doğru satıcıyı seç.'],
    ['swap', 'Kolay iade', 'Sorun yaşarsan iade talebini tek ekrandan aç, süreci biz takip edelim.'],
];
// Kargo vaadi ayardaki gerçek sınırdan gelir; sabit "düşük sınır" yazısı 3.000 TL gibi yüksek bir sınırla çelişiyordu
$freeLimit = setting_float('store.free_shipping_limit');
$items[] = $freeLimit > 0
    ? ['truck', number_format($freeLimit, 0, ',', '.') . ' TL üzeri ücretsiz kargo', 'Bu tutarın üzerindeki siparişlerde kargo ücretini biz ödüyoruz.']
    : ['truck', 'Kargo takibi', 'Siparişin kargoya verildiğinde takip numarası e-postana gelir.'];
?>
<section class="container section">
    <div class="section-head"><div><h2><?= e($section['title']) ?></h2><p>Alıcı da satıcı da kazansın diye çalışıyoruz</p></div></div>
    <div class="why">
        <?php foreach ($items as [$icon, $t, $d]): ?><div><span class="ti"><?= ic($icon, 26) ?></span><h3><?= e($t) ?></h3><p><?= e($d) ?></p></div><?php endforeach; ?>
    </div>
</section>
