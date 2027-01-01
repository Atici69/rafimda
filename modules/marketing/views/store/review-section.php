<?php /** Ürün sayfasında "Ürün değerlendirmeleri" bölümü. @var array $p @var array $counts @var array $distribution @var array $reviews @var array|null $summary */
$avg = round((float) $p['rating'], 1);
$all = url('/urun/' . $p['id'] . '/yorumlar');
$dist = $distribution;
$distTotal = max(1, array_sum($dist)); ?>
<section class="section rv-section" id="degerlendirmeler">
    <div class="section-head"><h2>Ürün değerlendirmeleri</h2><?php if ($counts['ratings'] > 0): ?><a class="more" href="<?= e($all . '#yorum-yaz') ?>">Değerlendirme yaz</a><?php endif; ?></div>
    <?php if ($counts['ratings'] > 0): ?>
        <div class="rv-bar">
            <details class="rv-avg"><summary><span class="stars" aria-hidden="true"><?= str_repeat('★', (int) round($avg)) . str_repeat('☆', 5 - (int) round($avg)) ?></span>
                <b><?= e(str_replace('.', ',', (string) $avg)) ?></b><span class="sr-only"> / 5, yıldız dağılımını göster</span></summary>
                <ul class="rv-dist"><?php foreach ($dist as $star => $n): ?><li><a href="<?= e($all . '?yildiz=' . (int) $star) ?>"><?= (int) $star ?> yıldız</a><span class="bar" aria-hidden="true"><span style="width:<?= round(100 * $n / $distTotal) ?>%"></span></span><span class="muted"><?= (int) $n ?></span></li><?php endforeach; ?></ul>
            </details>
            <span><?= number_format($counts['ratings'], 0, ',', '.') ?> değerlendirme</span>
            <span><?= number_format($counts['comments'], 0, ',', '.') ?> yorum</span>
            <?php if ($counts['photos'] > 0): ?><a href="<?= e($all . '?fotografli=1') ?>"><?= (int) $counts['photos'] ?> fotoğraflı</a><?php endif; ?>
        </div>
        <div class="rv-row">
            <?php if ($summary): ?>
                <aside class="rv-summary" aria-label="Değerlendirme özeti">
                    <strong>Değerlendirme özeti</strong>
                    <ul><?php foreach ($summary['lines'] as $l): ?><li><?= e($l) ?></li><?php endforeach; ?></ul>
                    <p class="muted small">Yapay zekâ ile müşteri yorumlarından özetlendi, hata içerebilir.</p>
                    <form method="post" action="<?= e(url('/urun/' . $p['id'] . '/yorum-ozeti')) ?>" class="rv-sum-vote"><?= csrf_field() ?><span class="small">Bu özeti faydalı buldunuz mu?</span>
                        <button class="btn-link" name="oy" value="evet" aria-label="Evet">👍</button><button class="btn-link" name="oy" value="hayir" aria-label="Hayır">👎</button></form>
                </aside>
            <?php endif; ?>
            <?php foreach ($reviews as $rv): ?><?= app()->view()->render('marketing::store/review-card', ['rv' => $rv, 'full' => false]) ?><?php endforeach; ?>
        </div>
        <?php if ($counts['comments'] > 0): ?><p class="rv-more"><a class="btn btn-light" href="<?= e($all) ?>">Tüm yorumları göster (<?= (int) $counts['comments'] ?>)</a></p><?php endif; ?>
    <?php else: ?>
        <p class="muted">Bu ürün için henüz değerlendirme yok. Ürünü satın aldıysanız <a href="<?= e($all . '#yorum-yaz') ?>">ilk değerlendirmeyi siz yazın</a>.</p>
    <?php endif; ?>
</section>
