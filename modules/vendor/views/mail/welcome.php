<?php /** @var array $v @var string $link @var string $login */ ?>
<p>Merhaba <?= e($v['contact_name']) ?>,</p>
<p><strong><?= e($v['name']) ?></strong> mağazanız için Rafımda satıcı hesabınız açıldı.</p>
<p>Aşağıdaki bağlantıdan kendi şifrenizi belirleyin. Bağlantı 3 gün geçerlidir; süresi dolarsa giriş sayfasındaki "Şifremi unuttum" ile yenisini isteyebilirsiniz.</p>
<p><a href="<?= e($link) ?>" style="display:inline-block;background:#f27a1a;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none">Şifremi belirle</a></p>
<p>İlk girişte satıcı sözleşmesini okuyup onaylamanız istenir. Giriş adresi: <a href="<?= e($login) ?>"><?= e($login) ?></a></p>
