<?php /** @var array $v */ ?>
<p>Merhaba <?= e($v['contact_name']) ?>,</p>
<p><strong><?= e($v['name']) ?></strong> mağazanız askıya alındı ve ürünleriniz vitrinden kaldırıldı. Sebep:</p>
<p style="background:#fff4ec;border-left:4px solid #f27a1a;padding:10px 14px"><?= nl2br(e($v['status_reason'])) ?></p>
<p>Devam eden siparişlerinizi satıcı panelinden tamamlayabilirsiniz. Sorunuz olursa bu e-postayı yanıtlayın.</p>
