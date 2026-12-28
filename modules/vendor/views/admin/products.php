<?php /** @var array $rows @var int $page @var int $pages @var string $status @var array $categories */
use Sp\Modules\Catalog\Catalog;
$tabs = ['pending' => 'Onay bekleyen', 'rejected' => 'Reddedilen', 'approved' => 'Onaylı', 'locked' => 'Kilitli', 'all' => 'Tümü'];
?>
<div class="tabs"><?php foreach ($tabs as $k => $l): ?><a href="<?= e(url('/yonetim/satici-urunleri?durum=' . $k)) ?>" class="<?= $status === $k ? 'is-on' : '' ?>"><?= e($l) ?></a><?php endforeach; ?>
    <a href="<?= e(url('/yonetim/satici-urunleri/talepler')) ?>">Kilit açma talepleri<?= !empty($appealCount) ? ' (' . (int) $appealCount . ')' : '' ?></a></div>
<?php if ($status === 'pending' && $waiting): ?>
<section class="card"><h2>Satıcıya göre bekleyenler</h2><div class="toolbar" style="margin:0">
    <?php foreach ($waiting as $w): ?><a class="btn btn-sm<?= $vendorId === (int) $w['id'] ? ' btn-primary' : '' ?>" href="<?= e(url('/yonetim/satici-urunleri?durum=pending&satici=' . $w['id'])) ?>"><?= e($w['name']) ?> (<?= (int) $w['n'] ?>)</a><?php endforeach; ?>
    <?php if ($vendorId): foreach ($waiting as $w): if ((int) $w['id'] === $vendorId): ?>
        <form method="post" action="<?= e(url('/yonetim/satici-urunleri/toplu')) ?>"><?= csrf_field() ?><input type="hidden" name="satici" value="<?= $vendorId ?>"><input type="hidden" name="islem" value="hepsi">
            <button class="btn btn-primary" data-confirm="<?= e($w['name']) ?> mağazasının bekleyen <?= (int) $w['n'] ?> ürününün hepsi yayına girsin mi?">Hepsini onayla (<?= (int) $w['n'] ?>)</button></form>
    <?php endif; endforeach; endif; ?>
</div></section>
<form id="bulk-approve" class="bulk-bar" method="post" action="<?= e(url('/yonetim/satici-urunleri/toplu')) ?>"><?= csrf_field() ?><input type="hidden" name="islem" value="secili">
    <label><input type="checkbox" data-check-all=".pick"> Bu sayfadakilerin hepsini seç</label> <button class="btn btn-sm btn-primary">Seçilenleri onayla</button></form>
<?php endif; ?>
<section class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>Ürün</th><th>Satıcı</th><th class="right">Fiyat</th><th>Karar</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $p): ?>
        <tr>
            <td><?php if ($status === 'pending'): ?><input type="checkbox" class="pick" name="ids[]" value="<?= (int) $p['id'] ?>" form="bulk-approve" aria-label="Seç" style="float:left;margin:4px 8px 0 0"><?php endif; ?><?php if ($p['image']): ?><img src="<?= e(app()->container->get('media')->url($p['image'], 'thumb')) ?>" alt="" width="48" height="48" style="float:left;margin-right:8px"><?php endif; ?>
                <a href="<?= e(url('/yonetim/urunler/' . $p['id'])) ?>"><strong><?= e($p['name']) ?></strong></a>
                <?php if ($p['approval_status'] === 'pending' && ($bw = app()->container->get('vendor.compliance')->bannedHit((string) $p['name'] . ' ' . (string) ($p['description'] ?? '')))): ?> <span class="badge badge-err">Yasaklı kelime: <?= e($bw) ?></span><?php endif; ?>
                <?php if ($p['approval_status'] === 'pending' && !empty($p['approved_at'])): ?> <span class="badge">Düzenleme<?= $p['active'] ? ', yayında' : '' ?></span><?php endif; ?>
                <br><span class="muted small"><?= e($categories[(int) $p['category_id']]['name'] ?? '-') ?> · barkod <?= e($p['barcode'] ?: '-') ?> · stok <?= (int) $p['stock'] ?></span>
                <?php if ($p['reject_reason'] !== ''): ?><br><span class="text-danger small"><?= e($p['reject_reason']) ?></span><?php endif; ?></td>
            <td><a href="<?= e(url('/yonetim/saticilar/' . $p['vendor_id'])) ?>"><?= e($p['vendor_name']) ?></a></td>
            <td class="right"><?= e(money((float) $p['price'])) ?></td>
            <td class="nowrap">
                <?php if ($p['approval_status'] === 'locked'): ?><span class="badge badge-err">Kilitli</span> <span class="muted small">Kilit, satıcının talebiyle açılır.</span>
                <?php else: ?>
                <?php if ($p['approval_status'] !== 'approved'): ?><form class="inline-form" method="post" action="<?= e(url('/yonetim/satici-urunleri/' . $p['id'] . '/onayla')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-primary">Onayla</button></form><?php endif; ?>
                <?php if ($p['approval_status'] === 'approved'): ?><form class="inline-form" method="post" action="<?= e(url('/yonetim/satici-urunleri/' . $p['id'] . '/kilitle')) ?>"><?= csrf_field() ?>
                    <input name="reason" placeholder="Kaldırma sebebi" required size="18"><button class="btn btn-sm btn-danger" data-confirm="Ürün satıştan kaldırılıp kilitlensin mi? Satıcı düzenleyemez, kilit açma talebi gönderebilir.">Kaldır ve kilitle</button></form><?php endif; ?>
                <?php if ($p['approval_status'] !== 'rejected' && $p['approval_status'] !== 'approved'): ?><form class="inline-form" method="post" action="<?= e(url('/yonetim/satici-urunleri/' . $p['id'] . '/reddet')) ?>"><?= csrf_field() ?>
                    <input name="reason" placeholder="Ret sebebi" required size="18"><button class="btn btn-sm btn-danger">Reddet</button></form><?php endif; ?>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="4" class="muted">Ürün yok.</td></tr><?php endif; ?>
    </tbody>
</table></div></section>
<?= $this->insert('system::pagination', ['page' => $page, 'pages' => $pages]) ?>
