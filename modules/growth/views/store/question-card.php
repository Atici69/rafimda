<?php /** Tek soru-cevap kartı. @var array $q */
use Sp\Modules\Growth\Growth;
use Sp\Modules\Marketing\Reviews;
$media = app()->container->get('media');
$seller = (string) ($q['vendor_name'] ?? '') !== '' ? (string) $q['vendor_name'] : (string) setting('site.name', 'Rafımda');
$mask = class_exists(Reviews::class) ? Reviews::maskName((string) $q['name']) : mb_substr((string) $q['name'], 0, 1) . '***'; ?>
<article class="qac">
    <p class="qac-q"><?= nl2br(e((string) $q['question'])) ?></p>
    <p class="muted small"><?= e($mask) ?> · <?= e(date('d.m.Y', strtotime((string) $q['created_at']))) ?></p>
    <div class="qac-a">
        <div class="qac-seller"><?php if (!empty($q['vendor_logo'])): ?><img src="<?= e($media->url((string) $q['vendor_logo'], 'thumb')) ?>" alt="" width="32" height="32"><?php else: ?><span class="ph" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($seller, 0, 1))) ?></span><?php endif; ?>
            <span><strong><?= e($seller) ?> satıcısının cevabı</strong><?php if (($in = Growth::answeredIn($q)) !== ''): ?><span class="small muted"><?= e($in) ?></span><?php endif; ?></span></div>
        <p><?= nl2br(e((string) $q['answer'])) ?></p>
    </div>
    <details class="rv-report small"><summary>Bildir</summary>
        <form method="post" action="<?= e(url('/soru/' . $q['id'] . '/bildir')) ?>"><?= csrf_field() ?>
            <select name="reason" required aria-label="Bildirme sebebi"><option value="">Sebep seçin</option><?php foreach (Growth::REPORT_REASONS as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select>
            <button class="btn btn-sm">Gönder</button></form></details>
</article>
