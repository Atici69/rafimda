<?php /** @var array $o @var string $left */ ?>
<p><strong><?= e($o['number']) ?></strong> numaralı paketin kargoya verilmesi için <strong><?= e($left) ?></strong> (son saat: <?= e(date('d.m.Y H:i', strtotime((string) $o['ship_by']))) ?>).</p>
<p>Paketi zamanında kargoya verdiğinizde mağaza puanınız korunur ve müşteriniz söz verilen günde teslim alır.</p>
<p><a href="<?= e(url('/satici-paneli/siparisler/' . $o['id'])) ?>">Siparişi açın</a></p>
