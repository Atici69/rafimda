<?php /** @var array $o @var array $packages */ ?>
<section class="box" id="mesajlar">
    <h2>Satıcıya mesaj yaz</h2>
    <p class="muted small">Ürün, kargo ya da paketinizle ilgili sorunuzu satıcıya buradan yazın. Telefon, e-posta ve web adresleri güvenliğiniz için gizlenir.</p>
    <?php foreach ($packages as $p): ?>
        <details<?= $p['thread'] ? ' open' : '' ?> style="border-top:1px solid var(--line,#e3e9f1);padding-top:8px;margin-top:8px">
            <summary><strong><?= e($p['vendor_name']) ?></strong> · <?= e($p['number']) ?><?= $p['thread'] ? ' (' . count($p['thread']) . ' mesaj)' : '' ?></summary>
            <?php foreach ($p['thread'] as $m): ?>
                <p class="small" style="margin:6px 0"><strong><?= $m['sender'] === 'customer' ? 'Siz' : e($p['vendor_name']) ?>:</strong> <?= nl2br(e((string) $m['body'])) ?>
                    <span class="muted"> · <?= e(date('d.m.Y H:i', strtotime((string) $m['created_at']))) ?></span></p>
            <?php endforeach; ?>
            <form class="form-stack" method="post" action="<?= e(url('/siparis/' . $o['track_token'] . '/mesaj/' . $p['id'])) ?>"><?= csrf_field() ?>
                <label><span class="sr-only">Mesajınız</span><textarea name="body" rows="2" required maxlength="2000" placeholder="Mesajınız"></textarea></label>
                <button class="btn btn-light">Gönder</button>
            </form>
        </details>
    <?php endforeach; ?>
</section>
