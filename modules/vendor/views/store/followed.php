<?php /** @var array $stores */ use Sp\Modules\Vendor\Scores; ?>
<section class="card account-followed">
    <h2>Takip ettiğim mağazalar</h2>
    <ul style="list-style:none;padding:0;margin:0">
    <?php foreach ($stores as $s): ?>
        <li style="display:flex;justify-content:space-between;gap:10px;padding:6px 0;border-top:1px solid #eef2f7">
            <a href="<?= e(url('/magaza/' . $s['slug'])) ?>"><strong><?= e($s['name']) ?></strong></a>
            <span class="muted small">Satıcı puanı <?= e(Scores::format($s['score'] === null ? null : (float) $s['score'])) ?></span>
        </li>
    <?php endforeach; ?>
    </ul>
</section>
