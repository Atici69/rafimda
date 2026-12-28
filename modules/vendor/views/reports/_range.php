<?php /** @var string $from @var string $to @var array $hidden */ ?>
<form class="inline-form" method="get">
    <?php foreach ($hidden as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
    <label class="small">Başlangıç<input type="date" name="bas" value="<?= e($from) ?>"></label>
    <label class="small">Bitiş<input type="date" name="bit" value="<?= e($to) ?>"></label>
    <button class="btn btn-light">Göster</button>
    <a class="btn btn-light" href="?<?= e(http_build_query($hidden + ['bas' => $from, 'bit' => $to, 'indir' => '1'])) ?>">Excel indir</a>
</form>
