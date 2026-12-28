<?php /** @var array $c @var int $others */ ?>
<div class="layout-2">
<div>
    <section class="card">
        <div class="card-head"><h2><?= e($c['number']) ?> · <?= e($c['reason_label']) ?></h2><span class="badge"><?= e($c['status_label']) ?><?= $c['overdue'] ? ' · süre doldu' : '' ?></span></div>
        <p>Ürün: <?php if ($c['product_slug']): ?><a href="<?= e(url('/urun/' . $c['product_slug'])) ?>" target="_blank" rel="noopener"><?= e($c['product_name']) ?></a> (<a href="<?= e(url('/yonetim/urunler/' . $c['product_id'])) ?>">düzenle</a>)<?php else: ?>silinmiş<?php endif; ?>
            <?= $c['product_active'] ? '' : ' · yayında değil' ?><br>Satıcı: <a href="<?= e(url('/yonetim/saticilar/' . $c['vendor_id'])) ?>"><?= e($c['vendor_name']) ?></a> · bu satıcıya ait diğer şikâyet: <?= $others ?></p>
        <p>Bildiren: <?= e($c['name'] ?: '-') ?> · <?= e($c['email']) ?> · <?= e(date('d.m.Y H:i', strtotime((string) $c['created_at']))) ?></p>
        <p style="background:#f5f8fc;padding:10px 14px;border-radius:8px"><?= nl2br(e($c['detail'])) ?></p>
        <?php if ($c['file_path'] !== ''): ?><p><a href="<?= e(url('/yonetim/sikayetler/' . $c['id'] . '/dosya')) ?>" target="_blank" rel="noopener">Ek dosyayı aç</a></p><?php endif; ?>
        <?php if ($c['seller_response'] !== ''): ?><h3>Satıcının yanıtı</h3><p style="background:#fff4ec;padding:10px 14px;border-radius:8px"><?= nl2br(e($c['seller_response'])) ?></p><?php endif; ?>
        <?php if ($c['admin_note'] !== ''): ?><h3>Karar</h3><p><?= nl2br(e($c['admin_note'])) ?></p><?php endif; ?>
    </section>
</div>
<aside>
    <?php if ($c['status'] === 'open' && !$c['is_platform']): ?>
    <form class="card form" method="post" action="<?= e(url('/yonetim/sikayetler/' . $c['id'] . '/ilet')) ?>"><?= csrf_field() ?>
        <h2>Satıcıya ilet</h2>
        <p class="help">Satıcı <?= \Sp\Modules\Vendor\Complaints::responseDays() ?> iş günü içinde panelden yanıt verir. Bildirenin e-postası satıcıya gösterilmez.</p>
        <label>Satıcıya not (isteğe bağlı)<textarea name="note" rows="2"></textarea></label>
        <button class="btn btn-primary btn-block">Satıcıya ilet</button>
    </form>
    <?php endif; ?>
    <?php if (!in_array($c['status'], ['resolved', 'rejected'], true)): ?>
    <form class="card form" method="post" action="<?= e(url('/yonetim/sikayetler/' . $c['id'] . '/karar')) ?>"><?= csrf_field() ?>
        <h2>Karar</h2>
        <label class="check"><input type="radio" name="decision" value="upheld" required> Haklı</label>
        <label class="check"><input type="radio" name="decision" value="rejected"> Yerinde değil</label>
        <label class="check"><input type="checkbox" name="remove_product" value="1"> Haklıysa ürünü yayından kaldır</label>
        <label>Açıklama (bildirene gönderilir)<textarea name="note" rows="3" required></textarea></label>
        <button class="btn btn-block">Kararı kaydet</button>
    </form>
    <?php endif; ?>
</aside>
</div>
