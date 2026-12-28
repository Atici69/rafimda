<?php /** @var array $a */ ?>
<?php if ($a['status'] === 'accepted'): ?>
<p><strong><?= e($a['product_name']) ?></strong> ürününüzün kilidi kaldırıldı ve ürün yeniden yayında.<?= $a['admin_note'] !== '' ? ' Not: ' . e($a['admin_note']) : '' ?></p>
<?php else: ?>
<p><strong><?= e($a['product_name']) ?></strong> ürünü için kilit açma talebiniz kabul edilmedi.</p>
<p>Gerekçe: <?= e($a['admin_note']) ?></p>
<p>Yeni bir belgeyle tekrar talep gönderebilir, ürünü arşive alabilir ya da hiç satılmadıysa silebilirsiniz.</p>
<?php endif; ?>
<p><a href="<?= e(url('/satici-paneli/urunler/' . $a['product_id'])) ?>">Ürünü açın</a></p>
