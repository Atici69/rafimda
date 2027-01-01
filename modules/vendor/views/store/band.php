<?php /** Mağaza sayfasının üst bandı ve sekmeleri. @var array $v @var string $tab @var string $q @var array $rating @var string $since @var bool $following @var string $logo @var array $colors */
use Sp\Modules\Vendor\Scores;
$base = url('/magaza/' . $v['slug']);
$tabs = ['' => 'Ana sayfa', 'urunler' => 'Tüm ürünler', 'firsat' => 'Fırsat ürünleri'];
?>
<section class="store-band" style="--band-bg:<?= e($colors['bg']) ?>;--band-fg:<?= e($colors['fg']) ?>">
    <div class="store-band-main">
        <?php if ($logo !== ''): ?><img class="store-logo" src="<?= e($logo) ?>" alt="<?= e($v['name']) ?> logosu" width="64" height="64"><?php else: ?><span class="store-logo ph" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string) $v['name'], 0, 1))) ?></span><?php endif; ?>
        <div class="store-band-text">
            <h1><?= e($v['name']) ?></h1>
            <p>
                <span title="Zamanında kargo, iptal oranı, soru cevaplama ve müşteri puanından hesaplanır">Satıcı puanı <strong><?= e(Scores::format($v['score'] === null ? null : (float) $v['score'])) ?></strong></span>
                <?php if ($rating['count'] > 0): ?><span>Müşteri puanı <?= e(str_replace('.', ',', (string) $rating['avg'])) ?> / 5 (<?= (int) $rating['count'] ?> değerlendirme)</span><?php endif; ?>
                <?php if (\Sp\Modules\Vendor\Vendors::isTopSeller($v)): ?><span class="store-badge">Başarılı satıcı</span><?php endif; ?>
                <?php if ($since !== ''): ?><span><?= e($since) ?></span><?php endif; ?>
                <a href="#satici-bilgileri">Satıcı bilgileri</a>
            </p>
        </div>
        <form method="post" action="<?= e(url('/magaza/' . $v['slug'] . '/takip')) ?>" class="store-follow"><?= csrf_field() ?>
            <button class="btn <?= $following ? 'btn-light' : 'btn-primary' ?>" aria-pressed="<?= $following ? 'true' : 'false' ?>"><?= $following ? 'Takip ediliyor' : 'Takip et' ?></button>
            <span><?= number_format((int) $v['follower_count'], 0, ',', '.') ?> takipçi</span>
        </form>
    </div>
</section>
<nav class="store-tabs" aria-label="Mağaza bölümleri">
    <div class="store-tab-links">
        <?php foreach ($tabs as $k => $l): ?><a href="<?= e($k === '' ? $base : $base . '?sekme=' . $k) ?>"<?= $tab === $k && $q === '' ? ' aria-current="page" class="is-on"' : '' ?>><?= e($l) ?></a><?php endforeach; ?>
    </div>
    <form method="get" action="<?= e($base) ?>" class="store-search" role="search"><input type="hidden" name="sekme" value="urunler">
        <label class="sr-only" for="store-q">Mağazada ara</label><input id="store-q" name="q" value="<?= e($q) ?>" maxlength="60" placeholder="Mağazada ara"><button class="btn btn-light" aria-label="Ara">Ara</button></form>
</nav>
