<?php /** @var array $lists */ $this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'noindex' => true]); ?>
<div class="container shop-page">
    <h1>Listelerim</h1>
    <?= $this->insert('account/_nav', ['active' => '/hesabim/listelerim']) ?>
    <form class="box form-inline" method="post" action="<?= e(url('/hesabim/listelerim')) ?>" style="max-width:620px"><?= csrf_field() ?>
        <label style="flex:1">Yeni liste<input name="name" maxlength="80" required placeholder="ör. Ev için, Hediye fikirleri"></label>
        <button class="btn btn-primary">Oluştur</button>
    </form>
    <?php if ($lists): ?>
        <div class="list-grid">
            <?php foreach ($lists as $l): ?>
                <a class="box list-card" href="<?= e(url('/hesabim/listelerim/' . $l['id'])) ?>"><strong><?= e($l['name']) ?></strong>
                    <span class="muted small"><?= (int) $l['item_count'] ?> ürün<?= $l['is_public'] ? ' · paylaşımda' : '' ?></span></a>
            <?php endforeach; ?>
        </div>
    <?php else: ?><div class="empty"><p>Henüz listeniz yok. Ürün sayfalarındaki "Listeye ekle" düğmesiyle ya da buradan liste oluşturabilirsiniz.</p></div><?php endif; ?>
</div>
