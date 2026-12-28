<?php /** @var array $vo @var array $names @var string $reason */ ?>
<p><?= e($vo['number']) ?> numaralı paketinizde müşteri şu ürünleri iptal etti: <strong><?= e(implode(', ', $names)) ?></strong> (<?= e($reason) ?>).</p>
<p>Bu ürünleri kargoya vermeyin. Stok kendiliğinden geri eklendi; paketin güncel hâlini satıcı panelinde görebilirsiniz.</p>
