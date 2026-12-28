<?php /** @var string $mode @var array $flash @var string $back @var string|null $token */ ?><!doctype html>
<html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title>Satıcı paneli · <?= e(setting('site.name', 'Rafımda')) ?></title>
<link rel="stylesheet" href="<?= e(asset('modules/system/assets/admin.css')) ?>"></head>
<body class="adm-login">
<?php $action = ['login' => '/satici-paneli/giris', 'forgot' => '/satici-paneli/sifremi-unuttum', 'reset' => '/satici-paneli/sifre-yenile/' . ($token ?? ''), 'otp' => '/satici-paneli/dogrulama'][$mode]; ?>
<form class="login-card" method="post" action="<?= e(url($action)) ?>">
    <?= csrf_field() ?>
    <?php $logo = brand_logo(); ?>
    <div class="login-brand">
        <?php if ($logo): ?><img src="<?= e($logo) ?>" alt="<?= e(setting('site.name', 'Rafımda')) ?>"><?php else: ?><span class="adm-logo">R</span><b><?= e(setting('site.name', 'Rafımda')) ?></b><?php endif; ?>
        <h1><?= ['login' => 'Satıcı paneline giriş', 'forgot' => 'Şifremi unuttum', 'reset' => 'Yeni şifre', 'otp' => 'Giriş kodu'][$mode] ?></h1>
    </div>
    <?php foreach ($flash as $f): ?><div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div><?php endforeach; ?>
    <?php if ($mode === 'login'): ?>
        <input type="hidden" name="donus" value="<?= e($back) ?>">
        <label>E-posta<input type="email" name="email" autocomplete="username" required autofocus></label>
        <label>Şifre<input type="password" name="password" autocomplete="current-password" required></label>
        <button class="btn btn-primary btn-block" type="submit">Giriş yap</button>
        <p class="login-foot"><a href="<?= e(url('/satici-paneli/sifremi-unuttum')) ?>">Şifremi unuttum</a> · <a href="<?= e(url('/satici-ol')) ?>">Satıcı ol</a></p>
    <?php elseif ($mode === 'otp'): ?>
        <label>6 haneli kod<input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus></label>
        <button class="btn btn-primary btn-block" type="submit">Doğrula</button>
        <p class="login-foot">Kod 10 dakika geçerli. Gelmediyse <a href="<?= e(url('/satici-paneli/giris')) ?>">yeniden giriş yapın</a>.</p>
    <?php elseif ($mode === 'forgot'): ?>
        <label>E-posta<input type="email" name="email" autocomplete="username" required autofocus></label>
        <button class="btn btn-primary btn-block" type="submit">Yenileme bağlantısı gönder</button>
        <p class="login-foot"><a href="<?= e(url('/satici-paneli/giris')) ?>">← Girişe dön</a></p>
    <?php else: ?>
        <label>Yeni şifre (en az 10 karakter)<input type="password" name="password" minlength="10" autocomplete="new-password" required autofocus></label>
        <label>Yeni şifre tekrar<input type="password" name="password_confirm" minlength="10" autocomplete="new-password" required></label>
        <button class="btn btn-primary btn-block" type="submit">Şifreyi kaydet</button>
    <?php endif; ?>
</form>
</body></html>
