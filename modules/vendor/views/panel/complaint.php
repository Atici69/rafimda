<?php /** @var array $c */ ?>
<section class="card">
    <div class="card-head"><h2><?= e($c['number']) ?> · <?= e($c['reason_label']) ?></h2><span class="badge"><?= e($c['status_label']) ?></span></div>
    <p>Ürün: <?= e($c['product_name']) ?></p>
    <p style="background:#f5f8fc;padding:10px 14px;border-radius:8px"><?= nl2br(e($c['detail'])) ?></p>
    <?php if ($c['seller_response'] !== ''): ?><h3>Yanıtınız</h3><p><?= nl2br(e($c['seller_response'])) ?></p><?php endif; ?>
    <?php if ($c['admin_note'] !== '' && in_array($c['status'], ['resolved', 'rejected'], true)): ?><h3>Karar</h3><p><?= nl2br(e($c['admin_note'])) ?></p><?php endif; ?>
</section>
<?php if ($c['status'] === 'forwarded'): ?>
<form class="card form" method="post" action="<?= e(url('/satici-paneli/sikayetler/' . $c['id'])) ?>"><?= csrf_field() ?>
    <h2>Yanıtınız</h2>
    <p class="help">Son tarih: <?= e(date('d.m.Y', strtotime((string) $c['seller_due_at']))) ?>. Fatura, marka yetki belgesi gibi kanıtlarınızı açıklayın; gerekirse Rafımda sizden belge ister.</p>
    <label>Açıklama<textarea name="response" rows="5" required minlength="10" maxlength="4000"></textarea></label>
    <button class="btn btn-primary">Yanıtı gönder</button>
</form>
<?php endif; ?>
