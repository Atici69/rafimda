<?php /** @var array $v @var string $iban */ ?>
<p>Merhaba <?= e($v['contact_name']) ?>,</p>
<p><?= e($v['name']) ?> mağazası için hakediş IBAN'ını <strong><?= e(substr($iban, 0, 4) . ' **** ' . substr($iban, -4)) ?></strong> olarak değiştirme talebi aldık. Talep incelendikten sonra size haber vereceğiz; onaylanana kadar ödemeler kayıtlı hesabınıza yapılır.</p>
<p><strong>Bu talebi siz yapmadıysanız</strong> hemen satıcı paneli şifrenizi değiştirin ve bize bu e-postayı yanıtlayarak bildirin.</p>
