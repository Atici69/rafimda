<?php /** @var array|null $v @var array $others @var array|null $rating */
use Sp\Modules\Catalog\Catalog;
if (!$v) { return; } ?>
<div class="pd-seller" style="border:1px solid #e3e9f1;border-radius:12px;padding:12px 14px;margin:14px 0;display:flex;flex-direction:column;gap:8px">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px">
        <span>Satıcı: <a href="<?= e(url('/magaza/' . $v['slug'])) ?>"><strong><?= e($v['name']) ?></strong></a>
            <?php if (!empty($rating['count'])): ?><span class="muted small"> · <?= e(str_replace('.', ',', (string) $rating['avg'])) ?> puan</span><?php endif; ?></span>
        <a class="btn btn-light" href="<?= e(url('/magaza/' . $v['slug'])) ?>">Mağazaya git</a>
    </div>
    <?php if ($others): ?>
        <div class="pd-other-sellers">
            <strong>Bu ürün diğer satıcılarda</strong>
            <ul style="list-style:none;margin:6px 0 0;padding:0">
                <?php foreach ($others as $o): ?>
                    <li style="display:flex;justify-content:space-between;gap:10px;padding:6px 0;border-top:1px solid #eef2f7">
                        <span><?= e($o['vendor_name']) ?></span>
                        <span><strong><?= e(money((float) $o['price'])) ?></strong> · <a href="<?= e(Catalog::productUrl($o)) ?>">Ürüne git</a></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
</div>
