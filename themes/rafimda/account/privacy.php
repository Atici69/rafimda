<?php /** @var array $customer */ $this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'noindex' => true]); ?>
<div class="container shop-page">
    <h1>Kişisel verilerim</h1>
    <?= $this->insert('account/_nav', ['active' => '/hesabim/verilerim']) ?>
    <div class="box" style="max-width:680px">
        <h2>Verilerimi indir</h2>
        <p class="muted">Hesap bilgileriniz, adresleriniz, siparişleriniz, favorileriniz, yorum ve sorularınız ile ileti izinleriniz tek bir dosya (JSON) olarak iner. Bu, KVKK'nın 11. maddesindeki bilgi talebi hakkınızdır.</p>
        <form method="post" action="<?= e(url('/hesabim/verilerim/indir')) ?>"><?= csrf_field() ?><button class="btn btn-light">Verilerimi indir</button></form>
    </div>
    <div class="box form-stack" style="max-width:680px;margin-top:16px">
        <h2>Hesabımı sil</h2>
        <p class="muted">Adınız, e-postanız, telefonunuz, adresleriniz, favorileriniz ve ileti izinleriniz silinir; yorumlarınız "Silinmiş üye" adıyla kalır. Siparişlerinizin fatura ve sipariş kayıtları vergi mevzuatı gereği yasal süre boyunca saklanır. Teslim edilmemiş siparişiniz ya da sonuçlanmamış iade talebiniz varsa önce onların tamamlanması gerekir. Bu işlem geri alınamaz.</p>
        <form class="form-stack" method="post" action="<?= e(url('/hesabim/verilerim/sil')) ?>"><?= csrf_field() ?>
            <label>Şifreniz<input type="password" name="password" required autocomplete="current-password"></label>
            <label>Onay için SİL yazın<input name="confirm" required autocomplete="off"></label>
            <button class="btn btn-danger">Hesabımı kalıcı olarak sil</button>
        </form>
    </div>
</div>
