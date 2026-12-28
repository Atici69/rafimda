<?php /** @var array $run @var array $groups @var array $waiting @var int $drafts @var int $pending @var int $images */
use Sp\Modules\Importer\View;
$live = in_array($run['status'], ['queued', 'running'], true);
$base = '/satici-paneli/aktarim';
$pct = $run['total'] > 0 ? min(100, (int) floor($run['processed'] / $run['total'] * 100)) : ($live ? 0 : 100);
$problem = (int) $run['skipped'] + (int) $run['errors']; ?>
<p><a href="<?= e(url($base . '/' . $run['source_id'])) ?>">‹ <?= e($run['source_name']) ?></a></p>
<section class="card" <?= $live || $images ? 'data-run-url="' . e(url($base . '/sonuc/' . $run['id'] . '/ilerle')) . '" data-live="' . ($live ? 1 : 0) . '"' : '' ?>>
    <div class="card-head"><h2><?= $live ? 'Ürünler aktarılıyor' : ($run['status'] === 'done' ? 'Aktarım tamamlandı' : e(View::status($run['status']))) ?></h2><span class="muted small"><span data-r="processed"><?= (int) $run['processed'] ?></span> / <span data-r="total"><?= (int) $run['total'] ?></span></span></div>
    <div class="progress"><span style="width:<?= $pct ?>%" data-r="bar"></span></div>
    <dl class="fd-sum" style="margin-top:16px">
        <div><dt>Yeni</dt><dd data-r="created"><?= (int) $run['created'] ?></dd></div>
        <div><dt>Güncellendi</dt><dd data-r="updated"><?= (int) $run['updated'] ?></dd></div>
        <div><dt>Değişmedi</dt><dd data-r="unchanged"><?= (int) $run['unchanged'] ?></dd></div>
        <div><dt>Aktarılamadı</dt><dd data-r="problem"><?= $problem ?></dd></div>
    </dl>
    <?php if ($live): ?><p class="muted small">Sayfayı kapatabilirsiniz, aktarım arka planda sürer.</p>
        <form method="post" action="<?= e(url($base . '/sonuc/' . $run['id'] . '/durdur')) ?>"><?= csrf_field() ?><button class="btn btn-danger">Durdur</button></form>
    <?php elseif ($run['status'] === 'failed'): ?><div class="alert alert-error" style="margin:12px 0 0"><?= e($run['message']) ?></div>
    <?php elseif ($images): ?><p class="muted small" data-images>Görseller indiriliyor, ürünler görselleriyle birazdan görünür.</p><?php endif; ?>
</section>
<?php if (!$live): ?>
    <?php if ($waiting): ?><div class="alert alert-warning"><?= count($waiting) ?> kategori seçilmeyi bekliyor; bu kategorilerdeki ürünler aktarılmadı. <a href="<?= e(url($base . '/' . $run['source_id'])) ?>#kategoriler">Kategorileri seçin</a>, sonra yeniden aktarın.</div><?php endif; ?>
    <?php if ($drafts): ?><div class="alert alert-warning"><?= $drafts ?> üründe zorunlu bilgi eksik. <a href="<?= e(url('/satici-paneli/urunler?durum=draft')) ?>">Eksikleri tamamlayın</a>, ürünler onaya gitsin.</div><?php endif; ?>
    <?php if ($pending): ?><div class="alert alert-info"><?= $pending ?> ürününüz Rafımda onayını bekliyor. Onaylanınca yayına girer.</div><?php endif; ?>
<?php endif; ?>
<?php if ($groups): ?>
<section class="card"><div class="card-head"><h2>Aktarılamayan ürünler</h2><a class="btn btn-sm" href="<?= e(url($base . '/sonuc/' . $run['id'] . '/hatalar.xlsx')) ?>">Excel olarak indir</a></div>
    <table class="table"><thead><tr><th>Sebep</th><th>Ürün</th><th>Örnek</th></tr></thead><tbody>
    <?php foreach ($groups as $g): ?><tr><td><?= e($g['message']) ?></td><td><?= (int) $g['n'] ?></td><td class="small muted"><?= e($g['sample']) ?></td></tr><?php endforeach; ?>
    </tbody></table></section>
<?php endif; ?>
<?php if (!$live): ?><a class="btn btn-primary" href="<?= e(url('/satici-paneli/urunler')) ?>">Ürünlerime git</a><?php endif; ?>
