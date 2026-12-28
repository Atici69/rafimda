<?php /** @var array $p @var int $id @var string $message */ ?>
<p><strong><?= e($p['name']) ?></strong> ürünü için kilit açma talebi geldi.</p>
<p style="white-space:pre-line"><?= e($message) ?></p>
<p><a href="<?= e(url('/yonetim/satici-urunleri/talepler')) ?>">Talepleri açın</a></p>
