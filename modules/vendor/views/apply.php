<?php
/** @var string $title @var string $canonical @var array $errors @var array $in @var array|null $inviter @var array $categories @var bool $done */
use Sp\Modules\Vendor\Vendors;

$this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'description' => 'Rafımda\'da ücretsiz mağaza aç: aidat yok, yalnızca tamamlanan satıştan komisyon.']);
$val = fn(string $k) => is_scalar($in[$k] ?? null) ? (string) $in[$k] : '';
$err = fn(string $k) => isset($errors[$k]) ? '<span class="field-error" style="color:#c0392b;font-size:13px">' . e($errors[$k]) . '</span>' : '';
$rate = rtrim(rtrim(number_format(\Sp\Modules\Vendor\Commission::defaultRate(), 2, ',', ''), '0'), ',');
?>
<div class="container shop-page narrow">
<?php if ($done): ?>
    <div class="box">
        <h1>Başvurunuz alındı</h1>
        <p><strong><?= e($v['name']) ?></strong> mağazası için başvurunuzu aldık. Belgelerinizi inceleyip sonucu <strong><?= e($v['email']) ?></strong> adresine bildireceğiz.</p>
        <p>Başvurunuzun durumunu satıcı panelinden takip edebilirsiniz.</p>
        <p><a class="btn btn-primary" href="<?= e(url('/satici-paneli/giris')) ?>">Satıcı paneline giriş</a></p>
    </div>
<?php else: ?>
    <form class="box form-stack" method="post" action="<?= e(url('/satici-ol')) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <h1>Rafımda'da satıcı ol</h1>
        <p class="muted">Mağaza açmak ücretsiz. Aidat yok; yalnızca tamamlanan satıştan komisyon alınır (kategoriye göre, genelde %<?= e($rate) ?>). Başvurular şirketler ve şahıs şirketleri için açıktır, her başvuru elle incelenir.</p>
        <?php if ($errors): ?><div class="alert alert-error">Lütfen işaretli alanları düzeltin.</div><?php endif; ?>
        <?php if ($inviter): ?><div class="alert alert-success"><strong><?= e($inviter['name']) ?></strong> davetiyle başvuruyorsunuz.</div><?php endif; ?>

        <h3>Mağaza</h3>
        <label>Mağaza adı (vitrinde görünür)<input name="name" value="<?= e($val('name')) ?>" required maxlength="190"><?= $err('name') ?></label>
        <label>Ana satış kategoriniz
            <select name="main_category_id"><option value="0">Seçin</option>
                <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $val('main_category_id') === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
            </select></label>

        <h3>Firma</h3>
        <label>Şirket türü
            <select name="type" required>
                <?php foreach (Vendors::TYPES as $k => $l): ?><option value="<?= e($k) ?>" <?= $val('type') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select><?= $err('type') ?></label>
        <label>Ticari ünvan (vergi levhasındaki gibi)<input name="legal_name" value="<?= e($val('legal_name')) ?>" required maxlength="255"><?= $err('legal_name') ?></label>
        <div class="grid-2">
            <label>Vergi dairesi<input name="tax_office" value="<?= e($val('tax_office')) ?>" required maxlength="120"><?= $err('tax_office') ?></label>
            <label>Vergi no (şahıs şirketinde TC kimlik no)<input name="tax_number" value="<?= e($val('tax_number')) ?>" required inputmode="numeric" maxlength="11"><?= $err('tax_number') ?></label>
            <label>MERSİS no (varsa)<input name="mersis" value="<?= e($val('mersis')) ?>" inputmode="numeric" maxlength="20"></label>
            <label>KEP adresi (varsa)<input name="kep" value="<?= e($val('kep')) ?>" maxlength="190"></label>
        </div>

        <h3>İletişim</h3>
        <div class="grid-2">
            <label>Yetkili adı soyadı<input name="contact_name" value="<?= e($val('contact_name')) ?>" required maxlength="160" autocomplete="name"><?= $err('contact_name') ?></label>
            <label>Telefon<input type="tel" name="phone" value="<?= e($val('phone')) ?>" required maxlength="30" autocomplete="tel"><?= $err('phone') ?></label>
            <label>İl<input name="city" value="<?= e($val('city')) ?>" required maxlength="60"><?= $err('city') ?></label>
            <label>İlçe<input name="district" value="<?= e($val('district')) ?>" required maxlength="80"><?= $err('district') ?></label>
        </div>
        <label>Adres<textarea name="address" rows="2" required maxlength="1000"><?= e($val('address')) ?></textarea><?= $err('address') ?></label>

        <h3>Ödeme bilgisi</h3>
        <p class="muted small">Hakedişleriniz bu hesaba gönderilir. Hesap firmanın ünvanına kayıtlı olmalı.</p>
        <div class="grid-2">
            <label>IBAN<input name="iban" value="<?= e($val('iban')) ?>" required maxlength="34" placeholder="TR00 0000 0000 0000 0000 0000 00"><?= $err('iban') ?></label>
            <label>Hesap sahibi<input name="iban_holder" value="<?= e($val('iban_holder')) ?>" required maxlength="255"><?= $err('iban_holder') ?></label>
        </div>

        <h3>Belgeler</h3>
        <p class="muted small">PDF, JPG ya da PNG, en fazla 5 MB. Belgeleriniz yalnızca başvuru incelemesi için saklanır.</p>
        <?php foreach (Vendors::DOCUMENTS as $k => $l): ?>
            <label><?= e($l) ?><?= in_array($k, Vendors::REQUIRED_DOCUMENTS, true) ? '' : ' (isteğe bağlı)' ?>
                <input type="file" name="<?= e($k) ?>" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" <?= in_array($k, Vendors::REQUIRED_DOCUMENTS, true) ? 'required' : '' ?>><?= $err('doc_' . $k) ?></label>
        <?php endforeach; ?>

        <h3>Satıcı paneli girişi</h3>
        <label>E-posta (panel girişi ve bildirimler)<input type="email" name="email" value="<?= e($val('email')) ?>" required maxlength="190" autocomplete="email"><?= $err('email') ?></label>
        <div class="grid-2">
            <label>Şifre (en az 10 karakter)<input type="password" name="password" required minlength="10" autocomplete="new-password"><?= $err('password') ?></label>
            <label>Şifre tekrar<input type="password" name="password_confirm" required minlength="10" autocomplete="new-password"><?= $err('password_confirm') ?></label>
        </div>
        <label>Davet kodu (varsa)<input name="invite" value="<?= e($val('invite')) ?>" maxlength="16" autocomplete="off"><?= $err('invite') ?></label>

        <label class="check"><input type="checkbox" name="accept_contract" value="1" required> <span><a href="<?= e(url('/sayfa/satici-sozlesmesi')) ?>" target="_blank" rel="noopener">Satıcı sözleşmesini</a> okudum, kabul ediyorum.</span></label><?= $err('accept_contract') ?>
        <label class="check"><input type="checkbox" name="accept_kvkk" value="1" required> <span><a href="<?= e(url('/sayfa/gizlilik-ve-kvkk')) ?>" target="_blank" rel="noopener">Aydınlatma metnini</a> okudum.</span></label><?= $err('accept_kvkk') ?>
        <button class="btn btn-primary btn-block">Başvuruyu gönder</button>
        <p class="muted small">Zaten satıcı mısınız? <a href="<?= e(url('/satici-paneli/giris')) ?>">Satıcı paneline giriş yapın</a></p>
    </form>
<?php endif; ?>
</div>
