<?php /** @var array $t */ ?>
<p>Merhaba <?= e($t['name']) ?>,</p>
<p><strong><?= e($t['subject']) ?></strong> konulu destek talebinizi aldık (<?= e($t['number']) ?>). En geç <?= \Sp\Modules\Support\Support::slaHours() ?> saat içinde yanıt vereceğiz.</p>
<?php if ($t['kind'] === 'customer'): ?><p>Talebinizi bu bağlantıdan takip edip yanıt yazabilirsiniz: <a href="<?= e(url('/destek/' . $t['number'] . '/' . $t['token'])) ?>">Talebi aç</a>. Bağlantıyı başkasıyla paylaşmayın.</p>
<?php else: ?><p>Talebinizi satıcı panelinde Destek bölümünden takip edebilirsiniz.</p><?php endif; ?>
