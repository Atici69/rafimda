<?php /** @var array $v @var bool $reopened */ ?>
<p>Merhaba <?= e($v['contact_name']) ?>,</p>
<?php if (!empty($reopened)): ?>
<p><strong><?= e($v['name']) ?></strong> mağazanız yeniden açıldı. Ürünleriniz vitrine döndü.</p>
<?php else: ?>
<p>Başvurunuz onaylandı, <strong><?= e($v['name']) ?></strong> mağazanız açıldı. Satıcı panelinden ürünlerinizi ekleyebilir, siparişlerinizi yönetebilirsiniz.</p>
<p>Ürünleriniz onaydan geçtikten sonra vitrinde görünür. Komisyon yalnızca tamamlanan satışlardan alınır.</p>
<?php endif; ?>
<p><a href="<?= e(url('/satici-paneli')) ?>" style="display:inline-block;background:#f27a1a;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none">Satıcı paneline git</a></p>
