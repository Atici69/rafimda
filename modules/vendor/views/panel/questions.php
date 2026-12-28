<?php /** @var array $rows @var int $waiting @var string $filter */ ?>
<p class="muted small">Ürünlerinize gelen sorular. Cevabınız ürün sayfasında yayınlanır ve soran müşteriye e-postayla gider. Cevapta telefon, e-posta ya da internet adresi paylaşılamaz.
    24 saat içinde verilen cevaplar satıcı puanınızı yükseltir.</p>
<div class="tabs">
    <a href="<?= e(url('/satici-paneli/sorular')) ?>" class="<?= $filter === 'new' ? 'is-on' : '' ?>">Cevap bekleyen (<?= (int) $waiting ?>)</a>
    <a href="<?= e(url('/satici-paneli/sorular?durum=answered')) ?>" class="<?= $filter === 'answered' ? 'is-on' : '' ?>">Cevaplanan</a>
    <a href="<?= e(url('/satici-paneli/sorular?durum=all')) ?>" class="<?= $filter === 'all' ? 'is-on' : '' ?>">Tümü</a>
</div>
<?php foreach ($rows as $q): $late = $q['status'] === 'new' && strtotime((string) $q['created_at']) < time() - 86400; ?>
<section class="card">
    <div class="muted small"><a href="<?= e(url('/urun/' . $q['slug'])) ?>" target="_blank" rel="noopener"><?= e($q['product_name']) ?></a> · <?= e(date('d.m.Y H:i', strtotime((string) $q['created_at']))) ?>
        <?php if ($late): ?><span class="badge badge-warn">24 saati geçti</span><?php endif; ?></div>
    <p><strong>Soru:</strong> <?= nl2br(e((string) $q['question'])) ?></p>
    <?php if ($q['status'] === 'answered'): ?>
        <p><strong>Cevabınız:</strong> <?= nl2br(e((string) $q['answer'])) ?></p>
    <?php else: ?>
        <form method="post" action="<?= e(url('/satici-paneli/sorular/' . $q['id'])) ?>"><?= csrf_field() ?>
            <textarea name="answer" rows="3" maxlength="2000" required placeholder="Cevabınız"></textarea>
            <button class="btn btn-primary">Cevapla</button>
        </form>
    <?php endif; ?>
</section>
<?php endforeach; ?>
<?php if (!$rows): ?><section class="card muted">Bu listede soru yok.</section><?php endif; ?>
