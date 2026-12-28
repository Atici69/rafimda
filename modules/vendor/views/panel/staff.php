<?php /** @var array $users @var int $me */
use Sp\Modules\Vendor\VendorAuth;
?>
<section class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>Kişi</th><th>Rol</th><th>Son giriş</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
        <tr><td><strong><?= e($u['name']) ?></strong><br><span class="muted small"><?= e($u['email']) ?></span></td>
            <?php if ($u['role'] === 'owner'): ?>
                <td><?= e(VendorAuth::ROLES['owner']) ?></td><td class="small"><?= $u['last_login_at'] ? e(date('d.m.Y H:i', strtotime((string) $u['last_login_at']))) : '-' ?></td><td></td>
            <?php else: ?>
                <td colspan="3"><form class="inline-form" method="post" action="<?= e(url('/satici-paneli/personel/' . $u['id'])) ?>"><?= csrf_field() ?>
                    <input name="phone" value="<?= e($u['phone'] ?? '') ?>" placeholder="Cep telefonu" maxlength="20" style="max-width:150px">
                    <select name="role"><?php foreach (VendorAuth::ROLES as $k => $l): if ($k === 'owner') { continue; } ?><option value="<?= e($k) ?>" <?= $u['role'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
                    <label class="check"><input type="checkbox" name="active" value="1" <?= $u['active'] ? 'checked' : '' ?>> Aktif</label>
                    <button class="btn btn-sm">Kaydet</button></form></td>
            <?php endif; ?>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div></section>
<form class="card form" method="post" action="<?= e(url('/satici-paneli/personel')) ?>">
    <?= csrf_field() ?>
    <h2>Personel ekle</h2>
    <div class="grid-2">
        <label>Ad soyad<input name="name" required maxlength="120"></label>
        <label>E-posta<input type="email" name="email" required maxlength="190"></label>
        <label>Cep telefonu (giriş kodu için)<input name="phone" maxlength="20" inputmode="tel"></label>
        <label>Rol<select name="role"><?php foreach (VendorAuth::ROLES as $k => $l): if ($k === 'owner') { continue; } ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></label>
        <label>Geçici şifre (en az 10 karakter)<input type="password" name="password" required minlength="10" autocomplete="new-password"></label>
    </div>
    <p class="muted small">Yönetici: ürün, sipariş, finans ve mağaza bilgileri · Ürün sorumlusu: ürünler · Sipariş ve kargo: siparişler · Muhasebe: finans.</p>
    <div class="form-actions"><button class="btn btn-primary">Ekle</button></div>
</form>
