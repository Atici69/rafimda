<?php /** @var array $v @var string $iban */ ?>
<p><?= e($v['name']) ?> (<?= e($v['legal_name']) ?>) hakediş IBAN'ını değiştirmek istiyor.</p>
<p>Yeni IBAN: <?= e($iban) ?></p>
<p>Belgeyi ve talebi yönetim panelinde Pazaryeri › Satıcılar › <?= e($v['name']) ?> sayfasında inceleyip onaylayın ya da reddedin. Onaydan önce satıcıyı kayıtlı telefonundan arayıp doğrulamanız önerilir.</p>
