<?php /** @var array $rows @var int $page @var int $pages @var array $statuses @var string $current */ ?>
<div class="tabs">
    <a href="<?= e(url('/yonetim/iadeler')) ?>" class="<?= $current === '' ? 'is-on' : '' ?>">Tümü</a>
    <?php foreach ($statuses as $k => $l): ?><a href="<?= e(url('/yonetim/iadeler?durum=' . $k)) ?>" class="<?= $current === $k ? 'is-on' : '' ?>"><?= e($l) ?></a><?php endforeach; ?>
</div>
<?php foreach ($rows as $rr): ?>
    <section class="card">
        <div class="card-head"><h2><?= $rr['type'] === 'exchange' ? 'Değişim' : 'İade' ?> · <a href="<?= e(url('/yonetim/siparisler/' . $rr['order_id'])) ?>"><?= e($rr['number']) ?></a></h2><span class="muted small"><?= e(date('d.m.Y H:i', strtotime((string) $rr['created_at']))) ?></span></div>
        <p><strong><?= e($rr['item_name'] ?? '') ?></strong><?= $rr['variant_label'] ? ' (' . e($rr['variant_label']) . ')' : '' ?> × <?= (int) $rr['qty'] ?> · <?= e($rr['customer_name']) ?> (<?= e($rr['email']) ?>)</p>
        <p>Sebep: <strong><?= e($rr['reason']) ?></strong><?= $rr['customer_note'] !== '' ? ' · ' . e($rr['customer_note']) : '' ?></p>
        <?php $photos = json_decode((string) ($rr['photos'] ?? ''), true) ?: []; if ($photos): ?><p>Fotoğraflar: <?php foreach ($photos as $n => $_): ?><a href="<?= e(url('/yonetim/iadeler/' . $rr['id'] . '/foto/' . $n)) ?>" target="_blank" rel="noopener">Fotoğraf <?= $n + 1 ?></a> <?php endforeach; ?></p><?php endif; ?>
        <?php $evidence = json_decode((string) ($rr['seller_photos'] ?? ''), true) ?: []; if ($evidence): ?><p>Satıcının ret kanıtı: <?php foreach ($evidence as $n => $_): ?><a href="<?= e(url('/yonetim/iadeler/' . $rr['id'] . '/foto/' . $n . '?kanit=1')) ?>" target="_blank" rel="noopener">Fotoğraf <?= $n + 1 ?></a> <?php endforeach; ?></p><?php endif; ?>
        <?php if (($rr['reject_reason'] ?? '') !== ''): ?><p class="text-danger">Ret sebebi: <?= e($rr['reject_reason']) ?><?= ($rr['decided_by'] ?? '') === 'seller' ? ' (satıcı)' : '' ?></p><?php endif; ?>
        <?php if (($rr['decided_by'] ?? '') === 'auto'): ?><p class="muted small">Satıcı süresi içinde yanıtlamadığı için kendiliğinden onaylandı.</p><?php endif; ?>
        <form class="form grid-2" method="post" action="<?= e(url('/yonetim/iadeler/' . $rr['id'])) ?>">
            <?= csrf_field() ?>
            <label>Durum<select name="status"><?php foreach ($statuses as $k => $l): ?><option value="<?= e($k) ?>" <?= $rr['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
            <label>Müşteriye not<input name="admin_note" value="<?= e($rr['admin_note']) ?>" placeholder="ör. Kargo kodu: 123456 ile ücretsiz gönderebilirsiniz"></label>
            <?= implode('', (array) app()->events()->filter('shop.admin.return_fields', [], ['request' => $rr])) ?>
            <label class="check"><input type="checkbox" name="notify" value="1" checked> Müşteriye e-posta gönder</label>
            <div class="form-actions"><button class="btn btn-primary">Kaydet</button></div>
        </form>
    </section>
<?php endforeach; ?>
<?php if (!$rows): ?><section class="card"><p class="muted">Talep yok.</p></section><?php endif; ?>
<?= $this->insert('system::pagination', ['page' => $page, 'pages' => $pages]) ?>
