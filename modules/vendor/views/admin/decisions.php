<?php /** @var array $rows @var int $page @var int $pages @var array $filters */ use Sp\Modules\Vendor\Compliance;
$f = fn(string $k) => is_scalar($filters[$k] ?? null) ? (string) $filters[$k] : ''; ?>
<p class="muted small">Satıcı ve ürünlerle ilgili bütün kararlar: kim, ne zaman, neden. Kayıtlar silinmez ve değiştirilemez.</p>
<form class="inline-form" method="get">
    <select name="tur"><option value="">Bütün kararlar</option><?php foreach (['vendor' => 'Mağaza', 'product' => 'Ürün', 'complaint' => 'Şikâyet', 'payout' => 'Ödeme', 'document' => 'Belge', 'brand' => 'Marka', 'iban' => 'IBAN'] as $k => $l): ?><option value="<?= $k ?>" <?= $f('tur') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
    <?php if ($f('satici') !== ''): ?><input type="hidden" name="satici" value="<?= e($f('satici')) ?>"><?php endif; ?>
    <button class="btn btn-light">Süz</button>
    <a class="btn btn-light" href="?<?= e(http_build_query(array_filter(['tur' => $f('tur'), 'satici' => $f('satici'), 'indir' => '1']))) ?>">CSV indir</a>
</form>
<section class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>Tarih</th><th>Satıcı</th><th>Karar</th><th>Sebep</th><th>Kim</th></tr></thead><tbody>
    <?php foreach ($rows as $d): ?><tr><td class="small"><?= e(date('d.m.Y H:i', strtotime((string) $d['created_at']))) ?></td>
        <td><a href="<?= e(url('/yonetim/saticilar/' . $d['vendor_id'])) ?>"><?= e((string) $d['vendor_name']) ?></a></td>
        <td><?= e(Compliance::label($d)) ?><?= $d['product_id'] ? ' <a class="small" href="' . e(url('/yonetim/urunler/' . $d['product_id'])) . '">ürün #' . (int) $d['product_id'] . '</a>' : '' ?><?= $d['ref'] !== '' ? ' <span class="muted small">' . e($d['ref']) . '</span>' : '' ?></td>
        <td class="small"><?= e((string) $d['reason']) ?></td><td class="small"><?= e($d['user_name'] ?: 'Sistem') ?></td></tr><?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="muted">Kayıt yok.</td></tr><?php endif; ?>
    </tbody></table></div></section>
<?= $this->insert('system::pagination', ['page' => $page, 'pages' => $pages]) ?>
