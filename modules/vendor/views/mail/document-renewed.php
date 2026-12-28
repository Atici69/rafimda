<?php /** @var array $v @var string $kind */ ?>
<p><?= e($v['name']) ?> yeni belge yükledi: <?= e(\Sp\Modules\Vendor\Vendors::DOCUMENTS[$kind] ?? $kind) ?>.</p>
<p>Belgeyi inceleyip geçerlilik tarihini girin: <a href="<?= e(url('/yonetim/saticilar/' . $v['id'])) ?>">Satıcı sayfası</a></p>
