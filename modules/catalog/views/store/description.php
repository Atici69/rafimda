<?php /** Ürün açıklaması şablonu (kaçışlı). @var array $highlights @var string $about @var array $specs @var string $box @var string $warranty @var string $dispatch @var array $info @var array $cfg */
$has = ['highlights' => (bool) $highlights, 'about' => $about !== '', 'specs' => (bool) $specs, 'box' => $box !== '', 'warranty' => $warranty !== '' || $dispatch !== '', 'info' => (bool) $info]; ?>
<div class="pd-tpl">
    <?php foreach ($cfg['sections'] as $key => $s): if (!$s['on'] || empty($has[$key])) { continue; } ?>
        <section class="pd-tpl-sec pd-sec-<?= e($key) ?>">
            <h3><?= e($s['title']) ?></h3>
            <?php if ($key === 'highlights'): ?>
                <ul class="pd-tpl-hl"><?php foreach ($highlights as $h): ?><li><span><?= e($h['k']) ?></span><strong><?= e($h['v']) ?></strong></li><?php endforeach; ?></ul>
            <?php elseif ($key === 'about'): ?>
                <div class="pd-tpl-about"><?= $about ?></div>
            <?php elseif ($key === 'specs'): ?>
                <table class="specs"><tbody><?php foreach ($specs as $x): ?><tr><th><?= e($x['k']) ?></th><td><?= e($x['v']) ?></td></tr><?php endforeach; ?></tbody></table>
            <?php elseif ($key === 'box'): ?>
                <p class="pd-tpl-box"><?= e($box) ?></p>
            <?php elseif ($key === 'warranty'): ?>
                <ul class="pd-tpl-war">
                    <?php if ($warranty !== ''): ?><li><strong>Garanti:</strong> <?= e($warranty) ?></li><?php endif; ?>
                    <?php if ($dispatch !== ''): ?><li><strong>Kargo:</strong> <?= e($dispatch) ?></li><?php endif; ?>
                    <li>Kargo ve iade koşulları için <a href="#t-ship" data-tab-link="t-ship">Kargo ve iade</a> sekmesine bakın.</li>
                </ul>
            <?php elseif ($key === 'info'): ?>
                <table class="specs"><tbody><?php foreach ($info as $x): ?><tr><th><?= e($x['k']) ?></th><td><?= e($x['v']) ?></td></tr><?php endforeach; ?></tbody></table>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
    <?php if ($cfg['note'] !== ''): ?><p class="pd-tpl-note"><?= e($cfg['note']) ?></p><?php endif; ?>
</div>
