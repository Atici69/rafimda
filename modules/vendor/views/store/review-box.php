<?php /** @var array $o @var array $packages */ ?>
<section class="card order-seller-review">
    <h2>Satıcıyı değerlendirin</h2>
    <?php foreach ($packages as $pk): ?>
    <form method="post" action="<?= e(url('/siparis/' . $o['track_token'] . '/satici-degerlendir')) ?>" style="border-top:1px solid #eef2f7;padding:10px 0"><?= csrf_field() ?>
        <input type="hidden" name="vendor_order_id" value="<?= (int) $pk['id'] ?>">
        <p><strong><?= e($pk['vendor_name']) ?></strong> <span class="muted small">(paket <?= e($pk['number']) ?>)</span></p>
        <fieldset class="stars" style="border:0;padding:0;margin:0 0 6px"><legend class="small">Puanınız</legend>
            <?php for ($i = 5; $i >= 1; $i--): ?><label style="margin-right:8px"><input type="radio" name="rating" value="<?= $i ?>" required> <?= $i ?> ★</label><?php endfor; ?>
        </fieldset>
        <label class="small">Yorumunuz (isteğe bağlı)<textarea name="comment" rows="2" maxlength="1000" placeholder="Paketleme, kargo hızı, iletişim…"></textarea></label>
        <button class="btn btn-light">Gönder</button>
    </form>
    <?php endforeach; ?>
</section>
