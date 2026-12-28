<?php /** @var array $rows @var int $page @var int $pages @var string $status @var array $categories */
use Sp\Modules\Catalog\Catalog;
$tabs = ['pending' => 'Onay bekleyen', 'rejected' => 'Reddedilen', 'approved' => 'Onaylı', 'all' => 'Tümü'];
?>
<div class="tabs"><?php foreach ($tabs as $k => $l): ?><a href="<?= e(url('/yonetim/satici-urunleri?durum=' . $k)) ?>" class="<?= $status === $k ? 'is-on' : '' ?>"><?= e($l) ?></a><?php endforeach; ?></div>
<section class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>Ürün</th><th>Satıcı</th><th class="right">Fiyat</th><th>Karar</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $p): ?>
        <tr>
            <td><?php if ($p['image']): ?><img src="<?= e(app()->container->get('media')->url($p['image'], 'thumb')) ?>" alt="" width="48" height="48" style="float:left;margin-right:8px"><?php endif; ?>
                <a href="<?= e(url('/yonetim/urunler/' . $p['id'])) ?>"><strong><?= e($p['name']) ?></strong></a>
                <?php if ($p['approval_status'] === 'pending' && !empty($p['approved_at'])): ?> <span class="badge">Düzenleme<?= $p['active'] ? ', yayında' : '' ?></span><?php endif; ?>
                <br><span class="muted small"><?= e($categories[(int) $p['category_id']]['name'] ?? '-') ?> · barkod <?= e($p['barcode'] ?: '-') ?> · stok <?= (int) $p['stock'] ?></span>
                <?php if ($p['reject_reason'] !== ''): ?><br><span class="text-danger small"><?= e($p['reject_reason']) ?></span><?php endif; ?></td>
            <td><a href="<?= e(url('/yonetim/saticilar/' . $p['vendor_id'])) ?>"><?= e($p['vendor_name']) ?></a></td>
            <td class="right"><?= e(money((float) $p['price'])) ?></td>
            <td class="nowrap">
                <?php if ($p['approval_status'] !== 'approved'): ?><form class="inline-form" method="post" action="<?= e(url('/yonetim/satici-urunleri/' . $p['id'] . '/onayla')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-primary">Onayla</button></form><?php endif; ?>
                <?php if ($p['approval_status'] !== 'rejected'): ?><form class="inline-form" method="post" action="<?= e(url('/yonetim/satici-urunleri/' . $p['id'] . '/reddet')) ?>"><?= csrf_field() ?>
                    <input name="reason" placeholder="Ret sebebi" required size="18"><button class="btn btn-sm btn-danger">Reddet</button></form><?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="4" class="muted">Ürün yok.</td></tr><?php endif; ?>
    </tbody>
</table></div></section>
<?= $this->insert('system::pagination', ['page' => $page, 'pages' => $pages]) ?>
