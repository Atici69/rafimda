<?php /** @var array $rows @var array $log @var string $optout */
use Sp\Modules\Crm\Sms\Sms; ?>
<p class="muted">SMS'ler açık işaretlediğiniz firmalarla, sıra numarası küçükten büyüğe denenir: ilk firma gönderemezse (bakiye bitti, başlık onaysız, bağlantı hatası) sıradakine geçilir. Satıcı giriş kodları ve bilgilendirme mesajları ticari ileti sayılmaz; kampanya SMS'leri İYS'ye ticari ileti olarak bildirilir ve sonuna ret metni eklenir.</p>
<form class="form" method="post" action="<?= e(url('/yonetim/sms-firmalari')) ?>"><?= csrf_field() ?>
<?php $n = 0; foreach ($rows as $p => $c): $n++; ?>
    <section class="card">
        <div class="card-head"><h2><?= e(Sms::PROVIDERS[$p]) ?></h2><span class="badge"><?= $c['active'] && $c['configured'] ? 'Açık' : ($c['configured'] ? 'Kapalı' : 'Bilgi girilmedi') ?></span></div>
        <div class="grid-3">
            <label><?= e(Sms::FIELDS[$p]['username']) ?><input name="<?= $p ?>[username]" value="<?= e($c['username']) ?>" autocomplete="off"></label>
            <label><?= e(Sms::FIELDS[$p]['password']) ?><input type="password" name="<?= $p ?>[password]" autocomplete="new-password" placeholder="<?= $c['password'] !== '' ? 'Kayıtlı (değiştirmek için yazın)' : '' ?>"></label>
            <label><?= e(Sms::FIELDS[$p]['sender']) ?><input name="<?= $p ?>[sender]" value="<?= e($c['sender']) ?>" maxlength="11"></label>
        </div>
        <div class="inline-form">
            <label class="check"><input type="checkbox" name="<?= $p ?>[active]" value="1" <?= $c['active'] ? 'checked' : '' ?>> Gönderimde kullan</label>
            <label>Sıra <input name="<?= $p ?>[sort]" value="<?= $n ?>" size="3" inputmode="numeric"></label>
            <?php if ($c['password'] !== ''): ?><label class="check"><input type="checkbox" name="<?= $p ?>[clear]" value="1"> Kayıtlı şifreyi sil</label><?php endif; ?>
        </div>
    </section>
<?php endforeach; ?>
    <section class="card"><label>Kampanya SMS'lerinin sonuna eklenen ret metni<input name="optout_text" value="<?= e($optout) ?>" maxlength="60"></label></section>
    <div class="form-actions"><button class="btn btn-primary">Kaydet</button></div>
</form>
<form class="card form" method="post" action="<?= e(url('/yonetim/sms-firmalari/deneme')) ?>"><?= csrf_field() ?>
    <h2>Deneme SMS'i gönder</h2>
    <p class="muted small">Her firmayı canlıya almadan önce kendi bilgileriyle bir kez deneyin. Deneme, firma kapalı olsa da bilgileri tamsa gönderilir.</p>
    <div class="grid-2">
        <label>Firma<select name="provider"><?php foreach ($rows as $p => $c): ?><option value="<?= $p ?>"><?= e(Sms::PROVIDERS[$p]) ?></option><?php endforeach; ?></select></label>
        <label>Cep telefonu<input name="phone" inputmode="tel" placeholder="05xx xxx xx xx" required></label>
    </div>
    <div class="form-actions"><button class="btn">Gönder</button></div>
</form>
<section class="card"><h2>Son gönderimler</h2><table class="table">
    <?php foreach ($log as $l): ?><tr><td class="small"><?= e(date('d.m.Y H:i', strtotime((string) $l['created_at']))) ?></td><td><?= e(Sms::PROVIDERS[$l['provider']] ?? $l['provider']) ?></td>
        <td><?= e($l['phone']) ?></td><td><?= e(['otp' => 'Giriş kodu', 'campaign' => 'Kampanya', 'test' => 'Deneme', 'info' => 'Bilgilendirme'][$l['kind']] ?? $l['kind']) ?></td>
        <td class="<?= $l['ok'] ? 'text-ok' : 'text-danger' ?>"><?= $l['ok'] ? 'Gönderildi' : 'Gitmedi' ?></td><td class="small muted"><?= e($l['response']) ?></td></tr><?php endforeach; ?>
    <?php if (!$log): ?><tr><td class="muted">Henüz gönderim yok.</td></tr><?php endif; ?>
</table></section>
