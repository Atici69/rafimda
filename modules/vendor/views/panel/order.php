<?php /** @var array $vo @var array $o @var array $ship @var array $bill @var string $carrier @var string $carrierLabel @var string $cargoCode */
use Sp\Modules\Vendor\Split;
?>
<div class="layout-2">
<div>
    <section class="card">
        <div class="card-head"><h2><?= e($vo['number']) ?></h2><span class="badge"><?= e($vo['status_label']) ?></span></div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Ürün</th><th class="right">Adet</th><th class="right">Tutar</th><th class="right">Komisyon</th></tr></thead>
            <tbody>
            <?php foreach ($vo['items'] as $i): ?>
                <tr><td><?= e($i['name']) ?><?= $i['variant_label'] !== '' ? ' · ' . e($i['variant_label']) : '' ?><br><span class="muted small"><?= e($i['sku']) ?></span>
                    <?php if (!empty($i['cancelled'])): ?><br><span class="badge badge-err">İptal edildi</span> <span class="muted small"><?= e($i['cancel_reason']) ?></span><?php endif; ?></td>
                    <td class="right"><?= (int) $i['qty'] ?></td><td class="right"><?= e(money((float) $i['line_total'])) ?></td>
                    <td class="right small">%<?= e(rtrim(rtrim(number_format((float) $i['commission_rate'], 2, ',', ''), '0'), ',')) ?> · <?= e(money((float) $i['commission_amount'])) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <table class="table">
            <tr><td>Ürün tutarı</td><td class="right"><?= e(money((float) $vo['items_total'])) ?></td></tr>
            <tr><td>Müşterinin ödediği kargo</td><td class="right"><?= e(money((float) $vo['shipping_total'])) ?></td></tr>
            <tr><td>Komisyon</td><td class="right">−<?= e(money((float) $vo['commission_total'])) ?></td></tr>
            <tr><td>Rafımda kargo bedeli<?= (float) ($vo['desi'] ?? 0) > 0 ? ' (' . e(rtrim(rtrim(number_format((float) $vo['desi'], 2, ',', ''), '0'), ',')) . ' desi)' : '' ?></td><td class="right">−<?= e(money((float) $vo['cargo_cost'])) ?></td></tr>
            <tr><td><strong>Hakedişiniz</strong></td><td class="right"><strong><?= e(money((float) $vo['net_total'])) ?></strong></td></tr>
        </table>
        <?php if ($vo['payout_available_at']): ?><p class="muted small">Hakediş <?= e(date('d.m.Y', strtotime((string) $vo['payout_available_at']))) ?> tarihinde ödenebilir olur.</p><?php endif; ?>
    </section>

    <?php if ($vo['status'] === 'processing'): ?>
        <section class="card">
            <h2>Kargoya ver</h2>
            <?php if ($vo['ship_by']): $late = strtotime((string) $vo['ship_by']) < time(); ?><p class="<?= $late ? 'text-danger' : '' ?>">Son kargoya veriliş: <strong><?= e(date('d.m.Y', strtotime((string) $vo['ship_by']))) ?></strong><?= $late ? ' (gecikti)' : '' ?></p><?php endif; ?>
            <p>Gönderiyi <strong><?= e($carrierLabel ?: 'Rafımda anlaşmalı kargo') ?></strong> ile verin<?php if ($cargoCode !== ''): ?>; anlaşma kodu: <strong><?= e($cargoCode) ?></strong><?php endif; ?>. Kargo bedeli hakedişinizden düşülür.</p>
            <?php if (!empty($autoShip)): ?>
            <form method="post" action="<?= e(url('/satici-paneli/siparisler/' . $vo['id'] . '/gonderi')) ?>"><?= csrf_field() ?>
                <button class="btn btn-primary">Gönderi ve etiket oluştur</button>
                <span class="muted small">Takip numarası kendiliğinden gelir; etiketi yazdırıp pakete yapıştırın.</span>
            </form>
            <p class="muted small">Ya da kargoyu şubeden verdiyseniz takip numarasını elle girin:</p>
            <?php endif; ?>
            <form class="form" method="post" action="<?= e(url('/satici-paneli/siparisler/' . $vo['id'])) ?>"><?= csrf_field() ?>
                <input type="hidden" name="action" value="ship">
                <label>Takip numarası<input name="tracking_number" required maxlength="80"></label>
                <button class="btn btn-primary">Kargoya verildi</button>
            </form>
        </section>
        <?php $open = array_values(array_filter($vo['items'], fn($i) => empty($i['cancelled']))); if (count($open) > 1): ?>
        <section class="card">
            <h2>Bazı ürünleri iptal et</h2>
            <form class="form" method="post" action="<?= e(url('/satici-paneli/siparisler/' . $vo['id'] . '/kalem-iptal')) ?>" onsubmit="return confirm('Seçilen ürünler iptal edilsin mi?')"><?= csrf_field() ?>
                <?php foreach ($open as $i): ?><label class="check"><input type="checkbox" name="items[]" value="<?= (int) $i['id'] ?>"> <?= e($i['name']) ?> × <?= (int) $i['qty'] ?></label><?php endforeach; ?>
                <label>Sebep<select name="reason" required><option value="">Seçin</option><?php foreach (\Sp\Modules\Vendor\Cancellations::SELLER_REASONS as $rs): ?><option><?= e($rs) ?></option><?php endforeach; ?></select></label>
                <button class="btn btn-ghost">Seçilenleri iptal et</button>
            </form>
        </section>
        <?php endif; ?>
        <section class="card">
            <h2>Paketi iptal et</h2>
            <p class="muted small">Ürün stokta yoksa ya da gönderilemiyorsa iptal edin. Stok geri eklenir, müşterinin ödediği tutar kendiliğinden iade edilir. Sık iptal mağaza puanınızı düşürür.</p>
            <form class="form" method="post" action="<?= e(url('/satici-paneli/siparisler/' . $vo['id'])) ?>"><?= csrf_field() ?>
                <input type="hidden" name="action" value="cancel">
                <label>İptal sebebi<input name="note" required maxlength="255"></label>
                <button class="btn btn-danger">Paketi iptal et</button>
            </form>
        </section>
    <?php elseif ($vo['status'] === 'shipped'): ?>
        <section class="card">
            <h2>Kargoda</h2>
            <p>Takip no: <strong><?= e($vo['tracking_number']) ?></strong> · Kargo kodu: <?= e($vo['cargo_code'] ?: '-') ?></p>
            <?php if (!empty($shipment)): ?><p><a class="btn btn-ghost" target="_blank" rel="noopener" href="<?= e(url('/satici-paneli/siparisler/' . $vo['id'] . '/etiket')) ?>">Kargo etiketini yazdır</a><?php if ($shipment['last_event'] !== ''): ?> <span class="muted small">Son durum: <?= e($shipment['last_event']) ?></span><?php endif; ?></p><?php endif; ?>
            <?php if (!empty($vo['undelivered_at'])): ?>
                <div class="alert alert-warning">Paket alıcıya teslim edilemedi ve size geri dönüyor. Elinize ulaşınca aşağıdaki düğmeye basın: paket iptal edilir, stok geri eklenir, müşteriye para iadesi başlar.</div>
                <form method="post" action="<?= e(url('/satici-paneli/siparisler/' . $vo['id'] . '/geri-alindi')) ?>" onsubmit="return confirm('Paketi geri aldığınızı onaylıyor musunuz?')"><?= csrf_field() ?>
                    <button class="btn btn-primary">Paketi geri aldım</button></form>
            <?php else: ?>
            <form method="post" action="<?= e(url('/satici-paneli/siparisler/' . $vo['id'])) ?>"><?= csrf_field() ?>
                <input type="hidden" name="action" value="deliver"><button class="btn">Teslim edildi olarak işaretle</button></form>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
<aside>
    <section class="card">
        <h2>Teslimat adresi</h2>
        <p><strong><?= e($ship['full_name'] ?? '') ?></strong><br><?= e($ship['phone'] ?? '') ?><br><?= nl2br(e($ship['address'] ?? '')) ?><br><?= e(($ship['district'] ?? '') . ' / ' . ($ship['city'] ?? '')) ?> <?= e($ship['postcode'] ?? '') ?></p>
        <?php if ($o['customer_note'] !== ''): ?><p class="muted small">Müşteri notu: <?= e($o['customer_note']) ?></p><?php endif; ?>
    </section>
    <section class="card">
        <h2>Fatura bilgisi</h2>
        <p><?= e($bill['full_name'] ?? '') ?><?php if (($bill['invoice_type'] ?? '') === 'corporate'): ?><br><?= e($bill['company'] ?? '') ?><br><?= e(($bill['tax_office'] ?? '') . ' · ' . ($bill['tax_number'] ?? '')) ?><?php endif; ?><br><?= nl2br(e($bill['address'] ?? '')) ?><br><?= e(($bill['district'] ?? '') . ' / ' . ($bill['city'] ?? '')) ?></p>
        <p class="muted small">Faturayı müşteriye siz kesersiniz ve buraya eklersiniz; müşteri sipariş sayfasından indirir.</p>
        <?php if ($vo['invoice_path'] !== '' || $vo['invoice_url'] !== ''): ?>
            <p class="small"><span class="badge">Fatura eklendi</span> <?= $vo['invoice_number'] !== '' ? e($vo['invoice_number']) . ' · ' : '' ?><?= $vo['invoice_at'] ? e(date('d.m.Y', strtotime((string) $vo['invoice_at']))) : '' ?></p>
        <?php endif; ?>
        <?php if (!in_array($vo['status'], ['pending', 'cancelled'], true)): ?>
        <details<?= $vo['invoice_path'] === '' && $vo['invoice_url'] === '' && in_array($vo['status'], ['shipped', 'delivered'], true) ? ' open' : '' ?>><summary><?= $vo['invoice_path'] !== '' || $vo['invoice_url'] !== '' ? 'Faturayı değiştir' : 'Fatura ekle' ?></summary>
            <form class="form" method="post" action="<?= e(url('/satici-paneli/siparisler/' . $vo['id'] . '/fatura')) ?>" enctype="multipart/form-data"><?= csrf_field() ?>
                <label>Fatura numarası<input name="invoice_number" maxlength="40" value="<?= e($vo['invoice_number']) ?>"></label>
                <label>Fatura PDF'i (en çok 5 MB)<input type="file" name="invoice" accept="application/pdf,.pdf"></label>
                <label>ya da e-arşiv fatura bağlantısı<input type="url" name="invoice_url" maxlength="500" placeholder="https://"></label>
                <button class="btn btn-primary">Kaydet</button>
            </form>
        </details>
        <?php endif; ?>
    </section>
</aside>
</div>
