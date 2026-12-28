<?php /** @var array $rows */ ?>
<section class="card"><h2>Yeni duyuru</h2><form class="form" method="post" action="<?= e(url('/yonetim/duyurular')) ?>"><?= csrf_field() ?>
    <label>Başlık<input name="title" required maxlength="190"></label>
    <label>Metin<textarea name="body" rows="5" required minlength="10" maxlength="10000"></textarea></label>
    <label><input type="checkbox" name="important" value="1"> Önemli (satıcı panelinde öne çıkar)</label>
    <label><input type="checkbox" name="email" value="1"> Onaylı bütün satıcılara e-posta da gönder</label>
    <div class="form-actions"><button class="btn btn-primary">Yayınla</button></div>
</form></section>
<section class="card"><h2>Yayınlanan duyurular</h2><table class="table"><thead><tr><th>Tarih</th><th>Başlık</th><th>E-posta</th></tr></thead><tbody>
<?php foreach ($rows as $a): ?><tr><td class="small"><?= e(date('d.m.Y H:i', strtotime((string) $a['published_at']))) ?></td><td><?= $a['important'] ? '<span class="badge badge-warn">Önemli</span> ' : '' ?><?= e($a['title']) ?></td><td class="small"><?= (int) $a['emailed'] ?> satıcı</td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="3" class="muted">Henüz duyuru yok.</td></tr><?php endif; ?>
</tbody></table></section>
