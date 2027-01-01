<?php /** @var array $old */ $o = fn($k) => (string) ($old[$k] ?? ''); ?>
<section class="card" style="max-width:640px">
    <h2>Müşteri ekle</h2>
    <form class="form" method="post" action="<?= e(url('/yonetim/musteriler/yeni')) ?>"><?= csrf_field() ?>
        <div class="grid-2"><label>Ad<input name="first_name" required maxlength="80" value="<?= e($o('first_name')) ?>"></label>
            <label>Soyad<input name="last_name" required maxlength="80" value="<?= e($o('last_name')) ?>"></label></div>
        <label>E-posta<input type="email" name="email" required value="<?= e($o('email')) ?>"></label>
        <label>Telefon (isteğe bağlı)<input name="phone" inputmode="tel" value="<?= e($o('phone')) ?>"></label>
        <label>Şifre (isteğe bağlı, en az 8 karakter)<input type="password" name="password" autocomplete="new-password" minlength="8"></label>
        <label class="check"><input type="checkbox" name="send_link" value="1" checked> Müşteriye şifresini belirlemesi için e-posta gönder</label>
        <p class="small muted">Şifre boş bırakılırsa rastgele bir şifre konur; müşteri e-postadaki bağlantıyla kendi şifresini belirler. Kampanya iletisi izni yönetimden verilmez, müşteri hesabından kendisi verir.</p>
        <div class="form-actions"><button class="btn btn-primary">Müşteriyi ekle</button> <a class="btn btn-light" href="<?= e(url('/yonetim/musteriler')) ?>">Vazgeç</a></div>
    </form>
</section>
