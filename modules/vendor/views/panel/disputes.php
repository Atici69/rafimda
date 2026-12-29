<?php /** @var array $rows @var array|null $d */
use Sp\Modules\Vendor\Disputes;
?>
<?php if (!$d): ?>
<section class="card">
    <h1>Uyuşmazlıklar</h1>
    <p class="muted">Reddettiğiniz bir iade ya da değişim talebine müşteri itiraz ederse burada görünür. Açıklamanızı yazın; Rafımda iki tarafı inceleyip karar verir.</p>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Sipariş</th><th>Ürün</th><th>Durum</th><th>Açıldı</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $x): ?>
            <tr><td><a href="<?= e(url('/satici-paneli/uyusmazliklar/' . $x['id'])) ?>"><strong><?= e($x['number']) ?></strong></a></td><td><?= e($x['item_name']) ?></td>
                <td><span class="badge <?= $x['status'] === 'open' ? 'badge-warn' : '' ?>"><?= e(Disputes::STATUSES[$x['status']] ?? $x['status']) ?></span><?= $x['status'] === 'open' && $x['seller_reply'] === '' ? ' <span class="small">açıklamanız bekleniyor</span>' : '' ?></td>
                <td class="small"><?= e(date('d.m.Y', strtotime((string) $x['created_at']))) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="4" class="muted">Uyuşmazlık yok.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</section>
<?php else: ?>
<p><a href="<?= e(url('/satici-paneli/uyusmazliklar')) ?>">← Uyuşmazlıklar</a></p>
<section class="card">
    <h1><?= e($d['number']) ?> · <?= e($d['item_name']) ?></h1>
    <p><span class="badge <?= $d['status'] === 'open' ? 'badge-warn' : '' ?>"><?= e(Disputes::STATUSES[$d['status']]) ?></span></p>
    <p><strong>Ret sebebiniz:</strong> <?= e($d['reject_reason']) ?></p>
    <p><strong>Müşterinin itirazı:</strong><br><?= nl2br(e((string) $d['reason'])) ?></p>
    <?php if ($d['status'] === 'open'): ?>
        <form class="form" method="post" action="<?= e(url('/satici-paneli/uyusmazliklar/' . $d['id'])) ?>"><?= csrf_field() ?>
            <label>Açıklamanız<textarea name="reply" rows="5" required minlength="10" maxlength="4000"><?= e((string) $d['seller_reply']) ?></textarea></label>
            <button class="btn btn-primary"><?= $d['seller_reply'] !== '' ? 'Açıklamayı güncelle' : 'Açıklamayı gönder' ?></button>
        </form>
    <?php else: ?>
        <p><strong>Rafımda kararı:</strong> <?= e(Disputes::STATUSES[$d['status']]) ?><br><?= nl2br(e((string) $d['decision_note'])) ?></p>
    <?php endif; ?>
</section>
<?php endif; ?>
