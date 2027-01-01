<?php /** @var array $rows @var int $page @var int $pages @var array $counts @var array $filters @var array $platform */
use Sp\Modules\Vendor\Vendors;
$f = fn(string $k) => is_scalar($filters[$k] ?? null) ? (string) $filters[$k] : '';
?>
<div class="tabs">
    <a href="<?= e(url('/yonetim/saticilar')) ?>" class="<?= $f('durum') === '' ? 'is-on' : '' ?>">Tümü (<?= array_sum($counts) ?>)</a>
    <?php foreach (Vendors::STATUSES as $k => $l): ?><a href="<?= e(url('/yonetim/saticilar?durum=' . $k)) ?>" class="<?= $f('durum') === $k ? 'is-on' : '' ?>"><?= e($l) ?> (<?= (int) $counts[$k] ?>)</a><?php endforeach; ?>
</div>
<form class="filters" method="get"><?php if ($f('durum') !== ''): ?><input type="hidden" name="durum" value="<?= e($f('durum')) ?>"><?php endif; ?>
    <input name="q" value="<?= e($f('q')) ?>" placeholder="Mağaza, ünvan, vergi no ya da e-posta"><button class="btn">Ara</button>
    <a class="btn btn-ghost" href="<?= e(url('/magaza/' . $platform['slug'])) ?>" target="_blank" rel="noopener">Rafımda mağazası ↗</a>
    <a class="btn btn-primary" href="<?= e(url('/yonetim/saticilar/yeni')) ?>">+ Satıcı ekle</a></form>
<section class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>Mağaza</th><th>Firma</th><th>Başvuru</th><th>Durum</th><th class="right">Yayında ürün</th><th class="right">Teslim edilen paket</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $v): ?>
        <tr><td><a href="<?= e(url('/yonetim/saticilar/' . $v['id'])) ?>"><strong><?= e($v['name']) ?></strong></a><br><span class="muted small"><?= e($v['email']) ?></span></td>
            <td class="small"><?= e($v['legal_name']) ?><br><?= e(Vendors::TYPES[$v['type']] ?? '') ?> · <?= e($v['tax_number']) ?></td>
            <td class="small"><?= e(date('d.m.Y', strtotime((string) $v['created_at']))) ?></td>
            <td><span class="badge <?= ['approved' => 'badge-ok', 'pending' => 'badge-warn', 'rejected' => 'badge-err', 'suspended' => 'badge-err'][$v['status']] ?? '' ?>"><?= e(Vendors::STATUSES[$v['status']] ?? $v['status']) ?></span></td>
            <td class="right"><?= (int) $v['product_count'] ?></td><td class="right"><?= (int) $v['delivered_count'] ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="muted">Satıcı yok.</td></tr><?php endif; ?>
    </tbody>
</table></div></section>
<?= $this->insert('system::pagination', ['page' => $page, 'pages' => $pages]) ?>
