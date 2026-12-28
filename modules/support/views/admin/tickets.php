<?php /** @var array $rows @var int $page @var int $pages @var array $counts @var array $filters @var int $overdue */
use Sp\Modules\Support\Support;
$f = fn(string $k) => is_scalar($filters[$k] ?? null) ? (string) $filters[$k] : '';
$durum = $f('durum') ?: 'acik'; ?>
<div class="tabs">
    <a href="<?= e(url('/yonetim/destek')) ?>" class="<?= $durum === 'acik' && $f('gecikmis') === '' ? 'is-on' : '' ?>">Açık (<?= (int) $counts['open'] + (int) $counts['waiting'] ?>)</a>
    <a href="<?= e(url('/yonetim/destek?gecikmis=1')) ?>" class="<?= $f('gecikmis') === '1' ? 'is-on' : '' ?>">Süresi geçen (<?= (int) $overdue ?>)</a>
    <?php foreach (['answered', 'closed'] as $k): ?><a href="<?= e(url('/yonetim/destek?durum=' . $k)) ?>" class="<?= $durum === $k ? 'is-on' : '' ?>"><?= e(Support::STATUSES[$k]) ?> (<?= (int) $counts[$k] ?>)</a><?php endforeach; ?>
    <a href="<?= e(url('/yonetim/destek?bana=1&durum=hepsi')) ?>" class="<?= $f('bana') === '1' ? 'is-on' : '' ?>">Bana atanan</a>
</div>
<form class="inline-form" method="get"><input name="q" value="<?= e($f('q')) ?>" placeholder="No, e-posta, başlık"><select name="tur"><option value="">Müşteri ve satıcı</option>
    <option value="customer" <?= $f('tur') === 'customer' ? 'selected' : '' ?>>Müşteri</option><option value="seller" <?= $f('tur') === 'seller' ? 'selected' : '' ?>>Satıcı</option></select>
    <input type="hidden" name="durum" value="<?= e($durum) ?>"><button class="btn btn-light">Ara</button></form>
<section class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>No</th><th>Kimden</th><th>Başlık</th><th>Sipariş</th><th>Durum</th><th>Yanıt hedefi</th></tr></thead><tbody>
    <?php foreach ($rows as $t): $late = $t['status'] === 'open' && !$t['first_reply_at'] && $t['due_at'] && strtotime((string) $t['due_at']) < time(); ?>
        <tr><td><a href="<?= e(url('/yonetim/destek/' . $t['id'])) ?>"><strong><?= e($t['number']) ?></strong></a><?= $t['priority'] === 'high' ? ' <span class="badge badge-err">Öncelikli</span>' : '' ?></td>
            <td class="small"><?= $t['kind'] === 'seller' ? 'Satıcı · ' : '' ?><?= e($t['name']) ?><br><?= e($t['email']) ?></td><td><?= e($t['subject']) ?></td>
            <td class="small"><?= $t['order_number'] ? '<a href="' . e(url('/yonetim/siparisler/' . $t['order_id'])) . '">' . e($t['order_number']) . '</a>' : '' ?></td>
            <td><?= e(Support::STATUSES[$t['status']] ?? $t['status']) ?></td>
            <td class="small <?= $late ? 'text-danger' : '' ?>"><?= $t['first_reply_at'] ? 'Yanıtlandı' : ($t['due_at'] ? e(date('d.m H:i', strtotime((string) $t['due_at']))) . ($late ? ' · geçti' : '') : '') ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="muted">Bu listede talep yok.</td></tr><?php endif; ?>
    </tbody></table></div></section>
<?= $this->insert('system::pagination', ['page' => $page, 'pages' => $pages]) ?>
