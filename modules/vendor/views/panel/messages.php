<?php /** @var array $inbox @var array|null $vo @var array $thread */ ?>
<?php if (!$vo): ?>
<section class="card">
    <h1>Mesajlar</h1>
    <p class="muted">Müşteriler sipariş sayfalarından paketleri hakkında yazar. Telefon, e-posta ve web adresleri güvenlik için gizlenir; alışverişin Rafımda'da kalması iki taraf için de güvencedir.</p>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Paket</th><th>Son mesaj</th><th>Tarih</th></tr></thead>
        <tbody>
        <?php foreach ($inbox as $t): ?>
            <tr><td><a href="<?= e(url('/satici-paneli/mesajlar/' . $t['vendor_order_id'])) ?>"><strong><?= e($t['number']) ?></strong></a><?php if ((int) $t['unread'] > 0): ?> <span class="badge badge-warn"><?= (int) $t['unread'] ?> okunmamış</span><?php endif; ?></td>
                <td class="small"><?= e(mb_strimwidth((string) $t['last_body'], 0, 120, '…')) ?></td><td class="small"><?= e(date('d.m.Y H:i', strtotime((string) $t['last_at']))) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$inbox): ?><tr><td colspan="3" class="muted">Henüz mesaj yok.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</section>
<?php else: ?>
<p><a href="<?= e(url('/satici-paneli/mesajlar')) ?>">← Mesajlar</a> · <a href="<?= e(url('/satici-paneli/siparisler/' . $vo['id'])) ?>">Paketi aç</a></p>
<section class="card">
    <h1><?= e($vo['number']) ?> · <?= e($vo['customer_name']) ?></h1>
    <div class="msg-thread" style="display:flex;flex-direction:column;gap:8px">
        <?php foreach ($thread as $m): ?>
            <div style="max-width:80%;padding:8px 12px;border-radius:10px;<?= $m['sender'] === 'seller' ? 'align-self:flex-end;background:var(--sky,#eaf4fd)' : 'background:#f3f5f8' ?>">
                <div class="small muted"><?= $m['sender'] === 'seller' ? 'Siz' : 'Müşteri' ?> · <?= e(date('d.m.Y H:i', strtotime((string) $m['created_at']))) ?></div>
                <?= nl2br(e((string) $m['body'])) ?>
            </div>
        <?php endforeach; ?>
    </div>
    <form class="form" method="post" action="<?= e(url('/satici-paneli/mesajlar/' . $vo['id'])) ?>" style="margin-top:12px"><?= csrf_field() ?>
        <label>Yanıtınız<textarea name="body" rows="3" required maxlength="2000"></textarea></label>
        <button class="btn btn-primary">Gönder</button>
    </form>
</section>
<?php endif; ?>
