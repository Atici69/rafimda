<?php /** @var array $v @var array $docs @var array $users @var array $balance @var array|null $inviter @var string $mainCategory @var array $stats @var array|null $ibanRequest */
use Sp\Modules\Vendor\Vendors;
use Sp\Modules\Vendor\VendorAuth;
?>
<div class="layout-2">
<div>
    <section class="card">
        <div class="card-head"><h2><?= e($v['name']) ?></h2><span class="badge"><?= e(Vendors::STATUSES[$v['status']] ?? $v['status']) ?></span></div>
        <?php if ($v['status_reason'] !== ''): ?><p class="text-danger">Sebep: <?= e($v['status_reason']) ?></p><?php endif; ?>
        <table class="table">
            <tr><td>Şirket türü</td><td><?= e(Vendors::TYPES[$v['type']] ?? $v['type']) ?></td></tr>
            <tr><td>Ticari ünvan</td><td><?= e($v['legal_name']) ?></td></tr>
            <tr><td>Vergi dairesi / no</td><td><?= e($v['tax_office']) ?> · <?= e($v['tax_number']) ?></td></tr>
            <tr><td>MERSİS · KEP</td><td><?= e($v['mersis'] ?: '-') ?> · <?= e($v['kep'] ?: '-') ?></td></tr>
            <tr><td>IBAN</td><td><?= e($v['iban']) ?><br><span class="muted small"><?= e($v['iban_holder']) ?></span></td></tr>
            <tr><td>Yetkili</td><td><?= e($v['contact_name']) ?> · <?= e($v['phone']) ?> · <?= e($v['email']) ?></td></tr>
            <tr><td>Adres</td><td><?= e($v['address']) ?>, <?= e($v['district']) ?> / <?= e($v['city']) ?></td></tr>
            <tr><td>Ana kategori</td><td><?= e($mainCategory ?: '-') ?></td></tr>
            <tr><td>Sözleşme</td><td><?= $v['contract_accepted_at'] ? 'Sürüm ' . e($v['contract_version']) . ' · ' . e(date('d.m.Y H:i', strtotime((string) $v['contract_accepted_at']))) . ' · IP ' . e($v['contract_ip']) : '-' ?></td></tr>
            <tr><td>Davet eden</td><td><?= $inviter ? e($inviter['name']) : '-' ?></td></tr>
        </table>
    </section>
    <?php if ($ibanRequest): ?>
    <section class="card">
        <h2>IBAN değişikliği talebi</h2>
        <p>Kayıtlı: <?= e($ibanRequest['old']['iban'] ?? '') ?> (<?= e($ibanRequest['old']['iban_holder'] ?? '') ?>)<br>
            İstenen: <strong><?= e($ibanRequest['new']['iban'] ?? '') ?></strong> (<?= e($ibanRequest['new']['iban_holder'] ?? '') ?>)<br>
            <span class="muted small"><?= e(date('d.m.Y H:i', strtotime((string) $ibanRequest['created_at']))) ?></span></p>
        <p class="muted small">Hesap sahibinin ticari ünvanla aynı olduğunu belgeden kontrol edin; onaydan önce satıcıyı kayıtlı telefonundan arayıp doğrulayın.</p>
        <form method="post" action="<?= e(url('/yonetim/saticilar/iban-talebi/' . $ibanRequest['id'])) ?>" target="_blank"><?= csrf_field() ?><input type="hidden" name="islem" value="belge"><button class="btn btn-ghost btn-sm">Belgeyi aç</button></form>
        <form class="form" method="post" action="<?= e(url('/yonetim/saticilar/iban-talebi/' . $ibanRequest['id'])) ?>"><?= csrf_field() ?>
            <label>Not (ret için zorunlu)<input name="note" maxlength="1000"></label>
            <div class="form-actions"><button class="btn btn-primary" name="islem" value="onayla">Onayla</button> <button class="btn btn-danger" name="islem" value="reddet">Reddet</button></div>
        </form>
    </section>
    <?php endif; ?>
    <section class="card">
        <h2>Belgeler</h2>
        <ul><?php foreach ($docs as $d): ?><li><a href="<?= e(url('/yonetim/saticilar/' . $v['id'] . '/belge/' . $d['id'])) ?>" target="_blank" rel="noopener"><?= e(Vendors::DOCUMENTS[$d['kind']] ?? $d['kind']) ?></a> <span class="muted small"><?= e($d['original_name']) ?> · <?= e(number_format($d['size'] / 1024, 0, ',', '.')) ?> KB</span></li><?php endforeach; ?>
        <?php if (!$docs): ?><li class="muted">Belge yok.</li><?php endif; ?></ul>
    </section>
    <section class="card">
        <h2>Panel kullanıcıları</h2>
        <table class="table"><?php foreach ($users as $u): ?><tr><td><?= e($u['name']) ?><br><span class="muted small"><?= e($u['email']) ?></span></td><td><?= e(VendorAuth::ROLES[$u['role']] ?? $u['role']) ?></td><td><?= $u['active'] ? 'Aktif' : 'Kapalı' ?></td></tr><?php endforeach; ?></table>
    </section>
    <details class="card">
        <summary><strong>Bilgileri düzelt (yalnızca yönetim)</strong></summary>
        <form class="form" method="post" action="<?= e(url('/yonetim/saticilar/' . $v['id'] . '/bilgiler')) ?>"><?= csrf_field() ?>
            <div class="grid-2">
                <label>Mağaza adı<input name="name" value="<?= e($v['name']) ?>"></label>
                <label>Ticari ünvan<input name="legal_name" value="<?= e($v['legal_name']) ?>"></label>
                <label>Vergi dairesi<input name="tax_office" value="<?= e($v['tax_office']) ?>"></label>
                <label>Vergi no<input name="tax_number" value="<?= e($v['tax_number']) ?>"></label>
                <label>IBAN<input name="iban" value="<?= e($v['iban']) ?>"></label>
                <label>Hesap sahibi<input name="iban_holder" value="<?= e($v['iban_holder']) ?>"></label>
                <label>E-posta (bildirimler)<input name="email" value="<?= e($v['email']) ?>"></label>
                <label>Yetkili<input name="contact_name" value="<?= e($v['contact_name']) ?>"></label>
            </div>
            <p class="help">IBAN değişikliğini satıcının yazılı talebi ve yeni hesap belgesiyle yapın; dolandırıcılıkta en sık değiştirilmek istenen bilgi budur.</p>
            <button class="btn">Kaydet</button>
        </form>
    </details>
</div>
<aside>
    <?php if (!$v['is_platform']): ?>
    <section class="card">
        <h2>Karar</h2>
        <?php if (in_array($v['status'], ['pending', 'suspended'], true)): ?>
            <form method="post" action="<?= e(url('/yonetim/saticilar/' . $v['id'] . '/onayla')) ?>"><?= csrf_field() ?><button class="btn btn-primary btn-block"><?= $v['status'] === 'suspended' ? 'Mağazayı yeniden aç' : 'Onayla, mağazayı aç' ?></button></form>
        <?php endif; ?>
        <?php if ($v['status'] === 'pending'): ?>
            <form class="form" method="post" action="<?= e(url('/yonetim/saticilar/' . $v['id'] . '/reddet')) ?>"><?= csrf_field() ?>
                <label>Ret sebebi (satıcıya gider)<textarea name="reason" rows="3" required></textarea></label><button class="btn btn-danger btn-block">Reddet</button></form>
        <?php endif; ?>
        <?php if ($v['status'] === 'approved'): ?>
            <form class="form" method="post" action="<?= e(url('/yonetim/saticilar/' . $v['id'] . '/askiya-al')) ?>"><?= csrf_field() ?>
                <label>Askı sebebi (satıcıya gider)<textarea name="reason" rows="3" required></textarea></label><button class="btn btn-danger btn-block">Mağazayı askıya al</button></form>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <section class="card">
        <h2>Özet</h2>
        <p>Yayında ürün: <strong><?= $stats['products'] ?></strong><br>Paket: <strong><?= $stats['orders'] ?></strong> · iptal <?= $stats['cancelled'] ?></p>
        <p>Ödenebilir: <strong><?= e(money($balance['available'])) ?></strong><br>Bekleme süresinde: <?= e(money($balance['pending'])) ?></p>
        <p><a href="<?= e(url('/yonetim/hakedisler/satici/' . $v['id'])) ?>">Hakediş defteri</a> · <a href="<?= e(url('/yonetim/satici-urunleri?durum=all&satici=' . $v['id'])) ?>">Ürünleri</a><?php if (Vendors::visible($v)): ?> · <a href="<?= e(url('/magaza/' . $v['slug'])) ?>" target="_blank" rel="noopener">Mağaza ↗</a><?php endif; ?></p>
    </section>
</aside>
</div>
