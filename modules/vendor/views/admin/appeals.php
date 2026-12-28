<?php /** @var array $rows @var int $page @var int $pages @var string $status */
$tabs = ['pending' => 'İncelenecek', 'accepted' => 'Kabul edilen', 'rejected' => 'Reddedilen']; ?>
<div class="tabs"><a href="<?= e(url('/yonetim/satici-urunleri?durum=locked')) ?>">← Kilitli ürünler</a><?php foreach ($tabs as $k => $l): ?><a href="<?= e(url('/yonetim/satici-urunleri/talepler?durum=' . $k)) ?>" class="<?= $status === $k ? 'is-on' : '' ?>"><?= e($l) ?></a><?php endforeach; ?></div>
<?php foreach ($rows as $a): ?>
<section class="card">
    <h2><a href="<?= e(url('/yonetim/urunler/' . $a['product_id'])) ?>"><?= e($a['product_name']) ?></a> · <a href="<?= e(url('/yonetim/saticilar/' . $a['vendor_id'])) ?>"><?= e($a['vendor_name']) ?></a></h2>
    <p class="small muted"><?= e(date('d.m.Y H:i', strtotime((string) $a['created_at']))) ?> · Kilit sebebi: <?= e($a['lock_reason']) ?></p>
    <p style="white-space:pre-line"><?= e($a['message']) ?></p>
    <?php if ($a['file_path'] !== ''): ?><p><a class="btn btn-sm" target="_blank" rel="noopener" href="<?= e(url('/yonetim/satici-urunleri/talepler/' . $a['id'] . '/belge')) ?>">Belgeyi aç</a></p><?php endif; ?>
    <?php if ($a['status'] === 'pending'): ?>
        <form class="form" method="post" action="<?= e(url('/yonetim/satici-urunleri/talepler/' . $a['id'])) ?>"><?= csrf_field() ?>
            <label>Not (retle zorunlu, satıcıya gider)<textarea name="note" rows="2" maxlength="2000"></textarea></label>
            <div class="toolbar"><button class="btn btn-primary" name="karar" value="kabul">Kilidi kaldır, yayına al</button>
                <button class="btn btn-danger" name="karar" value="ret">Reddet</button></div>
        </form>
    <?php else: ?>
        <p><strong><?= $a['status'] === 'accepted' ? 'Kabul edildi' : 'Reddedildi' ?></strong><?= $a['admin_note'] !== '' ? ': ' . e($a['admin_note']) : '' ?></p>
    <?php endif; ?>
</section>
<?php endforeach; ?>
<?php if (!$rows): ?><section class="card"><p class="muted">Talep yok.</p></section><?php endif; ?>
<?= $this->insert('system::pagination', ['page' => $page, 'pages' => $pages]) ?>
