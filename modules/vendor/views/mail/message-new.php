<?php /** @var string $number @var string $to @var string|null $link */ ?>
<?php if ($to === "seller"): ?><p><?= e($number) ?> numaralı paketiniz için müşteriden yeni mesaj var. Satıcı panelinde Mesajlar bölümünden yanıtlayın.</p>
<?php else: ?><p><?= e($number) ?> numaralı siparişinizle ilgili satıcı yanıt verdi.</p><?php if (!empty($link)): ?><p><a href="<?= e($link) ?>">Yazışmayı sipariş sayfanızda görün</a></p><?php endif; ?><?php endif; ?>
