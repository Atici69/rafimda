<?php /** @var array $rows @var int $page @var int $pages @var string $current */
use Sp\Modules\Shop\Refunds;
$tabs = ['pending' => 'Yapılacak', 'failed' => 'Reddedilen', 'done' => 'Yapılan', 'all' => 'Tümü']; ?>
<p class="muted">Karta ödenen siparişlerde iade ödeme kuruluşu üzerinden kendiliğinden yapılır. Kapıda ödeme, havale ya da otomatik iadesi olmayan yöntemlerde iadeyi siz yapıp burada işaretlersiniz; müşteriye e-posta gider.</p>
<div class="tabs"><?php foreach ($tabs as $k => $l): ?><a href="<?= e(url('/yonetim/para-iadeleri?durum=' . $k)) ?>" class="<?= $current === $k ? 'is-on' : '' ?>"><?= e($l) ?></a><?php endforeach; ?></div>
<section class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>Tarih</th><th>Sipariş</th><th>Sebep</th><th class="right">Tutar</th><th>Durum</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $rf): ?>
        <tr><td class="small"><?= e(date('d.m.Y H:i', strtotime((string) $rf['created_at']))) ?></td>
            <td><a href="<?= e(url('/yonetim/siparisler/' . $rf['order_id'])) ?>"><?= e($rf['number']) ?></a><br><span class="muted small"><?= e($rf['customer_name']) ?> · <?= e($rf['payment_method']) ?></span></td>
            <td class="small"><?= e($rf['reason']) ?></td><td class="right"><?= e(money((float) $rf['amount'])) ?></td>
            <td><span class="badge"><?= e(Refunds::STATUSES[$rf['status']] ?? $rf['status']) ?></span><?php if ($rf['message'] !== ''): ?><br><span class="muted small"><?= e($rf['message']) ?></span><?php endif; ?></td>
            <td><?php if ($rf['status'] !== 'done'): ?>
                <form class="inline-form" method="post" action="<?= e(url('/yonetim/para-iadeleri/' . $rf['id'] . '/tekrar')) ?>"><?= csrf_field() ?><button class="btn btn-sm">Ödeme kuruluşuyla dene</button></form>
                <form class="inline-form" method="post" action="<?= e(url('/yonetim/para-iadeleri/' . $rf['id'] . '/yapildi')) ?>"><?= csrf_field() ?><input name="note" placeholder="Not (ör. havale dekont no)" maxlength="255"><button class="btn btn-sm btn-primary">Yaptım</button></form>
            <?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="muted">Kayıt yok.</td></tr><?php endif; ?>
    </tbody></table></div></section>
<?= $this->insert('system::pagination', ['page' => $page, 'pages' => $pages]) ?>
