<?php /** @var array $customer */ $this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'noindex' => true]);
$cs = app()->container->has('consents') ? app()->container->get('consents') : null;
$emailOn = $cs ? $cs->allowed('email', (string) $customer['email']) : (bool) $customer['marketing_consent'];
$smsOn = $cs ? $cs->allowed('sms', (string) $customer['phone']) : (bool) $customer['marketing_consent']; ?>
<div class="container shop-page">
    <h1>Bildirim tercihlerim</h1>
    <?= $this->insert('account/_nav', ['active' => '/hesabim/bildirimler']) ?>
    <form class="box form-stack" method="post" action="<?= e(url('/hesabim/bildirimler')) ?>" style="max-width:620px"><?= csrf_field() ?>
        <p class="muted">Sipariş, kargo, iade ve hesap güvenliğiyle ilgili bilgilendirmeler her zaman gönderilir; bunlar ticari ileti değildir.</p>
        <fieldset class="consents"><legend>Kampanya ve fırsatlar</legend>
            <label class="check"><input type="checkbox" name="consent_email" value="1" <?= $emailOn ? 'checked' : '' ?>> <span>E-posta ile</span></label>
            <label class="check"><input type="checkbox" name="consent_sms" value="1" <?= $smsOn ? 'checked' : '' ?> <?= $customer['phone'] === '' ? 'disabled' : '' ?>> <span>SMS ile<?= $customer['phone'] === '' ? ' (önce Bilgilerim sayfasından telefon ekleyin)' : '' ?></span></label>
            <p class="small muted">İzinleriniz İleti Yönetim Sistemi'ne (İYS) bildirilir; dilediğiniz zaman buradan ya da iletideki bağlantıdan geri alabilirsiniz.</p>
        </fieldset>
        <fieldset class="consents"><legend>Sipariş bildirimleri</legend>
            <label class="check"><input type="checkbox" name="notify_order_sms" value="1" <?= !isset($customer['notify_order_sms']) || !empty($customer['notify_order_sms']) ? 'checked' : '' ?>> <span>Sipariş, kargo ve iade durumunu SMS ile de bildir</span></label>
            <p class="small muted">E-posta bildirimleri her zaman gönderilir.</p>
        </fieldset>
        <fieldset class="consents"><legend>Favorilerim</legend>
            <label class="check"><input type="checkbox" name="notify_price_drop" value="1" <?= !empty($customer['notify_price_drop']) ? 'checked' : '' ?>> <span>Favorimdeki ürünün fiyatı düşünce e-posta gönder</span></label>
        </fieldset>
        <button class="btn btn-primary">Kaydet</button>
    </form>
</div>
