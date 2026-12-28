<?php /** @var array $o @var float $amount @var string $why */ ?>
<p><strong><?= e($o['number']) ?></strong> siparişi için müşteriye <strong><?= e(money($amount)) ?></strong> iade yapılacak (ödeme: <?= e($o['payment_method']) ?>).</p>
<?php if ($why !== ''): ?><p>Ödeme kuruluşu iadeyi yapmadı: <?= e($why) ?></p><?php endif; ?>
<p>İadeyi yaptıktan sonra yönetim panelinde Satış › Para iadeleri ekranında "Yapıldı" olarak işaretleyin.</p>
