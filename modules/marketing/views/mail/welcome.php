<?php /** @var array $c */
$v = (float) $c['value'];
$what = $c['type'] === 'percent' ? '%' . rtrim(rtrim(number_format($v, 2, ',', ''), '0'), ',') . ' indirim' : ($c['type'] === 'free_shipping' ? 'ücretsiz kargo' : money($v) . ' indirim'); ?>
<p><?= e(setting('site.name', 'Rafımda')) ?>'ya hoş geldiniz!</p>
<p>İlk siparişinizde <strong><?= e($what) ?></strong> için sepette bu kodu kullanın:</p>
<p style="font-size:22px;font-weight:700;letter-spacing:2px"><?= e($c['code']) ?></p>
<?php if ((float) $c['min_total'] > 0): ?><p>En az <?= e(money((float) $c['min_total'])) ?> tutarındaki siparişlerde geçerlidir.</p><?php endif; ?>
<?php if ($c['ends_at']): ?><p>Son kullanma: <?= e(date('d.m.Y', strtotime((string) $c['ends_at']))) ?></p><?php endif; ?>
<p><a href="<?= e(url('/')) ?>">Alışverişe başlayın</a></p>
