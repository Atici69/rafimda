<?php /** @var string $title @var string $number @var string $date @var array $platform @var array $sellers @var bool $marketplace @var array|null $buyer @var array $items @var array $totals @var string $payment @var array $noReturn @var int $days @var string $general */ ?>
<div class="contract-doc">
<h1><?= e($title) ?></h1>
<?php if ($date !== ''): ?><p class="small"><?= $number !== '' ? 'Sipariş ' . e($number) . ' · ' : '' ?><?= e(date('d.m.Y H:i', strtotime($date))) ?></p><?php endif; ?>
<h2>1. Konu</h2>
<p>Bu sözleşme, alıcının <?= e($platform['web']) ?> üzerinden elektronik ortamda siparişini verdiği aşağıdaki ürünlerin satışı ve teslimiyle ilgili olarak 6502 sayılı Tüketicinin Korunması Hakkında Kanun ve Mesafeli Sözleşmeler Yönetmeliği uyarınca tarafların hak ve yükümlülüklerini düzenler. Alıcı, sipariş öncesinde ön bilgilendirme formunu okuyup onaylamıştır.</p>
<?= $this->insert('shop::contracts/_parties', compact('platform', 'sellers', 'marketplace', 'buyer')) ?>
<?= $this->insert('shop::contracts/_items', compact('sellers', 'totals', 'payment')) ?>
<h2>2. Teslimat ve satıcının yükümlülükleri</h2>
<p>Satıcı, ürünü sağlam, eksiksiz, siparişte belirtilen niteliklere uygun ve varsa garanti belgesi ve kullanım kılavuzuyla teslim etmekle yükümlüdür. Teslimat sipariş tarihinden itibaren en geç 30 gün içinde yapılır. Satıcı ürünü tedarik edemezse bunu öğrendiği tarihten itibaren 3 gün içinde alıcıya bildirir ve ödenen tutarı en geç 14 gün içinde iade eder.</p>
<h2>3. Alıcının yükümlülükleri</h2>
<p>Alıcı, ürünü teslim alırken kargo paketini kontrol eder; hasarlı paketi teslim almayarak kargo görevlisine tutanak tutturur. Alıcının siparişte verdiği bilgilerin doğru olması kendi sorumluluğundadır.</p>
<h2>4. Cayma hakkı</h2>
<p>Alıcı, teslim tarihinden itibaren <?= max(14, $days) ?> gün içinde gerekçe göstermeden cayma hakkını kullanabilir; cayma halinde ürünün satıcıya geri gönderim bedeli, satıcının bildirdiği anlaşmalı kargo koduyla gönderildiğinde alıcıdan alınmaz. Ödeme, ürün satıcıya ulaştıktan sonra en geç 14 gün içinde iade edilir.</p>
<?php if ($noReturn): ?><p>Cayma hakkı kullanılamayan ürünler: <?= e(implode(', ', $noReturn)) ?>.</p><?php endif; ?>
<h2>5. Uyuşmazlıklar ve yürürlük</h2>
<p>Uyuşmazlıklarda Ticaret Bakanlığınca ilan edilen parasal sınırlar içinde Tüketici Hakem Heyetleri, bu sınırların üzerinde Tüketici Mahkemeleri yetkilidir. Bu sözleşme alıcının siparişi onaylamasıyla yürürlüğe girer ve bir kopyası alıcının e-posta adresine ve sipariş sayfasına kalıcı olarak gönderilir.</p>
<?php if ($general !== ''): ?><h2>6. Genel hükümler</h2><div><?= $general ?></div><?php endif; ?>
</div>
