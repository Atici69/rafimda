<?php /** @var array $old @var array $errors @var array $categories */
use Sp\Modules\Vendor\Vendors;
$o = fn(string $k) => is_scalar($old[$k] ?? null) ? (string) $old[$k] : '';
$err = fn(string $k) => isset($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : '';
?>
<p><a href="<?= e(url('/yonetim/saticilar')) ?>">‹ Satıcılar</a></p>
<?php if ($errors): ?><div class="alert alert-error">Formda düzeltilmesi gereken alanlar var.</div><?php endif; ?>
<form class="form" method="post" action="<?= e(url('/yonetim/saticilar/yeni')) ?>"><?= csrf_field() ?>
<div class="layout-2"><div>
<section class="card"><h2>Firma bilgileri</h2>
    <label>Mağaza adı (vitrinde görünür)<input name="name" value="<?= e($o('name')) ?>" required maxlength="190"><?= $err('name') ?></label>
    <label>Şirket türü<select name="type"><?php foreach (Vendors::TYPES as $k => $l): ?><option value="<?= e($k) ?>" <?= $o('type') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><?= $err('type') ?></label>
    <label>Ticari ünvan<input name="legal_name" value="<?= e($o('legal_name')) ?>" required maxlength="255"><?= $err('legal_name') ?></label>
    <div class="grid-2">
        <label>Vergi dairesi<input name="tax_office" value="<?= e($o('tax_office')) ?>" required><?= $err('tax_office') ?></label>
        <label>Vergi no / TC kimlik no<input name="tax_number" value="<?= e($o('tax_number')) ?>" required inputmode="numeric"><?= $err('tax_number') ?></label>
        <label>MERSİS no (varsa)<input name="mersis" value="<?= e($o('mersis')) ?>"></label>
        <label>KEP adresi (varsa)<input name="kep" value="<?= e($o('kep')) ?>"></label>
    </div>
    <label>Ana satış kategorisi<select name="main_category_id"><option value="0">Seçilmedi</option>
        <?php foreach ($categories as $id => $name): ?><option value="<?= (int) $id ?>" <?= $o('main_category_id') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></label>
</section>
<section class="card"><h2>Adres ve iletişim</h2>
    <div class="grid-2">
        <label>Yetkili adı soyadı<input name="contact_name" value="<?= e($o('contact_name')) ?>" required><?= $err('contact_name') ?></label>
        <label>Telefon<input name="phone" value="<?= e($o('phone')) ?>" required><?= $err('phone') ?></label>
        <label>İl<input name="city" value="<?= e($o('city')) ?>" required><?= $err('city') ?></label>
        <label>İlçe<input name="district" value="<?= e($o('district')) ?>" required><?= $err('district') ?></label>
    </div>
    <label>Adres<textarea name="address" rows="2" required><?= e($o('address')) ?></textarea><?= $err('address') ?></label>
</section>
</div><div>
<section class="card"><h2>Hakediş hesabı</h2>
    <label>IBAN<input name="iban" value="<?= e($o('iban')) ?>" required placeholder="TR.."><?= $err('iban') ?></label>
    <label>IBAN sahibi (ticari ünvanla aynı olmalı)<input name="iban_holder" value="<?= e($o('iban_holder')) ?>" required><?= $err('iban_holder') ?></label>
</section>
<section class="card"><h2>Giriş hesabı</h2>
    <label>E-posta (satıcı paneli girişi)<input type="email" name="email" value="<?= e($o('email')) ?>" required><?= $err('email') ?></label>
    <label>Şifre (boş bırakırsanız güçlü bir şifre üretilir ve bir kez gösterilir)<input type="password" name="password" autocomplete="new-password" minlength="10"><?= $err('password') ?></label>
    <label class="check"><input type="checkbox" name="send_mail" value="1" <?= $o('send_mail') === '1' || !$old ? 'checked' : '' ?>> Satıcıya şifre belirleme bağlantısı e-postayla gitsin (3 gün geçerli)</label>
</section>
<section class="card"><h2>Komisyon</h2>
    <p class="muted small">Komisyon satıcıya göre değil, ürünün kategorisine göre kesilir (varsayılan %<?= e(setting('vendor.commission_default', '10') ?: '10') ?>). Oranlar: <a href="<?= e(url('/yonetim/komisyon')) ?>">Pazaryeri › Komisyon oranları</a>. Tek bir ürüne özel oran, ürün sayfasından verilebilir.</p>
    <p class="muted small">Mağaza onaylı açılır, belge istenmez. Satıcı ilk girişte satıcı sözleşmesini kendisi onaylar.</p>
    <button class="btn btn-primary btn-block">Satıcıyı ekle</button>
</section>
</div></div>
</form>
