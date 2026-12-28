<?php /** @var array $o @var bool $first */ ?>
<p><strong><?= e($o['number']) ?></strong> numaralı paketin kargoya verilme süresi <?= e(date('d.m.Y H:i', strtotime((string) $o['ship_by']))) ?> tarihinde doldu.</p>
<?php if ($first): ?><p>Bu ilk gecikmeniz olduğu için mağaza puanınıza yazılmadı. Sonraki gecikmeler zamanında kargo oranınızı düşürür.</p><?php else: ?><p>Gecikme zamanında kargo oranınızı ve mağaza puanınızı düşürür.</p><?php endif; ?>
<p>Paketi bugün kargoya verin; gönderemeyecekseniz müşteriyi bekletmemek için siparişi iptal edebilirsiniz. <a href="<?= e(url('/satici-paneli/siparisler/' . $o['id'])) ?>">Siparişi açın</a></p>
