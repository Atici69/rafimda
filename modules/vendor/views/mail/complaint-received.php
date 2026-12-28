<?php /** @var array $c */ ?>
<p>Merhaba<?= $c['name'] !== '' ? ' ' . e($c['name']) : '' ?>,</p>
<p><strong><?= e($c['product_name']) ?></strong> ürünü için şikâyetinizi aldık (no: <?= e($c['number']) ?>, konu: <?= e($c['reason_label']) ?>).</p>
<p>İnceleyip sonucu bu adrese bildireceğiz. Gerekirse satıcıdan da açıklama isteyeceğiz.</p>
