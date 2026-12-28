<?php /** @var array $v */ ?>
<p>Merhaba <?= e($v['contact_name']) ?>,</p>
<p><strong><?= e($v['name']) ?></strong> mağazası için satıcı başvurunuzu aldık. Belgelerinizi inceleyip sonucu bu adrese e-postayla bildireceğiz.</p>
<p>Başvurunuzun durumunu satıcı panelinden de görebilirsiniz.</p>
<p><a href="<?= e(url('/satici-paneli')) ?>" style="display:inline-block;background:#f27a1a;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none">Satıcı paneli</a></p>
