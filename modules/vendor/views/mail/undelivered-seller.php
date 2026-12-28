<?php /** @var array $vo @var string $event */ ?>
<p><strong><?= e($vo['number']) ?></strong> numaralı paket alıcıya teslim edilemedi ve size geri gönderiliyor.<?php if ($event !== ''): ?> Kargo firmasının notu: <?= e($event) ?><?php endif; ?></p>
<p>Paket elinize ulaşınca panelden "Paketi geri aldım" düğmesine basın. Paket iptal edilir, stok geri eklenir ve müşteriye ödediği tutar iade edilir.</p>
<p><a href="<?= e(url('/satici-paneli/siparisler/' . $vo['id'])) ?>">Paketi açın</a></p>
