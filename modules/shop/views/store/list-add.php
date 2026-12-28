<?php /** @var array $p @var bool $logged @var array $lists */ ?>
<details class="list-add">
    <summary class="btn btn-ghost btn-sm">+ Listeye ekle</summary>
    <div class="box">
        <?php if (!$logged): ?>
            <p class="small">Liste oluşturmak için <a href="<?= e(url('/hesabim/giris')) ?>">giriş yapın</a>.</p>
        <?php else: ?>
            <?php foreach ($lists as $l): ?>
                <form method="post" action="<?= e(url('/hesabim/listelerim/' . $l['id'] . '/ekle')) ?>" class="list-add-row"><?= csrf_field() ?>
                    <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>"><button class="btn btn-light btn-sm"><?= e($l['name']) ?> <span class="muted">(<?= (int) $l['item_count'] ?>)</span></button></form>
            <?php endforeach; ?>
            <form method="post" action="<?= e(url('/hesabim/listelerim')) ?>" class="form-inline"><?= csrf_field() ?>
                <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                <input name="name" maxlength="80" required placeholder="Yeni liste adı" aria-label="Yeni liste adı"><button class="btn btn-sm">Oluştur ve ekle</button>
            </form>
        <?php endif; ?>
    </div>
</details>
