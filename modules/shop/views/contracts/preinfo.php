<?php /** @var string $title @var string $number @var string $date @var array $platform @var array $sellers @var bool $marketplace @var array|null $buyer @var array $items @var array $totals @var string $payment @var array $noReturn @var int $days @var string $general */ ?>
<div class="contract-doc">
<h1><?= e($title) ?></h1>
<?php if ($date !== ''): ?><p class="small"><?= $number !== '' ? 'Sipariş ' . e($number) . ' · ' : '' ?><?= e(date('d.m.Y H:i', strtotime($date))) ?></p><?php endif; ?>
<?= $this->insert('shop::contracts/_parties', compact('platform', 'sellers', 'marketplace', 'buyer')) ?>
<?= $this->insert('shop::contracts/_items', compact('sellers', 'totals', 'payment')) ?>
<h2>Teslimat</h2>
<p>Ürünler, her satıcının ayrı paketiyle ve <?= e($platform['brand']) ?>'nın anlaşmalı kargo firmasıyla alıcının teslimat adresine gönderilir. Satıcı paketi ürün sayfasında yazan süre içinde kargoya verir; teslimat süresi her durumda sipariş tarihinden itibaren 30 günü geçemez. Kargo bedeli yukarıda yazılıdır.</p>
<h2>Cayma hakkı</h2>
<p>Alıcı, ürünü teslim aldığı günden itibaren <?= max(14, $days) ?> gün içinde hiçbir gerekçe göstermeden ve cezai şart ödemeden cayma hakkına sahiptir. Cayma bildirimi "Siparişlerim" sayfasından ya da <?= e($platform['email']) ?> adresine yazılı olarak yapılabilir. Cayma bildiriminden sonra ürün 10 gün içinde satıcıya, bildirilen kargo koduyla gönderilir; ödenen tutar, ürün satıcıya ulaştıktan sonra en geç 14 gün içinde aynı ödeme yöntemiyle iade edilir.</p>
<?php if ($noReturn): ?><p><strong>Cayma hakkı kullanılamayan ürünler:</strong> <?= e(implode(', ', $noReturn)) ?>. Sağlık ve hijyen açısından iadesi uygun olmayan, ambalajı açılmış ya da kişiye özel hazırlanan ürünlerde cayma hakkı yoktur (Mesafeli Sözleşmeler Yönetmeliği m. 15).</p><?php endif; ?>
<h2>Şikâyet ve itiraz</h2>
<p>Alıcı şikâyetlerini <?= e(implode(' · ', array_filter([$platform['phone'], $platform['email']]))) ?> üzerinden iletebilir. Uyuşmazlıklarda, Ticaret Bakanlığınca her yıl ilan edilen parasal sınırlar içinde alıcının ya da satıcının yerleşim yerindeki Tüketici Hakem Heyetleri, bu sınırların üzerinde Tüketici Mahkemeleri yetkilidir.</p>
<?php if ($general !== ''): ?><h2>Genel hükümler</h2><div><?= $general ?></div><?php endif; ?>
</div>
