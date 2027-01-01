<?php /** @var string $error */ ?>
<section class="card" style="max-width:720px">
    <h2>Satıcı sözleşmesi</h2>
    <p>Mağazanız Rafımda yönetimi tarafından açıldı. Satışa başlamadan önce satıcı sözleşmesini ve aydınlatma metnini okuyup onaylamanız gerekiyor.</p>
    <?php if ($error !== ''): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <form class="form" method="post" action="<?= e(url('/satici-paneli/sozlesme')) ?>"><?= csrf_field() ?>
        <label class="check"><input type="checkbox" name="accept_contract" value="1"> <a href="<?= e(url('/sayfa/satici-sozlesmesi')) ?>" target="_blank" rel="noopener">Satıcı sözleşmesini</a> okudum, kabul ediyorum.</label>
        <label class="check"><input type="checkbox" name="accept_kvkk" value="1"> <a href="<?= e(url('/sayfa/gizlilik-ve-kvkk')) ?>" target="_blank" rel="noopener">Aydınlatma metnini</a> okudum.</label>
        <button class="btn btn-primary">Onayla ve devam et</button>
    </form>
    <form method="post" action="<?= e(url('/satici-paneli/cikis')) ?>" style="margin-top:12px"><?= csrf_field() ?><button class="btn btn-ghost btn-sm">Çıkış yap</button></form>
</section>
