<?php /** @var array $pending @var array $recent @var array $restricted */ ?>
<p class="muted small">Korumalı markada yalnızca yetkisi onaylanan satıcılar yeni ürün ekleyebilir ya da ürününü düzenleyebilir. Marka sahibi ve yetkili satıcı başvuruları burada.</p>
<section class="card"><h2>İnceleme bekleyen (<?= count($pending) ?>)</h2>
<?php foreach ($pending as $a): ?>
    <div style="border-top:1px solid #eef2f7;padding:10px 0">
        <p><strong><?= e($a['brand_name']) ?></strong> · <?= e($a['vendor_name']) ?> · <?= e($a['role'] === 'owner' ? 'Marka sahibi' : 'Yetkili satıcı') ?><?= $a['expires_at'] ? ' · belge ' . e(date('d.m.Y', strtotime((string) $a['expires_at']))) . ' tarihine kadar' : '' ?>
            · <a href="<?= e(url('/yonetim/marka-yetkileri/' . $a['id'] . '/belge')) ?>" target="_blank" rel="noopener">Belgeyi aç</a></p>
        <?php if ($a['note'] !== ''): ?><p class="small muted"><?= e($a['note']) ?></p><?php endif; ?>
        <form class="form" method="post" action="<?= e(url('/yonetim/marka-yetkileri/' . $a['id'])) ?>"><?= csrf_field() ?>
            <label><input type="checkbox" name="restrict" value="1" <?= $a['restricted'] || $a['role'] === 'owner' ? 'checked' : '' ?>> Onaylayınca markayı korumaya al</label>
            <label>Ret sebebi (reddederseniz satıcıya gider)<input name="reason" maxlength="500"></label>
            <div class="form-actions"><button class="btn btn-primary" name="decision" value="approve">Onayla</button><button class="btn btn-danger" name="decision" value="reject">Reddet</button></div>
        </form>
    </div>
<?php endforeach; ?>
<?php if (!$pending): ?><p class="muted">Bekleyen başvuru yok.</p><?php endif; ?>
</section>
<section class="card"><h2>Korumalı markalar</h2>
    <table class="table"><thead><tr><th>Marka</th><th>Yetkili satıcı</th><th></th></tr></thead><tbody>
    <?php foreach ($restricted as $b): ?><tr><td><?= e($b['name']) ?></td><td><?= (int) $b['sellers'] ?></td><td>
        <form class="inline-form" method="post" action="<?= e(url('/yonetim/marka-yetkileri/koruma')) ?>"><?= csrf_field() ?><input type="hidden" name="brand_id" value="<?= (int) $b['id'] ?>"><input type="hidden" name="restricted" value="0"><button class="btn btn-light btn-sm">Korumayı kaldır</button></form></td></tr><?php endforeach; ?>
    <?php if (!$restricted): ?><tr><td colspan="3" class="muted">Korumalı marka yok.</td></tr><?php endif; ?>
    </tbody></table>
    <form class="inline-form" method="post" action="<?= e(url('/yonetim/marka-yetkileri/koruma')) ?>"><?= csrf_field() ?><input type="hidden" name="restricted" value="1">
        <input name="brand" placeholder="Marka adı" required><button class="btn btn-light">Korumaya al</button></form>
</section>
<section class="card"><h2>Son kararlar</h2><table class="table"><tbody>
    <?php foreach ($recent as $a): ?><tr><td class="small"><?= $a['decided_at'] ? e(date('d.m.Y', strtotime((string) $a['decided_at']))) : '' ?></td><td><?= e($a['brand_name']) ?></td><td><?= e($a['vendor_name']) ?></td><td><?= e($a['status'] === 'approved' ? 'Onaylandı' : 'Reddedildi') ?></td><td class="small"><?= e((string) $a['reason']) ?></td></tr><?php endforeach; ?>
    <?php if (!$recent): ?><tr><td class="muted">Henüz karar yok.</td></tr><?php endif; ?>
</tbody></table></section>
