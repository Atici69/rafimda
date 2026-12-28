<?php /** @var array $list @var array $rows @var string $shareUrl @var \Sp\Modules\Storefront\Storefront $store */ $this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'noindex' => true]); ?>
<div class="container shop-page">
    <h1><?= e($list['name']) ?></h1>
    <?= $this->insert('account/_nav', ['active' => '/hesabim/listelerim']) ?>
    <form class="box form-inline" method="post" action="<?= e(url('/hesabim/listelerim/' . $list['id'])) ?>"><?= csrf_field() ?>
        <label style="flex:1">Liste adı<input name="name" maxlength="80" required value="<?= e($list['name']) ?>"></label>
        <label class="check"><input type="checkbox" name="is_public" value="1" <?= $list['is_public'] ? 'checked' : '' ?>> <span>Bağlantıyla paylaş</span></label>
        <button class="btn">Kaydet</button>
    </form>
    <?php if ($list['is_public']): ?><p class="small">Paylaşım bağlantısı: <input readonly value="<?= e($shareUrl) ?>" onclick="this.select()" style="width:min(520px,100%)" aria-label="Paylaşım bağlantısı"></p><?php endif; ?>
    <?php if ($rows): ?>
        <div class="grid cols-4">
            <?php foreach ($rows as $p): ?><div><?= $this->insert('partials/product-card', ['p' => $p, 'store' => $store]) ?>
                <form method="post" action="<?= e(url('/hesabim/listelerim/' . $list['id'] . '/cikar/' . $p['id'])) ?>"><?= csrf_field() ?><button class="btn btn-ghost btn-sm">Listeden çıkar</button></form></div><?php endforeach; ?>
        </div>
    <?php else: ?><div class="empty"><p>Bu listede ürün yok. Ürün sayfasındaki "Listeye ekle" düğmesiyle ekleyebilirsiniz.</p></div><?php endif; ?>
    <form method="post" action="<?= e(url('/hesabim/listelerim/' . $list['id'] . '/sil')) ?>" onsubmit="return confirm('Liste silinsin mi?')" style="margin-top:16px"><?= csrf_field() ?><button class="btn btn-ghost">Listeyi sil</button></form>
</div>
