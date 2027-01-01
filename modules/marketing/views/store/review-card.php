<?php /** Tek yorum kartı. @var array $rv @var bool $full */
use Sp\Modules\Marketing\Reviews;
$media = app()->container->has('media') ? app()->container->get('media') : null;
$r = (int) $rv['rating']; ?>
<article class="rvc">
    <div class="rvc-top"><span class="stars" aria-label="5 üzerinden <?= $r ?>"><?= str_repeat('★', $r) . str_repeat('☆', 5 - $r) ?></span>
        <span class="muted small"><?= e(Reviews::maskName((string) $rv['name'])) ?> · <?= e(date('d.m.Y', strtotime((string) $rv['created_at']))) ?></span></div>
    <?php if (trim((string) $rv['title']) !== ''): ?><strong class="rvc-title"><?= e((string) $rv['title']) ?></strong><?php endif; ?>
    <p class="rvc-body<?= empty($full) ? ' clamp' : '' ?>"><?= nl2br(e((string) $rv['body'])) ?></p>
    <?php if ($media && ($ph = Reviews::photos($rv))): ?>
        <div class="rvc-photos"><?php foreach (array_slice($ph, 0, 3) as $path): ?><a href="<?= e($media->url($path, 'large')) ?>" target="_blank" rel="noopener"><img src="<?= e($media->url($path, 'thumb')) ?>" alt="Müşteri fotoğrafı" width="64" height="64" loading="lazy"></a><?php endforeach; ?></div>
    <?php endif; ?>
    <?php if (trim((string) ($rv['seller_reply'] ?? '')) !== ''): ?><div class="rv-reply"><strong><?= e((string) ($rv['vendor_name'] ?: 'Satıcı')) ?> yanıtı:</strong> <?= nl2br(e((string) $rv['seller_reply'])) ?></div><?php endif; ?>
    <?php if (trim((string) $rv['reply']) !== ''): ?><div class="rv-reply"><strong><?= e(setting('site.name', 'Rafımda')) ?>:</strong> <?= nl2br(e((string) $rv['reply'])) ?></div><?php endif; ?>
    <div class="rvc-foot">
        <span class="small"><?php if ((string) ($rv['vendor_name'] ?? '') !== ''): ?><a href="<?= e(url('/magaza/' . $rv['vendor_slug'])) ?>"><?= e((string) $rv['vendor_name']) ?></a> satıcısından alındı<?php elseif ($rv['verified']): ?><span class="verified">✓ Bu ürünü satın aldı</span><?php endif; ?></span>
        <span class="rvc-actions">
            <form method="post" action="<?= e(url('/yorum/' . $rv['id'] . '/faydali')) ?>" data-helpful><?= csrf_field() ?><button class="btn-link small" aria-label="Bu yorumu faydalı buldum">👍 <span data-count><?= (int) $rv['helpful_count'] ?></span></button></form>
            <details class="rv-report small"><summary aria-label="Yorumu bildir">Bildir</summary>
                <form method="post" action="<?= e(url('/yorum/' . $rv['id'] . '/bildir')) ?>" class="inline-form"><?= csrf_field() ?>
                    <select name="reason" required aria-label="Bildirme sebebi"><option value="">Sebep seçin</option><?php foreach (Reviews::REPORT_REASONS as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select>
                    <button class="btn btn-light btn-sm">Gönder</button></form></details>
        </span>
    </div>
</article>
