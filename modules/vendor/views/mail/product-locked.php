<?php /** @var array $p @var string $reason */ ?>
<p><strong><?= e($p['name']) ?></strong> ürününüz Rafımda tarafından satıştan kaldırıldı ve kilitlendi.</p>
<p>Sebep: <?= e($reason) ?></p>
<p>Kilitli ürün düzenlenemez. Ürünü düzelttiyseniz ya da kaldırmanın yerinde olmadığını düşünüyorsanız, ürün sayfasından belgenizle kilit açma talebi gönderebilirsiniz. <a href="<?= e(url('/satici-paneli/urunler/' . $p['id'])) ?>">Ürünü açın</a></p>
