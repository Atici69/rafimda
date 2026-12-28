<?php /** @var array $docs @var array $brands @var array $kinds @var array $vendor */ ?>
<?php if (!empty($vendor['docs_expired'])): ?><div class="alert alert-warning">Süresi geçen belgeniz var; güncel belgeyi yükleyene kadar yeni ürün açamazsınız. Mevcut ürünleriniz satışta kalır.</div><?php endif; ?>
<section class="card"><h2>Belgeler</h2>
    <table class="table"><thead><tr><th>Belge</th><th>Yüklendi</th><th>Geçerlilik</th></tr></thead><tbody>
    <?php foreach ($docs as $d): ?><tr<?= $d['replaced'] ? ' class="muted"' : '' ?>><td><?= e($kinds[$d['kind']] ?? $d['kind']) ?><?= $d['replaced'] ? ' (eski)' : '' ?></td><td class="small"><?= e(date('d.m.Y', strtotime((string) $d['created_at']))) ?></td>
        <td class="small"><?= $d['expires_at'] ? e(date('d.m.Y', strtotime((string) $d['expires_at']))) . (!$d['replaced'] && $d['expires_at'] < date('Y-m-d') ? ' <span class="badge badge-err">Süresi geçti</span>' : '') : '-' ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <form class="form" method="post" action="<?= e(url('/satici-paneli/belgeler')) ?>" enctype="multipart/form-data"><?= csrf_field() ?>
        <div class="grid-2"><label>Belge türü<select name="kind" required><?php foreach ($kinds as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></label>
            <label>Dosya (PDF, JPG, PNG; en çok 5 MB)<input type="file" name="document" required accept=".pdf,.jpg,.jpeg,.png"></label></div>
        <div class="form-actions"><button class="btn btn-primary">Güncel belgeyi yükle</button></div>
    </form>
</section>
<section class="card"><h2>Marka yetkileri</h2>
    <p class="muted small">Korumalı bir markanın ürününü satmak için marka sahibi olduğunuzu ya da yetkili satıcı olduğunuzu gösteren belgeyi yükleyin (yetki belgesi, distribütörlük sözleşmesi, marka tescil belgesi).</p>
    <table class="table"><thead><tr><th>Marka</th><th>Rol</th><th>Durum</th></tr></thead><tbody>
    <?php foreach ($brands as $b): ?><tr><td><?= e($b['brand_name']) ?></td><td><?= e($b['role'] === 'owner' ? 'Marka sahibi' : 'Yetkili satıcı') ?></td>
        <td><?= e(['pending' => 'İnceleniyor', 'approved' => 'Onaylı', 'rejected' => 'Reddedildi'][$b['status']] ?? $b['status']) ?><?= $b['status'] === 'rejected' && $b['reason'] !== '' ? '<br><span class="small muted">' . e($b['reason']) . '</span>' : '' ?></td></tr><?php endforeach; ?>
    <?php if (!$brands): ?><tr><td colspan="3" class="muted">Başvuru yok.</td></tr><?php endif; ?>
    </tbody></table>
    <form class="form" method="post" action="<?= e(url('/satici-paneli/belgeler/marka')) ?>" enctype="multipart/form-data"><?= csrf_field() ?>
        <div class="grid-2"><label>Marka<input name="brand" required maxlength="120"></label>
            <label>Rolünüz<select name="role"><option value="authorized">Yetkili satıcıyım</option><option value="owner">Marka sahibiyim</option></select></label></div>
        <div class="grid-2"><label>Belge<input type="file" name="document" required accept=".pdf,.jpg,.jpeg,.png"></label>
            <label>Belgenin geçerlilik tarihi (varsa)<input type="date" name="expires_at"></label></div>
        <label>Not (isteğe bağlı)<input name="note" maxlength="1000"></label>
        <div class="form-actions"><button class="btn btn-primary">Başvur</button></div>
    </form>
</section>
