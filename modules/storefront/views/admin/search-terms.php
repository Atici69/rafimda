<?php /** @var array $top @var array $zero */ ?>
<section class="card">
    <div class="card-head"><h2>En çok arananlar</h2><span class="muted">Son 30 gün</span></div>
    <p class="muted small">En az iki kez aranan ve sonucu olan terimler vitrinde "Popüler aramalar" olarak görünür. Uygun olmayan bir terimi gizleyebilirsiniz. Kimin aradığı kaydedilmez; e-posta ya da telefona benzeyen aramalar hiç kaydedilmez.</p>
    <?php if ($top): ?>
    <table class="table"><thead><tr><th>Terim</th><th>Aranma</th><th>Son sonuç sayısı</th><th>Popülerde</th><th></th></tr></thead><tbody>
    <?php foreach ($top as $t): ?>
        <tr><td><a href="<?= e(url('/ara?q=' . rawurlencode($t['term']))) ?>" target="_blank"><?= e($t['term']) ?></a></td><td><?= (int) $t['hits'] ?></td><td><?= (int) $t['results'] ?></td>
            <td><?= $t['hidden'] ? 'Gizli' : ((int) $t['hits'] >= 2 ? 'Görünür' : 'Henüz değil') ?></td>
            <td><form method="post" action="<?= e(url('/yonetim/aramalar/' . (int) $t['id'] . '/gizle')) ?>"><?= csrf_field() ?><button class="btn btn-small"><?= $t['hidden'] ? 'Göster' : 'Gizle' ?></button></form></td></tr>
    <?php endforeach; ?>
    </tbody></table>
    <?php else: ?><p class="muted">Henüz arama yok.</p><?php endif; ?>
</section>
<section class="card">
    <div class="card-head"><h2>Sonuç vermeyen aramalar</h2><span class="muted">Satıcılara hangi ürünlerin arandığını gösterir</span></div>
    <?php if ($zero): ?>
    <table class="table"><thead><tr><th>Terim</th><th>Aranma</th><th>Son arama</th></tr></thead><tbody>
    <?php foreach ($zero as $t): ?>
        <tr><td><?= e($t['term']) ?></td><td><?= (int) $t['hits'] ?></td><td><?= e(date('d.m.Y H:i', strtotime((string) $t['last_at']))) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
    <?php else: ?><p class="muted">Sonuçsuz arama yok.</p><?php endif; ?>
</section>
