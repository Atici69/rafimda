<?php /** Bütün yorumlar sayfası. @var array $p @var array $list @var array $f @var int $page @var array $counts @var array $distribution @var array|null $summary @var array|null $customer */
$base = url('/urun/' . $p['id'] . '/yorumlar');
$q = fn(array $o) => $base . (($s = http_build_query(array_filter($o + ['yildiz' => $f['yildiz'] ?: null, 'fotografli' => $f['fotografli'] ? 1 : null, 'sirala' => $f['sirala'] ?: null]))) !== '' ? '?' . $s : '');
$avg = round((float) $p['rating'], 1);
$pages = max(1, (int) ceil($list['total'] / 20)); ?>
<p><a href="<?= e(\Sp\Modules\Catalog\Catalog::productUrl($p)) ?>">← Ürüne dön</a></p>
<?php if ($counts['ratings'] > 0): ?>
    <p class="rv-bar"><span class="stars" aria-hidden="true"><?= str_repeat('★', (int) round($avg)) . str_repeat('☆', 5 - (int) round($avg)) ?></span> <b><?= e(str_replace('.', ',', (string) $avg)) ?></b>
        <span><?= (int) $counts['ratings'] ?> değerlendirme</span><span><?= (int) $counts['comments'] ?> yorum</span></p>
<?php endif; ?>
<?php if ($summary): ?><aside class="rv-summary"><strong>Değerlendirme özeti</strong><ul><?php foreach ($summary['lines'] as $l): ?><li><?= e($l) ?></li><?php endforeach; ?></ul><p class="muted small">Yapay zekâ ile müşteri yorumlarından özetlendi, hata içerebilir.</p></aside><?php endif; ?>
<nav class="subcats chips" aria-label="Yorum süzgeci">
    <a href="<?= e($base) ?>" class="<?= !$f['yildiz'] && !$f['fotografli'] ? 'is-on' : '' ?>">Tümü</a>
    <?php foreach ($distribution as $star => $n): if (!$n) { continue; } ?><a href="<?= e($q(['yildiz' => $star, 'fotografli' => null])) ?>" class="<?= $f['yildiz'] === (int) $star ? 'is-on' : '' ?>"><?= (int) $star ?> yıldız (<?= (int) $n ?>)</a><?php endforeach; ?>
    <?php if ($counts['photos'] > 0): ?><a href="<?= e($q(['fotografli' => 1, 'yildiz' => null])) ?>" class="<?= $f['fotografli'] ? 'is-on' : '' ?>">Fotoğraflı (<?= (int) $counts['photos'] ?>)</a><?php endif; ?>
</nav>
<form method="get" class="inline-form" style="margin:10px 0"><?php foreach (['yildiz' => $f['yildiz'] ?: '', 'fotografli' => $f['fotografli'] ? '1' : ''] as $k => $v): if ($v !== '') { ?><input type="hidden" name="<?= e($k) ?>" value="<?= e((string) $v) ?>"><?php } endforeach; ?>
    <label class="sr-only" for="rv-sort">Sırala</label><select id="rv-sort" name="sirala" onchange="this.form.submit()"><?php foreach (['' => 'En faydalı', 'yeni' => 'En yeni', 'yuksek' => 'Puan: yüksekten', 'dusuk' => 'Puan: düşükten'] as $k => $l): ?><option value="<?= e($k) ?>"<?= $f['sirala'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></form>
<div class="rv-list">
    <?php foreach ($list['rows'] as $rv): ?><?= app()->view()->render('marketing::store/review-card', ['rv' => $rv, 'full' => true]) ?><?php endforeach; ?>
    <?php if (!$list['rows']): ?><p class="muted">Bu süzgece uyan yorum yok.</p><?php endif; ?>
</div>
<?php if ($pages > 1): ?><nav class="pager" aria-label="Sayfalar"><?php for ($i = 1; $i <= $pages; $i++): ?><a href="<?= e($q(['sayfa' => $i > 1 ? $i : null])) ?>"<?= $i === $page ? ' aria-current="page" class="is-on"' : '' ?>><?= $i ?></a><?php endfor; ?></nav><?php endif; ?>
<div class="reviews">
    <?php if ($customer || setting('marketing.reviews_guest', '0') === '1'): ?>
        <form class="rv-form" id="yorum-yaz" method="post" action="<?= e(url('/urun/' . $p['id'] . '/yorum')) ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <h3>Değerlendirme yaz</h3>
            <fieldset class="rv-rate"><legend>Puanınız</legend>
                <?php for ($i = 5; $i >= 1; $i--): ?><input type="radio" id="rv<?= $i ?>" name="rating" value="<?= $i ?>" <?= $i === 5 ? 'required' : '' ?>><label for="rv<?= $i ?>" title="<?= $i ?> yıldız">★</label><?php endfor; ?>
            </fieldset>
            <?php if (!$customer): ?><label>Adınız<input name="name" maxlength="120" required></label><?php endif; ?>
            <label>Başlık<input name="title" maxlength="150"></label>
            <label>Yorumunuz (isteğe bağlı; yalnızca puan da verebilirsiniz)<textarea name="body" rows="4" minlength="10" maxlength="3000"></textarea></label>
            <label>Fotoğraf (isteğe bağlı, en çok 3)<input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple></label>
            <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">
            <button class="btn btn-primary">Gönder</button>
            <p class="muted small">Yorumlar kontrol edildikten sonra yayınlanır. Adınızın yalnızca ilk harfi görünür.<?= setting('marketing.reviews_verified_only', '1') === '1' ? ' Yalnızca bu ürünü satın alan müşteriler yorum yazabilir.' : '' ?></p>
        </form>
    <?php else: ?>
        <p id="yorum-yaz"><a href="<?= e(url('/hesabim/giris')) ?>" style="color:var(--action);font-weight:600">Giriş yapın</a>, ürünü değerlendirin.</p>
    <?php endif; ?>
</div>
