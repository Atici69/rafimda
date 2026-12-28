<?php /** @var array $o @var array $items */ use Sp\Modules\Vendor\Cancellations; ?>
<details class="box">
    <summary><strong>Kargoya verilmemiş ürünleri iptal et</strong></summary>
    <form method="post" action="<?= e(url('/siparis/' . $o['track_token'] . '/iptal')) ?>" class="form-stack" onsubmit="return confirm('Seçtiğiniz ürünler iptal edilsin mi?')">
        <?= csrf_field() ?>
        <?php foreach ($items as $i): ?><label class="check"><input type="checkbox" name="items[]" value="<?= (int) $i['id'] ?>"> <?= e($i['name']) ?><?= $i['variant_label'] ? ' (' . e($i['variant_label']) . ')' : '' ?> × <?= (int) $i['qty'] ?></label><?php endforeach; ?>
        <label>Sebep<select name="reason" required><option value="">Seçin</option><?php foreach (Cancellations::CUSTOMER_REASONS as $rs): ?><option><?= e($rs) ?></option><?php endforeach; ?></select></label>
        <button class="btn btn-light">Seçilenleri iptal et</button>
        <p class="muted small">Kargoya verilen ürünleri teslim aldıktan sonra iade isteyebilirsiniz.</p>
    </form>
</details>
