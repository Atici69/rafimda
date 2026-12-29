<?php /** @var array|null $d @var array $rows @var string $status */
use Sp\Modules\Vendor\Disputes;
$rows ??= [];
?>
<?php if (!$d): ?>
<div class="tabs">
    <?php foreach (Disputes::STATUSES + ['all' => 'Tümü'] as $k => $l): ?><a href="<?= e(url('/yonetim/uyusmazliklar?durum=' . $k)) ?>" class="<?= $status === $k ? 'is-on' : '' ?>"><?= e($l) ?></a><?php endforeach; ?>
</div>
<section class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>Sipariş</th><th>Ürün</th><th>Satıcı</th><th>Durum</th><th>Açıldı</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $x): ?>
        <tr><td><a href="<?= e(url('/yonetim/uyusmazliklar/' . $x['id'])) ?>"><strong><?= e($x['number']) ?></strong></a></td><td><?= e($x['item_name']) ?></td><td><?= e($x['vendor_name']) ?></td>
            <td><span class="badge <?= $x['status'] === 'open' ? 'badge-warn' : '' ?>"><?= e(Disputes::STATUSES[$x['status']] ?? $x['status']) ?></span><?= $x['status'] === 'open' && $x['seller_reply'] === '' ? ' <span class="muted small">satıcı yanıtı bekleniyor</span>' : '' ?></td>
            <td class="small"><?= e(date('d.m.Y', strtotime((string) $x['created_at']))) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="muted">Uyuşmazlık yok.</td></tr><?php endif; ?>
    </tbody>
</table></div></section>
<?php else: $photos = array_values(array_filter((array) json_decode((string) $d['photos'], true))); ?>
<p><a href="<?= e(url('/yonetim/uyusmazliklar')) ?>">← Uyuşmazlıklar</a></p>
<div class="grid-2">
<section class="card">
    <h2><?= e($d['number']) ?> · <?= e($d['item_name']) ?></h2>
    <p><span class="badge <?= $d['status'] === 'open' ? 'badge-warn' : '' ?>"><?= e(Disputes::STATUSES[$d['status']]) ?></span> · Satıcı: <strong><?= e($d['vendor_name']) ?></strong> · Müşteri: <?= e($d['customer_name']) ?></p>
    <h3>Müşterinin talebi (<?= $d['rr_type'] === 'exchange' ? 'değişim' : 'iade' ?>)</h3>
    <p><strong><?= e($d['rr_reason']) ?></strong><br><?= nl2br(e((string) $d['customer_note'])) ?></p>
    <?php if ($photos): ?><p class="small">Talep fotoğrafları: <?php foreach ($photos as $n => $_): ?><a href="<?= e(url('/yonetim/iadeler/' . $d['return_request_id'] . '/foto/' . $n)) ?>" target="_blank" rel="noopener">Fotoğraf <?= $n + 1 ?></a> <?php endforeach; ?></p><?php endif; ?>
    <h3>Satıcının ret sebebi</h3>
    <p><?= e($d['reject_reason']) ?></p>
    <h3>Müşterinin itirazı</h3>
    <p><?= nl2br(e((string) $d['reason'])) ?></p>
    <h3>Satıcının açıklaması</h3>
    <p><?= $d['seller_reply'] !== '' ? nl2br(e((string) $d['seller_reply'])) : '<span class="muted">Satıcı henüz yazmadı.</span>' ?></p>
</section>
<section class="card">
    <h2>Karar</h2>
    <?php if ($d['status'] === 'open'): ?>
        <form class="form" method="post" action="<?= e(url('/yonetim/uyusmazliklar/' . $d['id'] . '/karar')) ?>"><?= csrf_field() ?>
            <label><input type="radio" name="decision" value="customer" required> Müşteri haklı: talep onaylanır, iade/değişim süreci devam eder</label>
            <label><input type="radio" name="decision" value="seller"> Satıcı haklı: ret geçerli kalır</label>
            <label>Gerekçe (müşteriye ve satıcıya gider)<textarea name="note" rows="4" required minlength="5" maxlength="2000"></textarea></label>
            <button class="btn btn-primary">Kararı kaydet</button>
        </form>
    <?php else: ?>
        <p><strong><?= e(Disputes::STATUSES[$d['status']]) ?></strong> · <?= e(date('d.m.Y H:i', strtotime((string) $d['decided_at']))) ?></p>
        <p><?= nl2br(e((string) $d['decision_note'])) ?></p>
    <?php endif; ?>
</section>
</div>
<?php endif; ?>
