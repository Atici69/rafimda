<?php /** @var array $rows @var array $score @var array $summary @var int $followers */ use Sp\Modules\Vendor\Scores; ?>
<div class="stats">
    <div class="stat"><span>Satıcı puanı</span><strong><?= e(Scores::format($score['score'])) ?></strong><small class="muted">Son <?= Scores::DAYS ?> gün, <?= (int) $score['packages'] ?> paket</small></div>
    <div class="stat"><span>Müşteri puanı</span><strong><?= $summary['count'] ? e(str_replace('.', ',', (string) $summary['avg'])) . ' / 5' : '-' ?></strong><small class="muted"><?= (int) $summary['count'] ?> değerlendirme</small></div>
    <div class="stat"><span>Takipçi</span><strong><?= (int) $followers ?></strong></div>
</div>
<section class="card">
    <h2>Puanınız nasıl hesaplanıyor?</h2>
    <table class="table"><thead><tr><th>Kalem</th><th>Ağırlık</th><th>Sizin değeriniz</th></tr></thead><tbody>
    <?php foreach (Scores::LABELS as $k => $l): ?>
        <tr><td><?= e($l) ?></td><td>%<?= (int) round(Scores::WEIGHTS[$k] * 100) ?></td><td><?= isset($score['parts'][$k]) ? e($score['parts'][$k]['value']) : '<span class="muted">Yeterli veri yok</span>' ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
    <p class="muted small">En az <?= Scores::MIN_PACKAGES ?> paketiniz olunca puanınız mağaza sayfasında görünür. Satıcı iptali %10'a ulaşınca o kalemden puan alınmaz. Puan her gün yeniden hesaplanır.</p>
</section>
<section class="card"><h2>Mağaza değerlendirmeleri</h2>
<?php foreach ($rows as $rv): ?>
    <div style="border-top:1px solid #eef2f7;padding:10px 0">
        <div><strong><?= str_repeat('★', (int) $rv['rating']) . str_repeat('☆', 5 - (int) $rv['rating']) ?></strong> <span class="muted small"><?= e($rv['name']) ?> · <?= e($rv['number']) ?> · <?= e(date('d.m.Y', strtotime((string) $rv['created_at']))) ?></span></div>
        <?php if ($rv['comment'] !== ''): ?><p><?= nl2br(e((string) $rv['comment'])) ?></p><?php endif; ?>
        <?php if ($rv['reply'] !== ''): ?><p class="small"><strong>Cevabınız:</strong> <?= nl2br(e((string) $rv['reply'])) ?></p>
        <?php elseif ($rv['comment'] !== ''): ?>
            <form method="post" action="<?= e(url('/satici-paneli/degerlendirmeler/' . $rv['id'] . '/cevap')) ?>"><?= csrf_field() ?>
                <textarea name="reply" rows="2" maxlength="1000" required placeholder="Bir kez cevap yazabilirsiniz"></textarea><button class="btn btn-light">Cevapla</button></form>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
<?php if (!$rows): ?><p class="muted">Henüz yayında değerlendirme yok.</p><?php endif; ?>
</section>
