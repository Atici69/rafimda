<?php /** @var array $c */ ?>
<p>Şikâyet <strong><?= e($c['number']) ?></strong> · <?= e($c['status_label']) ?></p>
<p>Ürün: <?= e($c['product_name']) ?> · Satıcı: <?= e($c['vendor_name']) ?><br>Konu: <?= e($c['reason_label']) ?></p>
<p style="background:#f0f4f9;padding:10px 14px"><?= nl2br(e($c['detail'])) ?></p>
<?php if ($c['seller_response'] !== ''): ?><p><strong>Satıcının yanıtı:</strong><br><?= nl2br(e($c['seller_response'])) ?></p><?php endif; ?>
<p><a href="<?= e(url('/yonetim/sikayetler/' . $c['id'])) ?>" style="display:inline-block;background:#f27a1a;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none">Şikâyeti aç</a></p>
