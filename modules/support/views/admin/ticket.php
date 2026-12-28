<?php /** @var array $t @var array $messages @var array|null $order @var array|null $vendor */ use Sp\Modules\Support\Support;
$cats = $t['kind'] === 'seller' ? Support::SELLER_CATEGORIES : Support::CUSTOMER_CATEGORIES; ?>
<section class="card">
    <p><strong><?= e($t['subject']) ?></strong> · <?= e($cats[$t['category']] ?? '') ?> · <?= e(Support::STATUSES[$t['status']] ?? $t['status']) ?><?= $t['priority'] === 'high' ? ' · <span class="badge badge-err">Öncelikli</span>' : '' ?></p>
    <p class="small"><?= $t['kind'] === 'seller' ? 'Satıcı: ' . ($vendor ? '<a href="' . e(url('/yonetim/saticilar/' . $vendor['id'])) . '">' . e($vendor['name']) . '</a>' : '-') . ' · ' : 'Müşteri · ' ?><?= e($t['name']) ?> · <?= e($t['email']) ?>
        <?php if ($order): ?> · Sipariş <a href="<?= e(url('/yonetim/siparisler/' . $order['id'])) ?>"><?= e($order['number']) ?></a> (<?= e(money((float) $order['grand_total'])) ?>)<?php endif; ?></p>
</section>
<?= $this->insert('support::thread', ['messages' => $messages, 'base' => '/yonetim/destek/' . $t['id'], 'staff' => true]) ?>
<section class="card"><form class="form" method="post" action="<?= e(url('/yonetim/destek/' . $t['id'])) ?>" enctype="multipart/form-data"><?= csrf_field() ?>
    <label>Yanıt<textarea name="body" rows="5" maxlength="5000"></textarea></label>
    <label><input type="checkbox" name="internal" value="1"> İç not (müşteriye gitmez)</label>
    <div class="grid-2"><label>Durum<select name="status"><option value="">Yanıtla: "Yanıtlandı"</option><?php foreach (Support::STATUSES as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></label>
        <label>Öncelik<select name="priority"><option value="">Değiştirme</option><option value="normal">Normal</option><option value="high">Öncelikli</option></select></label></div>
    <label>Ek (isteğe bağlı)<input type="file" name="files[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf"></label>
    <div class="form-actions"><button class="btn btn-primary">Kaydet</button></div>
</form></section>
