<?php /** @var array $counts @var array $products @var array|null $balance @var int $late @var array $vendor @var array $work */ use Sp\Modules\Vendor\Worklist; ?>
<?= implode('', (array) app()->events()->filter('vendor.panel.dashboard_alerts', [], ['vendor' => $vendor])) /* modüllerin kaçışladığı uyarılar */ ?>
<?php if ($late > 0): ?><div class="alert alert-warning"><?= $late ?> paketin son kargoya veriliş tarihi geçti. <a href="<?= e(url('/satici-paneli/siparisler?durum=processing')) ?>">Siparişlere git</a></div><?php endif; ?>
<?php if ($products['rejected'] > 0): ?><div class="alert alert-error"><?= $products['rejected'] ?> ürününüz onaylanmadı. <a href="<?= e(url('/satici-paneli/urunler?durum=rejected')) ?>">Sebeplerini görün</a></div><?php endif; ?>
<section class="card"><h2>Yapılacaklar</h2>
<?php if (!$work): ?><p class="muted">Bekleyen iş yok. Elinize sağlık.</p><?php else: ?>
    <ul class="worklist" style="list-style:none;margin:0;padding:0">
    <?php foreach ($work as $w): ?><li style="display:flex;justify-content:space-between;gap:12px;padding:10px 0;border-top:1px solid #eef2f7">
        <span><a href="<?= e(url($w['url'])) ?>"><strong><?= e($w['title']) ?></strong></a><?php if ($w['detail'] !== ''): ?><br><span class="muted small"><?= e($w['detail']) ?></span><?php endif; ?></span>
        <?php if ($w['due'] !== null): ?><span class="nowrap small <?= $w['overdue'] ? 'text-danger' : (strtotime($w['due']) - time() < 6 * 3600 ? 'text-warning' : 'muted') ?>"><?= e(Worklist::left($w['due'])) ?></span><?php endif; ?>
    </li><?php endforeach; ?>
    </ul>
<?php endif; ?>
</section>
<div class="stat-grid">
    <a class="stat tone-0" href="<?= e(url('/satici-paneli/siparisler?durum=processing')) ?>"><span class="stat-label">Hazırlanacak paket</span><span class="stat-value"><?= (int) ($counts['processing'] ?? 0) ?></span></a>
    <a class="stat tone-1" href="<?= e(url('/satici-paneli/siparisler?durum=shipped')) ?>"><span class="stat-label">Kargodaki paket</span><span class="stat-value"><?= (int) ($counts['shipped'] ?? 0) ?></span></a>
    <a class="stat tone-2" href="<?= e(url('/satici-paneli/urunler?durum=yayinda')) ?>"><span class="stat-label">Yayındaki ürün</span><span class="stat-value"><?= $products['active'] ?></span>
        <?php if ($products['pending']): ?><span class="stat-hint warn"><?= $products['pending'] ?> ürün onay bekliyor</span><?php endif; ?></a>
    <a class="stat tone-3" href="<?= e(url('/satici-paneli/urunler?durum=stoksuz')) ?>"><span class="stat-label">Stoğu biten ürün</span><span class="stat-value"><?= $products['out'] ?></span></a>
    <?php if ($balance): ?>
        <a class="stat tone-0" href="<?= e(url('/satici-paneli/finans')) ?>"><span class="stat-label">Ödenebilir bakiye</span><span class="stat-value"><?= e(money($balance['available'])) ?></span>
            <span class="stat-hint"><?= e(money($balance['pending'])) ?> bekleme süresinde</span></a>
    <?php endif; ?>
</div>
