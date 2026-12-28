<?php /** @var array $c @var bool|null $seller */ ?>
<?php if (!empty($seller)): ?>
<p><strong><?= e($c['product_name']) ?></strong> ürününüz hakkındaki <?= e($c['number']) ?> numaralı şikâyet haklı bulundu.<?= $c['product_removed'] ? ' Ürün yayından kaldırıldı.' : '' ?></p>
<?php else: ?>
<p>Merhaba<?= $c['name'] !== '' ? ' ' . e($c['name']) : '' ?>,</p>
<p><?= e($c['number']) ?> numaralı şikâyetiniz sonuçlandı: <strong><?= $c['status'] === 'resolved' ? 'haklı bulundu' : 'yerinde bulunmadı' ?></strong>.<?= $c['product_removed'] ? ' Ürün yayından kaldırıldı.' : '' ?></p>
<?php endif; ?>
<p style="background:#f0f4f9;padding:10px 14px"><?= nl2br(e($c['admin_note'])) ?></p>
<p>Bildiriminiz için teşekkür ederiz.</p>
