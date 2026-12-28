<?php /** @var array $report @var string $link @var string $code @var array $recent */
use Sp\Modules\Vendor\Vendors;
?>
<section class="card">
    <h2>Rafımda'nın davet bağlantısı</h2>
    <label>Bağlantı<input value="<?= e($link) ?>" readonly onclick="this.select()"></label>
    <label>Kod<input value="<?= e($code) ?>" readonly onclick="this.select()"></label>
    <p class="help">Reklamlarda ve birebir görüşmelerde kullanın; bu bağlantıyla gelen başvurular "Rafımda daveti" olarak işaretlenir (davet payı yazılmaz, davetli indirimi uygulanır). Ödül oranları: Ayarlar › Pazaryeri. Firmalara toplu e-posta/SMS tanıtımı İYS ve ticari ileti kurallarına tabidir.</p>
</section>
<section class="card"><h2>Davet edenler</h2><div class="table-wrap"><table class="table">
    <thead><tr><th>Davet eden</th><th class="right">Başvuru</th><th class="right">Açılan mağaza</th><th class="right">Yazılan davet payı</th></tr></thead>
    <tbody>
    <?php foreach ($report as $r): ?>
        <tr><td><?= e($r['name']) ?><?= $r['is_platform'] ? ' (Rafımda)' : '' ?> <span class="muted small"><?= e($r['invite_code']) ?></span></td>
            <td class="right"><?= (int) $r['applied'] ?></td><td class="right"><?= (int) $r['approved'] ?></td><td class="right"><?= e(money((float) $r['rewards'])) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$report): ?><tr><td colspan="4" class="muted">Henüz davetle gelen başvuru yok.</td></tr><?php endif; ?>
    </tbody>
</table></div></section>
<?php if ($recent): ?>
<section class="card"><h2>Son davetli başvurular</h2><table class="table">
    <?php foreach ($recent as $x): ?><tr><td><a href="<?= e(url('/yonetim/saticilar/' . $x['id'])) ?>"><?= e($x['name']) ?></a></td><td><?= e($x['inviter']) ?></td><td><?= e(Vendors::STATUSES[$x['status']] ?? $x['status']) ?></td><td class="small"><?= e(date('d.m.Y', strtotime((string) $x['created_at']))) ?></td></tr><?php endforeach; ?>
</table></section>
<?php endif; ?>
