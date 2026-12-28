<?php /** @var array $o @var float $amount @var string $reason */ ?>
<p>Merhaba <?= e($o['customer_name']) ?>,</p>
<p><strong><?= e($o['number']) ?></strong> siparişiniz için <strong><?= e(money($amount)) ?></strong> iade ettik (<?= e($reason) ?>).</p>
<p>Karta yapılan iadenin hesabınıza yansıması bankanıza göre birkaç iş günü sürebilir.</p>
<p><a href="<?= e(url('/siparis/' . $o['track_token'])) ?>" style="color:#0877b8">Siparişimi görüntüle</a></p>
