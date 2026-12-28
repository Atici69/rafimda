<?php /** @var array $v @var array $balance @var array $rows @var int $page @var int $pages */
use Sp\Modules\Vendor\Ledger;
?>
<p class="small"><a href="<?= e(url('/yonetim/hakedisler/satici/' . $v['id'] . '/ekstre')) ?>">Hesap ekstresi (Excel)</a> · <a href="<?= e(url('/yonetim/komisyon-faturalari')) ?>">Komisyon faturaları</a></p>
<div class="layout-2">
<div>
<section class="card"><h2>Defter</h2><div class="table-wrap"><table class="table">
    <thead><tr><th>Tarih</th><th>İşlem</th><th>Açıklama</th><th>Ödenebilir</th><th class="right">Tutar</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $l): ?>
        <tr><td class="small"><?= e(date('d.m.Y H:i', strtotime((string) $l['created_at']))) ?></td><td><?= e(Ledger::TYPES[$l['type']] ?? $l['type']) ?></td><td class="small"><?= e($l['note']) ?></td>
            <td class="small"><?= $l['available_at'] ? e(date('d.m.Y', strtotime((string) $l['available_at']))) : '' ?></td><td class="right"><?= e(money((float) $l['amount'])) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="muted">Kayıt yok.</td></tr><?php endif; ?>
    </tbody>
</table></div></section>
<?= $this->insert('system::pagination', ['page' => $page, 'pages' => $pages]) ?>
</div>
<aside>
    <section class="card">
        <h2><?= e($v['name']) ?></h2>
        <p>Ödenebilir: <strong><?= e(money($balance['available'])) ?></strong><br>Bekleme süresinde: <?= e(money($balance['pending'])) ?><br>Teslim bekleyen: <?= e(money($balance['open'])) ?></p>
        <p class="small"><?= e($v['iban']) ?><br><?= e($v['iban_holder']) ?></p>
    </section>
    <form class="card form" method="post" action="<?= e(url('/yonetim/hakedisler/satici/' . $v['id'] . '/ode')) ?>"><?= csrf_field() ?>
        <h2>Ödeme kaydet</h2>
        <p class="help">Havaleyi bankadan yaptıktan sonra kaydedin. Kayıt ödenebilir bakiyeden düşer ve satıcıya e-posta gider.</p>
        <label>Tutar<input name="amount" value="<?= $balance['available'] > 0 ? e(number_format($balance['available'], 2, ',', '')) : '' ?>" inputmode="decimal" required></label>
        <label>Banka işlem / dekont no<input name="reference" required maxlength="120"></label>
        <label>Not<input name="note" maxlength="255"></label>
        <button class="btn btn-primary">Ödendi olarak kaydet</button>
    </form>
    <form class="card form" method="post" action="<?= e(url('/yonetim/hakedisler/satici/' . $v['id'] . '/duzeltme')) ?>"><?= csrf_field() ?>
        <h2>Düzeltme kaydı</h2>
        <p class="help">Eksi tutar satıcıdan düşer (ör. ceza), artı tutar eklenir. Hemen geçerli olur ve silinemez.</p>
        <label>Tutar (ör. -150 ya da 75,50)<input name="amount" required inputmode="decimal"></label>
        <label>Açıklama (satıcı görür)<input name="note" required maxlength="255"></label>
        <button class="btn">Ekle</button>
    </form>
</aside>
</div>
