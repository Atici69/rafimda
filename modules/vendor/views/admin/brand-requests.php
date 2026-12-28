<?php /** @var array $rows @var array $brands */ ?>
<p class="muted">Satıcının ürün eklerken yazdığı ve listede olmayan markalar burada onay bekler. Onaylanana kadar ürün satışta kalır, marka vitrinde görünmez. Yeni markaların onaysız açılması Ayarlar › Pazaryeri bölümünden değiştirilebilir.</p>
<?php foreach ($rows as $b): ?>
<section class="card">
    <h2><?= e($b['name']) ?></h2>
    <p class="small muted"><?= e($b['vendor_name']) ?> · <?= (int) $b['product_count'] ?> ürün · <?= e(date('d.m.Y H:i', strtotime((string) $b['created_at']))) ?></p>
    <form class="inline-form" method="post" action="<?= e(url('/yonetim/marka-talepleri/' . $b['id'])) ?>"><?= csrf_field() ?><input type="hidden" name="islem" value="approve"><button class="btn btn-primary btn-sm">Onayla</button></form>
    <form class="inline-form" method="post" action="<?= e(url('/yonetim/marka-talepleri/' . $b['id'])) ?>"><?= csrf_field() ?><input type="hidden" name="islem" value="merge">
        <select name="target_id" required><option value="">Var olan markayla birleştir</option><?php foreach ($brands as $x): ?><option value="<?= (int) $x['id'] ?>"><?= e($x['name']) ?></option><?php endforeach; ?></select>
        <button class="btn btn-sm">Birleştir</button></form>
    <form class="inline-form" method="post" action="<?= e(url('/yonetim/marka-talepleri/' . $b['id'])) ?>"><?= csrf_field() ?><input type="hidden" name="islem" value="reject">
        <input name="note" placeholder="Ret gerekçesi" size="22" required><button class="btn btn-sm btn-danger">Reddet</button></form>
</section>
<?php endforeach; ?>
<?php if (!$rows): ?><section class="card muted">Bekleyen marka talebi yok.</section><?php endif; ?>
