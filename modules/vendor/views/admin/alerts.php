<?php /** @var array $rows @var string $status */ ?>
<div class="tabs"><a href="<?= e(url('/yonetim/risk-uyarilari')) ?>" class="<?= $status === 'open' ? 'is-on' : '' ?>">Açık</a><a href="<?= e(url('/yonetim/risk-uyarilari?durum=closed')) ?>" class="<?= $status === 'closed' ? 'is-on' : '' ?>">Kapatılan</a></div>
<p class="muted">Uyarılar otomatik işlem yapmaz; inceleyip gerekirse ürünü kilitleyin ya da ödemeleri bekletin. Sınırlar Ayarlar › Pazaryeri bölümünde.</p>
<section class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>Tarih</th><th>Mağaza</th><th>Uyarı</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $a): ?><tr>
        <td class="nowrap"><?= e(date('d.m.Y H:i', strtotime((string) $a['created_at']))) ?></td>
        <td><a href="<?= e(url('/yonetim/saticilar/' . $a['vendor_id'])) ?>"><?= e($a['vendor_name']) ?></a></td>
        <td><?= e(['price_drop' => 'Ani fiyat düşüşü', 'fast_growth' => 'Hızlı büyüyen yeni mağaza'][$a['kind']] ?? $a['kind']) ?>: <?= e($a['message']) ?>
            <?php if ((int) $a['product_id']): ?> · <a href="<?= e(url('/yonetim/urunler/' . $a['product_id'])) ?>">Ürün</a><?php endif; ?></td>
        <td><?php if ($a['status'] === 'open'): ?><form method="post" action="<?= e(url('/yonetim/risk-uyarilari/' . $a['id'] . '/kapat')) ?>"><?= csrf_field() ?><button class="btn btn-sm">Kapat</button></form><?php endif; ?></td>
    </tr><?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="4" class="muted">Uyarı yok.</td></tr><?php endif; ?>
    </tbody></table></div></section>
