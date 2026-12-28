<?php /** @var array $rows @var string $status */ ?>
<?php use Sp\Modules\Marketing\Reviews; $media = app()->container->has('media') ? app()->container->get('media') : null; ?>
<div class="toolbar"><?php foreach (['pending' => 'Onay bekleyen', 'reported' => 'Bildirilen', 'approved' => 'Yayında', 'rejected' => 'Reddedilen'] as $k => $v): ?>
    <a class="btn <?= $status === $k ? 'btn-primary' : 'btn-ghost' ?>" href="?durum=<?= $k ?>"><?= $v ?></a><?php endforeach; ?></div>
<?php foreach ($rows as $rv): ?>
<section class="card">
    <div class="card-head"><h2><?= str_repeat('★', (int) $rv['rating']) ?> <?= e($rv['title']) ?></h2>
        <span class="small"><a href="<?= e(url('/yonetim/urunler/' . $rv['product_id'])) ?>"><?= e((string) $rv['product_name']) ?></a> · <?= e($rv['name']) ?><?= $rv['verified'] ? ' · <span class="badge badge-ok">Satın aldı</span>' : '' ?> · <?= e(date('d.m.Y H:i', strtotime((string) $rv['created_at']))) ?></span></div>
    <?php if ((int) ($rv['reports'] ?? 0) > 0): ?><p><span class="badge badge-warn"><?= (int) $rv['reports'] ?> bildirim</span><?= (int) $rv['reports'] >= Reviews::REPORT_LIMIT ? ' Bildirimler nedeniyle yayından kaldırıldı; yeniden yayınlayabilir ya da reddedebilirsiniz.' : '' ?></p><?php endif; ?>
    <p><?= nl2br(e($rv['body'])) ?></p>
    <?php if ($media && ($ph = Reviews::photos($rv))): ?><p><?php foreach ($ph as $path): ?><a href="<?= e($media->url($path, 'large')) ?>" target="_blank" rel="noopener"><img src="<?= e($media->url($path, 'thumb')) ?>" alt="" width="80" height="80" style="object-fit:cover;border-radius:6px;margin-right:4px"></a><?php endforeach; ?></p><?php endif; ?>
    <form class="form" method="post" action="<?= e(url('/yonetim/yorumlar/' . $rv['id'])) ?>">
        <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($status) ?>">
        <label>Mağaza yanıtı (isteğe bağlı)<textarea name="reply" rows="2"><?= e($rv['reply']) ?></textarea></label>
        <div class="form-actions"><button class="btn btn-primary" name="status" value="approved">Yayınla</button>
            <button class="btn btn-danger" name="status" value="rejected">Reddet</button></div>
    </form>
</section>
<?php endforeach; ?>
<?php if (!$rows): ?><section class="card"><p class="muted">Bu listede yorum yok.</p></section><?php endif; ?>
