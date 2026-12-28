<?php /** @var array $rows @var int $page @var int $pages @var string $current @var int $autoHours */
use Sp\Modules\Shop\Admin\ReturnsController as ShopReturns;
use Sp\Modules\Vendor\Panel\ReturnsController;
$tabs = ['requested' => 'Yanıt bekleyen', 'approved' => 'Ürün bekleniyor', 'received' => 'Ürün ulaştı', 'refunded' => 'İade edildi', 'rejected' => 'Reddedilen', 'all' => 'Tümü']; ?>
<p class="muted">Yeni talepleri <?= $autoHours ?> saat içinde onaylayın ya da sebebiyle reddedin; süresi içinde yanıtlanmayan talep kendiliğinden onaylanır. Onayda müşteriye iade adresiniz ve Rafımda kargo anlaşma kodu gider. Ürün size ulaşınca "Ürün ulaştı", kontrol ettikten sonra "İadeyi tamamla" deyin: müşteriye para iadesi başlar ve tutar hakedişinizden düşülür.</p>
<div class="tabs"><?php foreach ($tabs as $k => $l): ?><a href="<?= e(url('/satici-paneli/iadeler?durum=' . $k)) ?>" class="<?= $current === $k ? 'is-on' : '' ?>"><?= e($l) ?></a><?php endforeach; ?></div>
<?php foreach ($rows as $rr): $photos = json_decode((string) ($rr['photos'] ?? ''), true) ?: []; ?>
<section class="card">
    <div class="card-head"><h2><?= $rr['type'] === 'exchange' ? 'Değişim' : 'İade' ?> · <?= e($rr['number']) ?></h2><span class="badge"><?= e(ShopReturns::STATUSES[$rr['status']] ?? $rr['status']) ?></span></div>
    <p><strong><?= e($rr['item_name']) ?></strong><?= $rr['variant_label'] ? ' (' . e($rr['variant_label']) . ')' : '' ?> × <?= (int) $rr['qty'] ?> · <?= e($rr['customer_name']) ?> · <?= e(date('d.m.Y H:i', strtotime((string) $rr['created_at']))) ?></p>
    <p>Sebep: <strong><?= e($rr['reason']) ?></strong><?= $rr['customer_note'] !== '' ? ' · ' . e($rr['customer_note']) : '' ?></p>
    <?php if ($photos): ?><p>Fotoğraflar: <?php foreach ($photos as $n => $_): ?><a href="<?= e(url('/satici-paneli/iadeler/' . $rr['id'] . '/foto/' . $n)) ?>" target="_blank" rel="noopener">Fotoğraf <?= $n + 1 ?></a> <?php endforeach; ?></p><?php endif; ?>
    <?php if ($rr['reject_reason'] !== ''): ?><p class="text-danger">Ret sebebi: <?= e($rr['reject_reason']) ?></p><?php endif; ?>
    <?php $evidence = json_decode((string) ($rr['seller_photos'] ?? ''), true) ?: []; if ($evidence): ?><p>Ret kanıtınız: <?php foreach ($evidence as $n => $_): ?><a href="<?= e(url('/satici-paneli/iadeler/' . $rr['id'] . '/foto/' . $n . '?kanit=1')) ?>" target="_blank" rel="noopener">Fotoğraf <?= $n + 1 ?></a> <?php endforeach; ?></p><?php endif; ?>
    <?php if ($rr['status'] === 'requested'): ?>
        <p class="small">Son yanıt: <?= e(date('d.m.Y H:i', strtotime((string) $rr['created_at']) + $autoHours * 3600)) ?></p>
        <form class="inline-form" method="post" action="<?= e(url('/satici-paneli/iadeler/' . $rr['id'])) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="approve">
            <input name="note" placeholder="Müşteriye not (isteğe bağlı)" maxlength="1000"><button class="btn btn-primary btn-sm">Onayla</button></form>
    <?php endif; ?>
    <?php if (in_array($rr['status'], ['requested', 'received'], true)): ?>
        <form class="inline-form" method="post" enctype="multipart/form-data" action="<?= e(url('/satici-paneli/iadeler/' . $rr['id'])) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="reject">
            <select name="reason" required><option value="">Ret sebebi</option><?php foreach (ReturnsController::REJECT_REASONS as $rs): ?><option><?= e($rs) ?></option><?php endforeach; ?></select>
            <input name="note" placeholder="Açıklama" maxlength="1000">
            <label class="small">Kanıt fotoğrafı<?= $rr['status'] === 'received' ? ' (zorunlu)' : '' ?> <input type="file" name="evidence[]" accept="image/jpeg,image/png,image/webp" multiple<?= $rr['status'] === 'received' ? ' required' : '' ?>></label>
            <button class="btn btn-ghost btn-sm">Reddet</button></form>
    <?php endif; ?>
    <?php if ($rr['status'] === 'approved'): ?>
        <form class="inline-form" method="post" action="<?= e(url('/satici-paneli/iadeler/' . $rr['id'])) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="received"><button class="btn btn-sm">Ürün ulaştı</button></form>
    <?php endif; ?>
    <?php if (in_array($rr['status'], ['approved', 'received'], true)): ?>
        <form class="inline-form" method="post" action="<?= e(url('/satici-paneli/iadeler/' . $rr['id'])) ?>" onsubmit="return confirm('<?= $rr['type'] === 'exchange' ? 'Değişim ürünü gönderildi mi?' : 'Müşteriye para iadesi başlatılacak. Emin misiniz?' ?>')"><?= csrf_field() ?>
            <input type="hidden" name="action" value="complete"><button class="btn btn-primary btn-sm"><?= $rr['type'] === 'exchange' ? 'Değişim ürününü gönderdim' : 'İadeyi tamamla' ?></button></form>
    <?php endif; ?>
</section>
<?php endforeach; ?>
<?php if (!$rows): ?><section class="card"><p class="muted">Talep yok.</p></section><?php endif; ?>
<?= $this->insert('system::pagination', ['page' => $page, 'pages' => $pages]) ?>
