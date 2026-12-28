<?php /** @var array $v */ use Sp\Modules\Vendor\Vendors; ?>
<dl class="seller-identity small" style="display:grid;grid-template-columns:max-content 1fr;gap:2px 10px;margin:6px 0">
    <dt class="muted">Ünvan</dt><dd style="margin:0"><?= e($v['legal_name'] ?: $v['name']) ?></dd>
    <?php if ($v['tax_number'] !== ''): ?><dt class="muted">Vergi dairesi / no</dt><dd style="margin:0"><?= e($v['tax_office']) ?> · <?= e($v['tax_number']) ?></dd><?php endif; ?>
    <?php if ($v['mersis'] !== ''): ?><dt class="muted">MERSİS no</dt><dd style="margin:0"><?= e($v['mersis']) ?></dd><?php endif; ?>
    <?php if ($v['kep'] !== ''): ?><dt class="muted">KEP adresi</dt><dd style="margin:0"><?= e($v['kep']) ?></dd><?php endif; ?>
    <?php if ($v['address'] !== '' || $v['city'] !== ''): ?><dt class="muted">Adres</dt><dd style="margin:0"><?= e(trim($v['address'] . ' ' . $v['district'] . ($v['city'] !== '' ? ' / ' . $v['city'] : ''))) ?></dd><?php endif; ?>
    <?php if ($v['email'] !== ''): ?><dt class="muted">E-posta</dt><dd style="margin:0"><?= e($v['email']) ?></dd><?php endif; ?>
</dl>
