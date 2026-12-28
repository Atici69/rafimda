<?php /** @var array $c @var string $note */ ?>
<p><strong><?= e($c['product_name']) ?></strong> ürününüz hakkında bir şikâyet geldi (no: <?= e($c['number']) ?>, konu: <?= e($c['reason_label']) ?>).</p>
<p style="background:#f0f4f9;padding:10px 14px"><?= nl2br(e($c['detail'])) ?></p>
<?php if ($note !== ''): ?><p><strong>Rafımda'nın notu:</strong> <?= nl2br(e($note)) ?></p><?php endif; ?>
<p>Lütfen <strong><?= e(date('d.m.Y', strtotime((string) $c['seller_due_at']))) ?></strong> tarihine kadar satıcı panelinden yanıt verin. Yanıt gelmezse karar elimizdeki bilgilere göre verilir.</p>
<p><a href="<?= e(url('/satici-paneli/sikayetler/' . $c['id'])) ?>" style="display:inline-block;background:#f27a1a;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none">Yanıtla</a></p>
