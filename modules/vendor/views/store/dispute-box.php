<?php /** @var array $o @var array $rows */
use Sp\Modules\Vendor\Disputes;
?>
<section class="box">
    <h2>Reddedilen talepler</h2>
    <?php foreach ($rows as $x): ?>
        <div style="border-top:1px solid var(--line,#e3e9f1);padding-top:10px;margin-top:10px">
            <p><strong><?= e($x['item_name']) ?></strong> · <?= $x['type'] === 'exchange' ? 'değişim' : 'iade' ?> talebinizi satıcı reddetti: <?= e($x['reject_reason']) ?></p>
            <?php if ($x['dispute_id']): ?>
                <?php if ($x['dispute_status'] === 'open'): ?><p class="small">İtirazınız inceleniyor. Rafımda satıcının açıklamasını da alıp karar verecek.</p>
                <?php else: ?><p class="small"><strong><?= e(Disputes::STATUSES[$x['dispute_status']]) ?>.</strong> <?= e((string) $x['decision_note']) ?></p><?php endif; ?>
            <?php elseif ($x['can_appeal']): ?>
                <details><summary><strong>Rafımda'ya itiraz et</strong></summary>
                    <form class="form-stack" method="post" action="<?= e(url('/siparis/' . $o['track_token'] . '/itiraz/' . $x['id'])) ?>" style="margin-top:8px"><?= csrf_field() ?>
                        <label>Neden haklı olduğunuzu yazın<textarea name="reason" rows="4" required minlength="10" maxlength="4000"></textarea></label>
                        <p class="muted small">Ret tarihinden itibaren <?= Disputes::days() ?> gün içinde itiraz edebilirsiniz. Rafımda iki tarafı ve talepteki fotoğrafları inceleyip karar verir.</p>
                        <button class="btn btn-primary">İtirazı gönder</button>
                    </form>
                </details>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</section>
