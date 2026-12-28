<?php /** @var array $subs @var array $carriers */
use Sp\Modules\Vendor\Split;
?>
<section class="card">
    <h2>Satıcı paketleri (<?= count($subs) ?>)</h2>
    <?php foreach ($subs as $vo): ?>
        <div style="border-top:1px solid #e3e9f1;padding:10px 0">
            <p><strong><?= e($vo['number']) ?></strong> · <a href="<?= e(url('/yonetim/saticilar/' . $vo['vendor_id'])) ?>"><?= e($vo['vendor_name']) ?></a> ·
                <span class="badge"><?= e($vo['status_label']) ?></span>
                <?php if ($vo['tracking_number'] !== ''): ?> · <?= e($vo['carrier']) ?> <?= e($vo['tracking_number']) ?><?php endif; ?></p>
            <p class="small"><?php foreach ($vo['items'] as $i): ?><?= e($i['name']) ?> ×<?= (int) $i['qty'] ?> (%<?= e(rtrim(rtrim(number_format((float) $i['commission_rate'], 2, ',', ''), '0'), ',')) ?>)<br><?php endforeach; ?>
                Ürün <?= e(money((float) $vo['items_total'])) ?> · kargo <?= e(money((float) $vo['shipping_total'])) ?> · komisyon <?= e(money((float) $vo['commission_total'])) ?> · kargo bedeli <?= e(money((float) $vo['cargo_cost'])) ?> · <strong>hakediş <?= e(money((float) $vo['net_total'])) ?></strong></p>
            <?php if (!in_array($vo['status'], ['cancelled', 'refunded'], true)): ?>
            <form class="inline-form" method="post" action="<?= e(url('/yonetim/paketler/' . $vo['id'])) ?>"><?= csrf_field() ?>
                <select name="status"><?php foreach (Split::STATUSES as $k => $l): ?><option value="<?= e($k) ?>" <?= $vo['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
                <select name="carrier"><option value="">Kargo</option><?php foreach ($carriers as $k => $l): ?><option value="<?= e((string) $k) ?>" <?= $vo['carrier'] === (string) $k ? 'selected' : '' ?>><?= e((string) $l) ?></option><?php endforeach; ?></select>
                <input name="tracking_number" value="<?= e($vo['tracking_number']) ?>" placeholder="Takip no" size="12">
                <?php if (!$vo['is_platform'] && !in_array($vo['status'], ['delivered'], true)): ?><input name="cargo_cost" placeholder="Kargo bedeli" size="8" inputmode="decimal"><?php endif; ?>
                <input name="note" placeholder="Not" size="14">
                <button class="btn btn-sm">Güncelle</button>
            </form>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</section>
