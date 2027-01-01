<?php /** Ürün sayfasında Soru & Cevap sekmesi. @var array $p @var array $questions @var array $counts @var int $total @var array|null $customer */
use Sp\Modules\Growth\Growth;
$all = url('/urun/' . $p['id'] . '/sorular'); ?>
<div class="qa">
    <?php if ($total > 0): ?>
        <nav class="subcats chips qa-topics" aria-label="Soru konuları">
            <a href="<?= e($all) ?>">Tümü (<?= (int) $total ?>)</a>
            <?php foreach ($counts as $k => $n): ?><a href="<?= e($all . '?konu=' . $k) ?>"><?= e($k === 'diger' ? 'Diğer' : Growth::TOPICS[$k][0]) ?> (<?= (int) $n ?>)</a><?php endforeach; ?>
        </nav>
        <div class="qa-row"><?php foreach ($questions as $q): ?><?= app()->view()->render('growth::store/question-card', ['q' => $q]) ?><?php endforeach; ?></div>
        <?php if ($total > count($questions) || $total > 2): ?><p class="rv-more"><a class="btn btn-light" href="<?= e($all) ?>">Tüm soruları göster (<?= (int) $total ?>)</a></p><?php endif; ?>
    <?php else: ?><p class="muted">Bu ürünle ilgili sorunuzu satıcıya yazın; cevap e-posta adresinize gelir ve ürün sayfasında yayınlanır.</p><?php endif; ?>
    <form class="rv-form" method="post" action="<?= e(url('/urun/' . $p['id'] . '/soru')) ?>">
        <?= csrf_field() ?>
        <h3>Satıcıya sor</h3>
        <?php if (!$customer): ?>
            <div class="grid-2"><label>Adınız<input name="name" maxlength="80" value="<?= e(old('name')) ?>"></label><label>E-posta (cevap buraya gelir)<input type="email" name="email" required value="<?= e(old('email')) ?>"></label></div>
        <?php endif; ?>
        <label>Sorunuz<textarea name="question" rows="3" minlength="10" maxlength="1000" required placeholder="ör. Kutusunda neler var? Garantisi kaç yıl?"><?= e(old('question')) ?></textarea></label>
        <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">
        <button class="btn btn-primary">Gönder</button>
        <p class="muted small">Cevaplanan sorular, adınızın yalnızca ilk harfiyle ürün sayfasında görünebilir.</p>
    </form>
</div>
