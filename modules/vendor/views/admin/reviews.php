<?php /** @var array $rows @var int $page @var int $pages @var string $status */ use Sp\Modules\Vendor\SellerReviews; ?>
<div class="tabs">
    <?php foreach (SellerReviews::STATUSES as $k => $l): ?><a href="<?= e(url('/yonetim/satici-degerlendirmeleri?durum=' . $k)) ?>" class="<?= $status === $k ? 'is-on' : '' ?>"><?= e($l) ?></a><?php endforeach; ?>
</div>
<p class="muted small">Müşterinin teslim edilen paket için yaptığı satıcı değerlendirmeleri. Yorumsuz puanlar onay beklemeden yayınlanır. Hakaret, kişisel bilgi ya da ürünle ilgisi olmayan yorumları reddedin.</p>
<section class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>Satıcı</th><th>Paket</th><th>Puan</th><th>Yorum</th><th>Müşteri</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $rv): ?>
        <tr><td><?= e($rv['vendor_name']) ?></td><td class="small"><?= e($rv['number']) ?></td><td><?= (int) $rv['rating'] ?> / 5</td>
            <td class="small"><?= nl2br(e((string) $rv['comment'])) ?><?php if ($rv['reply'] !== ''): ?><br><em>Satıcı: <?= e((string) $rv['reply']) ?></em><?php endif; ?></td>
            <td class="small"><?= e($rv['name']) ?></td>
            <td><?php foreach (['approved' => 'Yayınla', 'rejected' => 'Reddet'] as $k => $l): if ($rv['status'] !== $k): ?>
                <form class="inline-form" method="post" action="<?= e(url('/yonetim/satici-degerlendirmeleri/' . $rv['id'])) ?>"><?= csrf_field() ?><input type="hidden" name="status" value="<?= $k ?>"><button class="btn btn-light btn-sm"><?= $l ?></button></form>
            <?php endif; endforeach; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="muted">Bu listede değerlendirme yok.</td></tr><?php endif; ?>
    </tbody>
</table></div></section>
<?= $this->insert('system::pagination', ['page' => $page, 'pages' => $pages]) ?>
