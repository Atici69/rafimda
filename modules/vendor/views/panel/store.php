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
        <label class="span-2">Ürün sayfasında görünecek kargo notunuz<input name="ship_note" value="<?= e((string) ($v['ship_note'] ?? '')) ?>" maxlength="255" placeholder="ör. Saat 14:00'e kadar verilen siparişler aynı gün kargoda">
            <span class="help">Kısa ve doğru tutun; müşteri bu nota göre sipariş verir.</span></label>
        <label>İl<input name="city" value="<?= e($v['city']) ?>" maxlength="60"></label>
        <label>İlçe<input name="district" value="<?= e($v['district']) ?>" maxlength="80"></label>
        <fieldset class="span-2"><legend>İade adresi (müşterinin iade ürünü göndereceği yer)</legend>
            <p class="help">Boş bırakırsanız şirket adresiniz kullanılır.</p>
            <div class="grid-2">
                <label>Teslim alacak kişi ya da birim<input name="return_name" value="<?= e((string) ($v['return_name'] ?? '')) ?>" maxlength="160"></label>
                <label>Telefon<input name="return_phone" value="<?= e((string) ($v['return_phone'] ?? '')) ?>" maxlength="30"></label>
                <label>İl<input name="return_city" value="<?= e((string) ($v['return_city'] ?? '')) ?>" maxlength="60"></label>
                <label>İlçe<input name="return_district" value="<?= e((string) ($v['return_district'] ?? '')) ?>" maxlength="80"></label>
                <label class="span-2">Adres<textarea name="return_address" rows="2" maxlength="1000"><?= e((string) ($v['return_address'] ?? '')) ?></textarea></label>
            </div>
        </fieldset>
    </div>
    <label>Adres (iade adresi)<textarea name="address" rows="2" maxlength="1000"><?= e($v['address']) ?></textarea></label>
    <fieldset><legend>Tatil modu</legend>
        <label class="check"><input type="checkbox" name="vacation" value="1" <?= !empty($v['vacation_until']) ? 'checked' : '' ?>> Mağazamı geçici olarak kapat</label>
        <div class="grid-2">
            <label>Hangi güne kadar (o gün dahil)<input type="date" name="vacation_until" value="<?= e((string) ($v['vacation_until'] ?? '')) ?>" min="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d', strtotime('+60 days'))) ?>"></label>
            <label>Müşterilere not<input name="vacation_note" value="<?= e((string) ($v['vacation_note'] ?? '')) ?>" maxlength="255" placeholder="Ör. yıllık izindeyiz"></label>
        </div>
        <p class="muted small">Tatilde ürünleriniz satışta görünmez, mağaza sayfanızda not yazar. Süre bitince ürünler kendiliğinden satışa döner. Bekleyen siparişlerinizi tatilden önce kargolayın.</p>
    </fieldset>
    <div class="form-actions"><button class="btn btn-primary">Kaydet</button></div>
</form>
