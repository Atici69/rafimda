<?php /** @var array $c @var array $orders @var array $addresses @var array $points */
use Sp\Modules\Shop\Orders;
use Sp\Modules\Shop\Address;
?>
<div class="toolbar"><a class="btn" href="<?= e(url('/yonetim/musteriler')) ?>">← Müşteriler</a><span class="muted small">Kayıt: <?= e(date('d.m.Y', strtotime((string) $c['created_at']))) ?><?= $c['last_login_at'] ? ' · son giriş ' . e(ago((string) $c['last_login_at'])) : '' ?></span></div>
<div class="layout-2">
    <div>
        <section class="card"><h2>Siparişler (<?= count($orders) ?>)</h2>
            <table class="table"><tbody><?php foreach ($orders as $o): ?>
                <tr><td><a href="<?= e(url('/yonetim/siparisler/' . $o['id'])) ?>"><?= e($o['number']) ?></a></td><td class="small"><?= e(date('d.m.Y', strtotime((string) $o['created_at']))) ?></td>
                    <td><?= e(Orders::STATUSES[$o['status']] ?? $o['status']) ?></td><td class="right"><?= e(money((float) $o['grand_total'])) ?></td></tr>
            <?php endforeach; ?><?php if (!$orders): ?><tr><td class="muted">Sipariş yok.</td></tr><?php endif; ?></tbody></table>
        </section>
        <section class="card"><h2>Adresler</h2><?php foreach ($addresses as $a): ?><p><strong><?= e($a['title']) ?></strong> · <?= e($a['full_name']) ?> · <?= e(Address::oneLine($a)) ?></p><?php endforeach; ?><?php if (!$addresses): ?><p class="muted">Kayıtlı adres yok.</p><?php endif; ?></section>
    </div>
    <aside>
        <section class="card">
            <h2><?= e($c['first_name'] . ' ' . $c['last_name']) ?></h2>
            <p><?= e($c['email']) ?><br><?= e($c['phone']) ?><br>Kampanya iletisi izni: <?= $c['marketing_consent'] ? 'Var' : 'Yok' ?></p>
            <form class="form" method="post" action="<?= e(url('/yonetim/musteriler/' . $c['id'])) ?>">
                <?= csrf_field() ?>
                <label class="check"><input type="checkbox" name="active" value="1" <?= $c['active'] ? 'checked' : '' ?>> Hesap açık</label>
                <p><strong>Rafımda puanı:</strong> <?= (int) $c['points'] ?></p>
                <div class="grid-2"><label>Puan ekle/çıkar<input name="points_delta" placeholder="ör. 50 veya -20" inputmode="numeric"></label><label>Açıklama<input name="points_note"></label></div>
                <div class="form-actions"><button class="btn btn-primary">Kaydet</button></div>
            </form>
            <?php if ($points): ?><table class="table"><tbody><?php foreach ($points as $p): ?><tr><td class="small"><?= e(date('d.m.Y', strtotime((string) $p['created_at']))) ?></td><td><?= e($p['note']) ?></td><td class="right"><?= (int) $p['delta'] > 0 ? '+' : '' ?><?= (int) $p['delta'] ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
        </section>
        <section class="card danger-zone">
            <h2>Müşteriyi sil</h2>
            <p class="small">Hesap, adresler, sepet, favoriler, puanlar, yorum ve sorular, destek talepleri ve <strong>bütün siparişleri</strong> (kalemler, iade talepleri, kargo ve fatura kayıtları dahil) tamamen silinir; geri alınamaz.
                Satıcıların cüzdan hareketleri ve hakediş ödemeleri Rafımda'nın para kaydı olduğu için kalır. Kesilmiş e-faturalar entegratörde ve GİB'de durmaya devam eder; yasal saklama süresi (10 yıl) sizin sorumluluğunuzdadır.</p>
            <?php if ($deletion['records']): ?><p class="small">Silinecek: <?= e(implode(', ', array_map(fn($k, $n) => "$n $k", array_keys($deletion['records']), $deletion['records']))) ?>.</p><?php endif; ?>
            <?php if ($deletion['blockers']): ?>
                <ul class="problem small"><?php foreach ($deletion['blockers'] as $b): ?><li><?= e($b) ?></li><?php endforeach; ?></ul>
            <?php else: ?>
                <form class="form" method="post" action="<?= e(url('/yonetim/musteriler/' . $c['id'] . '/sil')) ?>"><?= csrf_field() ?>
                    <label>Sebep (isteğe bağlı)<input name="reason" maxlength="500"></label>
                    <label>Onaylamak için SİL yazın<input name="confirm" autocomplete="off"></label>
                    <button class="btn btn-danger">Müşteriyi tamamen sil</button>
                </form>
            <?php endif; ?>
        </section>
    </aside>
</div>
