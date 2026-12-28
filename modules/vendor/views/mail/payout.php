<?php /** @var array $v @var float $amount @var string $reference */ ?>
<p>Merhaba <?= e($v['contact_name']) ?>,</p>
<p><?= e($v['iban']) ?> numaralı hesabınıza <strong><?= e(money($amount)) ?></strong> hakediş ödemesi yapıldı.</p>
<p>İşlem no: <?= e($reference) ?></p>
<p>Ayrıntıları satıcı panelinde Finans bölümünde görebilirsiniz.</p>
