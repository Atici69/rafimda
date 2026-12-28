<?php /** @var array $v */ ?>
<p>Yeni satıcı başvurusu geldi.</p>
<p><strong><?= e($v['name']) ?></strong> · <?= e($v['legal_name']) ?><br>Vergi no: <?= e($v['tax_number']) ?> · <?= e($v['city']) ?><br>Yetkili: <?= e($v['contact_name']) ?> · <?= e($v['phone']) ?></p>
<p><a href="<?= e(url('/yonetim/saticilar/' . $v['id'])) ?>" style="display:inline-block;background:#f27a1a;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none">Başvuruyu incele</a></p>
