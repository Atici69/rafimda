<?php /** @var array $v @var array $docs @var array $users @var array $balance @var array|null $inviter @var string $mainCategory @var array $stats @var array|null $ibanRequest @var array $decisions @var array $brands */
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
        <?php if (!empty($v['docs_expired'])): ?><div class="alert alert-warning">Süresi geçen belge var; satıcı yeni ürün açamıyor.</div><?php endif; ?>
        <ul><?php foreach ($docs as $d): $exp = $d['expires_at'] ?? null; ?><li style="margin-bottom:6px"><a href="<?= e(url('/yonetim/saticilar/' . $v['id'] . '/belge/' . $d['id'])) ?>" target="_blank" rel="noopener"><?= e(Vendors::DOCUMENTS[$d['kind']] ?? $d['kind']) ?></a> <span class="muted small"><?= e($d['original_name']) ?> · <?= e(number_format($d['size'] / 1024, 0, ',', '.')) ?> KB · <?= e(date('d.m.Y', strtotime((string) $d['created_at']))) ?><?= !empty($d['replaced']) ? ' · yenilendi' : '' ?></span>
            <?php if (empty($d['replaced'])): ?><form class="inline-form" method="post" action="<?= e(url('/yonetim/saticilar/' . $v['id'] . '/belge/' . $d['id'] . '/sure')) ?>"><?= csrf_field() ?>
                <label class="small">Geçerlilik<input type="date" name="expires_at" value="<?= e((string) $exp) ?>"></label><button class="btn btn-light btn-sm">Kaydet</button>
                <?php if ($exp && $exp < date('Y-m-d')): ?><span class="badge badge-err">Süresi geçti</span><?php endif; ?></form><?php endif; ?></li><?php endforeach; ?>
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
        <?php if ($v['status'] === 'banned'): ?><p class="alert alert-error">Kalıcı kapatıldı: <?= e($v['status_reason']) ?></p>
        <?php elseif ($v['status'] !== 'rejected'): ?>
            <details><summary class="small">Kalıcı kapat (sahte belge, sahte ürün…)</summary>
                <form class="form" method="post" action="<?= e(url('/yonetim/saticilar/' . $v['id'] . '/kapat')) ?>"><?= csrf_field() ?>
                    <label>Sebep (satıcıya gider, kayda geçer)<textarea name="reason" rows="3" required></textarea></label>
                    <label>Onay için KAPAT yazın<input name="confirm" required autocomplete="off"></label><button class="btn btn-danger btn-block">Kalıcı kapat</button></form></details>
        <?php endif; ?>
    </section>
    <?php if (!empty($storeBlocks) || !empty($logoPath)): $media = app()->container->get('media'); ?><section class="card"><h2>Mağaza görselleri</h2>
        <p class="small muted">Satıcının mağaza sayfasına koyduğu görseller. Uygun olmayanı kaldırabilirsiniz; işlem kaydına yazılır.</p>
        <?php if (!empty($logoPath)): ?><form method="post" action="<?= e(url('/yonetim/saticilar/' . $v['id'] . '/magaza-gorseli')) ?>" class="sd-admin"><?= csrf_field() ?><input type="hidden" name="logo" value="1">
            <img src="<?= e($media->url($logoPath, 'thumb')) ?>" alt="Logo" width="48" height="48"><span class="small">Logo</span><input name="reason" placeholder="Sebep" class="small"><button class="btn btn-light btn-sm" data-confirm="Logo kaldırılsın mı?">Kaldır</button></form><?php endif; ?>
        <?php foreach ($storeBlocks as $b): ?><form method="post" action="<?= e(url('/yonetim/saticilar/' . $v['id'] . '/magaza-gorseli')) ?>" class="sd-admin"><?= csrf_field() ?><input type="hidden" name="block" value="<?= (int) $b['id'] ?>">
            <img src="<?= e($media->url((string) $b['image'], 'thumb')) ?>" alt="" width="120" height="36" style="object-fit:cover"><span class="small"><?= e($b['title'] ?: ($b['type'] === 'slide' ? 'Kayan görsel' : 'Afiş')) ?></span><input name="reason" placeholder="Sebep" class="small"><button class="btn btn-light btn-sm" data-confirm="Görsel kaldırılsın mı?">Kaldır</button></form><?php endforeach; ?>
    </section><?php endif; ?>
    <?php $del = $deletion ?? ['mode' => 'none', 'blockers' => [], 'records' => []]; ?>
    <?php if ($del['mode'] === 'delete'): ?><section class="card"><h2>Satıcıyı sil</h2>
        <p class="small">Silinince mağaza, ürünleri, belgeleri ve kullanıcıları <strong>tamamen silinir</strong>; geri alınamaz.</p>
        <?php if ($del['records']): ?><p class="small">Bu satıcının geçmiş kayıtları da silinecek (<?php $parts = []; foreach ($del['records'] as $l => $c) { $parts[] = (int) $c . ' ' . $l; } echo e(implode(', ', $parts)); ?>).
            Vergi ve ticaret mevzuatı sipariş, fatura ve hakediş kayıtlarının yıllarca saklanmasını ister; silmeden önce gerekiyorsa Dışa aktar ile bir kopyasını alın. Müşterilerin kendi siparişleri silinmez.</p><?php endif; ?>
        <?php if ($del['blockers']): ?><div class="alert alert-warning"><strong>Önce kapanması gerekenler:</strong><ul><?php foreach ($del['blockers'] as $b): ?><li><?= e($b) ?></li><?php endforeach; ?></ul></div>
        <?php else: ?>
        <details><summary class="small">Satıcıyı tamamen sil</summary>
            <form class="form" method="post" action="<?= e(url('/yonetim/saticilar/' . $v['id'] . '/sil')) ?>"><?= csrf_field() ?>
                <label>Sebep (işlem kaydına yazılır)<textarea name="reason" rows="2" maxlength="2000"></textarea></label>
                <label>Onay için SİL yazın<input name="confirm" required autocomplete="off"></label>
                <button class="btn btn-danger btn-block" data-confirm="<?= e($v['name'] . ', ürünleri ve bütün kayıtları tamamen silinecek. Geri alınamaz. Emin misiniz?') ?>">Tamamen sil</button></form></details>
        <?php endif; ?>
    </section><?php endif; ?>
    <?php if ($v['status'] === 'approved'): ?><section class="card"><h2>Vitrin</h2>
        <form method="post" action="<?= e(url('/yonetim/saticilar/' . $v['id'] . '/one-cikar')) ?>"><?= csrf_field() ?><input type="hidden" name="featured" value="<?= !empty($v['featured']) ? '0' : '1' ?>">
            <button class="btn btn-light btn-block"><?= !empty($v['featured']) ? 'Öne çıkanlardan çıkar' : 'Ana sayfada öne çıkar' ?></button></form></section><?php endif; ?>
    <section class="card"><h2>Ürün onayı</h2>
        <p class="muted small">Ürünleri onaysız yayınlansın: <strong><?= !empty($v['auto_approve']) ? 'açık' : 'kapalı' ?></strong>. Yalnızca güvendiğiniz mağazalarda açın.</p>
        <form method="post" action="<?= e(url('/yonetim/saticilar/' . $v['id'] . '/onaysiz')) ?>"><?= csrf_field() ?><input type="hidden" name="auto" value="<?= !empty($v['auto_approve']) ? '0' : '1' ?>">
            <button class="btn btn-light btn-block"><?= !empty($v['auto_approve']) ? 'Ürünler yeniden onaydan geçsin' : 'Ürünleri onaysız yayınla' ?></button></form></section>
    <section class="card">
        <h2>Ödeme bekletme</h2>
        <?php if (!empty($v['payout_hold'])): ?>
            <p class="alert alert-warning">Ödemeler bekletiliyor: <?= e($v['payout_hold_reason']) ?></p>
            <?php if ($v['status'] !== 'banned'): ?><form method="post" action="<?= e(url('/yonetim/saticilar/' . $v['id'] . '/odeme-bekletme')) ?>"><?= csrf_field() ?><input type="hidden" name="hold" value="0"><button class="btn btn-light btn-block">Bekletmeyi kaldır</button></form><?php endif; ?>
        <?php else: ?>
            <form class="form" method="post" action="<?= e(url('/yonetim/saticilar/' . $v['id'] . '/odeme-bekletme')) ?>"><?= csrf_field() ?><input type="hidden" name="hold" value="1">
                <label>Sebep (şüpheli işlem, inceleme…)<input name="reason" required maxlength="255"></label><button class="btn btn-light btn-block">Ödemeleri beklet</button></form>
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
<section class="card"><h2>Karar geçmişi</h2>
    <p class="muted small">Pazaryeri kararları silinmez. Tümü: <a href="<?= e(url('/yonetim/kararlar?satici=' . $v['id'])) ?>">Karar kayıtları</a></p>
    <table class="table"><thead><tr><th>Tarih</th><th>Karar</th><th>Sebep</th></tr></thead><tbody>
    <?php foreach ($decisions as $d): ?><tr><td class="small"><?= e(date('d.m.Y H:i', strtotime((string) $d['created_at']))) ?></td><td><?= e(\Sp\Modules\Vendor\Compliance::label($d)) ?><?= $d['product_id'] ? ' <span class="muted small">ürün #' . (int) $d['product_id'] . '</span>' : '' ?></td><td class="small"><?= e((string) $d['reason']) ?></td></tr><?php endforeach; ?>
    <?php if (!$decisions): ?><tr><td colspan="3" class="muted">Kayıt yok.</td></tr><?php endif; ?>
    </tbody></table>
</section>
<?php if ($brands): ?><section class="card"><h2>Marka yetkileri</h2><ul>
    <?php foreach ($brands as $b): ?><li><?= e($b['brand_name']) ?> · <?= e($b['role'] === 'owner' ? 'Marka sahibi' : 'Yetkili satıcı') ?> · <?= e(['pending' => 'İnceleniyor', 'approved' => 'Onaylı', 'rejected' => 'Reddedildi'][$b['status']] ?? $b['status']) ?><?= $b['expires_at'] ? ' · ' . e(date('d.m.Y', strtotime((string) $b['expires_at']))) . ' tarihine kadar' : '' ?></li><?php endforeach; ?>
</ul><p class="small"><a href="<?= e(url('/yonetim/marka-yetkileri')) ?>">Marka yetkileri ekranı</a></p></section><?php endif; ?>

