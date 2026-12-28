<?php /** @var array $v @var string $logo */ ?>
<form class="card form" method="post" enctype="multipart/form-data" action="<?= e(url('/satici-paneli/magaza')) ?>">
    <?= csrf_field() ?>
    <p>Mağaza adı: <strong><?= e($v['name']) ?></strong> · <?= e($v['legal_name']) ?> · Vergi no <?= e($v['tax_number']) ?> · IBAN <?= e($v['iban']) ?></p>
    <p class="muted small">Mağaza adı, ünvan, vergi ve IBAN bilgisi güvenlik için yalnızca Rafımda tarafından değiştirilir.</p>
    <?php if ($logo !== ''): ?><p><img src="<?= e(app()->container->get('media')->url($logo, 'thumb')) ?>" alt="" width="96" height="96"></p><?php endif; ?>
    <label>Logo<input type="file" name="logo" accept="image/jpeg,image/png,image/webp"></label>
    <label>Mağaza tanıtımı (mağaza sayfasında görünür)<textarea name="about" rows="4" maxlength="2000"><?= e($v['about']) ?></textarea></label>
    <div class="grid-2">
        <label>Telefon<input name="phone" value="<?= e($v['phone']) ?>" maxlength="30"></label>
        <label>Kendi ücretsiz kargo sınırınız (TL)<input name="free_shipping_limit" value="<?= (float) $v['free_shipping_limit'] > 0 ? e(number_format((float) $v['free_shipping_limit'], 2, ',', '')) : '' ?>" inputmode="decimal">
            <span class="help">Boş: Rafımda'nın genel sınırı (<?= e(money(setting_float('store.free_shipping_limit'))) ?>)</span></label>
        <label>Varsayılan kargoya veriliş süresi (iş günü)<input name="ship_days" value="<?= (int) $v['ship_days'] ?>" inputmode="numeric">
            <span class="help">Ürün sayfasında tahmini teslim tarihi bu süreyle hesaplanır; ürün bazında değiştirebilirsiniz.</span></label>
        <label>İl<input name="city" value="<?= e($v['city']) ?>" maxlength="60"></label>
        <label>İlçe<input name="district" value="<?= e($v['district']) ?>" maxlength="80"></label>
    </div>
    <label>Adres (iade adresi)<textarea name="address" rows="2" maxlength="1000"><?= e($v['address']) ?></textarea></label>
    <div class="form-actions"><button class="btn btn-primary">Kaydet</button></div>
</form>
