<?php /** @var string $q @var array $groups */ ?>
<section class="card">
    <form method="get" action="<?= e(url('/yonetim/ara')) ?>" class="panel-search-page">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Sayfa, ayar, ürün, sipariş no, müşteri ya da satıcı ara" autofocus>
        <button class="btn btn-primary">Ara</button>
    </form>
    <?php if ($q !== '' && !$groups): ?><p class="muted">“<?= e($q) ?>” için sonuç bulunamadı. Başka bir sözcük deneyin.</p><?php endif; ?>
    <?php if ($q === ''): ?><p class="muted small">En az iki harf yazın. Türkçe harfler fark etmez: “siparis” Sipariş'i, “rafi” Rafi'yi bulur.</p><?php endif; ?>
</section>
<?php foreach ($groups as $g): ?>
<section class="card">
    <h2><?= e($g['title']) ?></h2>
    <ul class="panel-search-list">
        <?php foreach ($g['items'] as $it): ?>
        <li><a href="<?= e($it['url']) ?>"><strong><?= e($it['label']) ?></strong><?php if ($it['note'] !== ''): ?><span class="muted small"><?= e($it['note']) ?></span><?php endif; ?></a></li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endforeach; ?>
