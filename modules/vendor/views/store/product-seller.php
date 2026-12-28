<?php /** @var array|null $v @var array $others @var array|null $rating @var array $p @var array|null $estimate */
use Sp\Modules\Catalog\Catalog;
use Sp\Modules\Vendor\Complaints;
use Sp\Modules\Vendor\Delivery;
if (!$v) { return; } ?>
<div class="pd-seller" style="border:1px solid #e3e9f1;border-radius:12px;padding:12px 14px;margin:14px 0;display:flex;flex-direction:column;gap:8px">
    <?php if ($estimate): ?>
        <div class="pd-delivery"><strong>Tahmini teslim: <?= e(Delivery::range($estimate['from'], $estimate['to'])) ?></strong>
            <span class="muted small"> · <?= e(Delivery::day($estimate['ship'])) ?> tarihine kadar kargoda</span>
            <?php if ($dl = Delivery::orderDeadline()): ?><div class="small order-by">Siparişi <span class="countdown" data-end="<?= e(date('c', $dl)) ?>" aria-label="Kalan süre"><span>--</span>:<span>--</span>:<span>--</span></span> içinde verirseniz bu tarih geçerli.</div><?php endif; ?></div>
    <?php endif; ?>
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px">
        <span>Satıcı: <a href="<?= e(url('/magaza/' . $v['slug'])) ?>"><strong><?= e($v['name']) ?></strong></a>
            <?php if (!$v['is_platform']): ?><span class="badge small" title="Zamanında kargo, iptal oranı, soru cevaplama ve müşteri puanından hesaplanır">Satıcı puanı <?= e(\Sp\Modules\Vendor\Scores::format($v['score'] === null ? null : (float) $v['score'])) ?></span><?php endif; ?>
            <?php if (!empty($rating['count'])): ?><span class="muted small"> · <?= e(str_replace('.', ',', (string) $rating['avg'])) ?> / 5 (<?= (int) $rating['count'] ?>)</span><?php endif; ?></span>
        <span style="display:flex;gap:6px;flex-wrap:wrap">
            <?php if (!$v['is_platform']): ?><form method="post" action="<?= e(url('/magaza/' . $v['slug'] . '/takip')) ?>"><?= csrf_field() ?><input type="hidden" name="geri" value="urun">
                <button class="btn btn-light"><?= !empty($following) ? 'Takiptesin' : 'Takip et' ?><?= (int) ($v['follower_count'] ?? 0) > 0 ? ' · ' . (int) $v['follower_count'] : '' ?></button></form><?php endif; ?>
            <a class="btn btn-light" href="<?= e(url('/magaza/' . $v['slug'])) ?>">Mağazaya git</a>
        </span>
    </div>
    <?php if (!empty($badges)): ?><div class="seller-badges"><?php foreach ($badges as $bd): ?><span class="badge badge-ok" title="<?= e($bd['hint']) ?>"><?= e($bd['label']) ?></span> <?php endforeach; ?></div><?php endif; ?>
    <?php if (trim((string) ($v['ship_note'] ?? '')) !== ''): ?><p class="small" style="margin:0"><strong>Satıcının notu:</strong> <?= e((string) $v['ship_note']) ?></p><?php endif; ?>
    <details class="small"><summary>Satıcı bilgileri</summary><?= $this->insert('vendor::store/seller-identity', ['v' => $v]) ?></details>
    <?php if (!empty($p) && (($p['origin'] ?? '') !== '' || ($p['manufacturer'] ?? '') !== '' || ($p['importer_info'] ?? '') !== '' || trim((string) ($p['safety_info'] ?? '')) !== '')): ?>
    <details class="small"><summary>Ürün güvenliği bilgileri</summary><dl class="seller-identity small" style="display:grid;grid-template-columns:max-content 1fr;gap:2px 10px;margin:6px 0">
        <?php if ($p['origin'] !== ''): ?><dt>Menşei</dt><dd><?= e($p['origin']) ?></dd><?php endif; ?>
        <?php if ($p['manufacturer'] !== ''): ?><dt>Üretici</dt><dd><?= e($p['manufacturer']) ?></dd><?php endif; ?>
        <?php if ($p['importer_info'] !== ''): ?><dt>İthalatçı</dt><dd><?= e($p['importer_info']) ?></dd><?php endif; ?>
        <?php if (trim((string) $p['safety_info']) !== ''): ?><dt>Uyarılar</dt><dd><?= nl2br(e((string) $p['safety_info'])) ?></dd><?php endif; ?>
    </dl></details>
    <?php endif; ?>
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
    <details class="small" id="sikayet"><summary>Bu ürünü şikâyet et</summary>
        <form class="form-stack" method="post" action="<?= e(url('/urun/' . $p['id'] . '/sikayet')) ?>" enctype="multipart/form-data" style="margin-top:8px">
            <?= csrf_field() ?>
            <label>Konu<select name="reason" required><option value="">Seçin</option><?php foreach (Complaints::REASONS as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></label>
            <label>Açıklama<textarea name="detail" rows="3" required minlength="10" maxlength="4000"></textarea></label>
            <div class="grid-2"><label>Adınız<input name="name" maxlength="160"></label><label>E-posta (sonucu bildirmek için)<input type="email" name="email" required maxlength="190"></label></div>
            <label>Ekran görüntüsü ya da belge (isteğe bağlı, PDF/JPG/PNG)<input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png"></label>
            <input type="text" name="website" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">
            <button class="btn btn-light">Şikâyeti gönder</button>
        </form>
    </details>
</div>
