<?php /** @var array $v @var bool $following @var array $reviews @var array $summary */ use Sp\Modules\Vendor\Scores; ?>
<?php if (empty($hideFollow)): ?>
<div class="store-trust" style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin:8px 0 12px">
    <span class="badge" title="Zamanında kargo, iptal oranı, soru cevaplama ve müşteri puanından hesaplanır">Satıcı puanı: <strong><?= e(Scores::format($v['score'] === null ? null : (float) $v['score'])) ?></strong></span>
    <span class="muted small"><?= (int) $v['follower_count'] ?> takipçi</span>
    <?php if (\Sp\Modules\Vendor\Vendors::isTopSeller($v)): ?><span class="badge badge-ok" title="Yüksek satıcı puanı ve çok sayıda teslim edilmiş sipariş">Başarılı satıcı</span><?php endif; ?>
    <form method="post" action="<?= e(url('/magaza/' . $v['slug'] . '/takip')) ?>" class="inline-form"><?= csrf_field() ?>
        <button class="btn <?= $following ? 'btn-light' : 'btn-primary' ?> btn-sm" aria-pressed="<?= $following ? 'true' : 'false' ?>"><?= $following ? 'Takip ediliyor' : 'Mağazayı takip et' ?></button>
    </form>
</div>
<?php endif; ?>
<?php if ($reviews): ?>
<details class="store-reviews small"><summary>Mağaza değerlendirmeleri: <?= e(str_replace('.', ',', (string) $summary['avg'])) ?> / 5 (<?= (int) $summary['count'] ?>)</summary>
    <?php foreach ($reviews as $rv): ?>
        <div style="border-top:1px solid #eef2f7;padding:8px 0">
            <div><span aria-label="<?= (int) $rv['rating'] ?> yıldız"><?= str_repeat('★', (int) $rv['rating']) . str_repeat('☆', 5 - (int) $rv['rating']) ?></span> <span class="muted"><?= e($rv['name']) ?> · <?= e(date('d.m.Y', strtotime((string) $rv['created_at']))) ?></span></div>
            <?php if ($rv['comment'] !== ''): ?><p style="margin:4px 0"><?= nl2br(e((string) $rv['comment'])) ?></p><?php endif; ?>
            <?php if ($rv['reply'] !== ''): ?><p class="muted" style="margin:4px 0 0 12px"><strong><?= e($v['name']) ?>:</strong> <?= nl2br(e((string) $rv['reply'])) ?></p><?php endif; ?>
        </div>
    <?php endforeach; ?>
</details>
<?php endif; ?>
