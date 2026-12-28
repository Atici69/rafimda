<?php /** @var array $o @var array $packages */ ?>
<section class="box"><h2>Satıcı faturaları</h2>
    <ul style="list-style:none;padding:0;margin:0">
    <?php foreach ($packages as $pk): ?>
        <li style="padding:4px 0"><?= e($pk['vendor_name']) ?> <span class="muted small">(paket <?= e($pk['number']) ?><?= $pk['invoice_number'] !== '' ? ', fatura no ' . e($pk['invoice_number']) : '' ?>)</span> ·
            <a href="<?= e(url('/siparis/' . $o['track_token'] . '/satici-fatura/' . $pk['id'])) ?>" target="_blank" rel="noopener nofollow" style="color:var(--action);font-weight:600">Faturayı indir</a></li>
    <?php endforeach; ?>
    </ul>
</section>
