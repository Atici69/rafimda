<?php /** @var array $rows @var bool $only */ ?>
<div class="tabs"><a href="<?= e(url('/satici-paneli/urun-yorumlari')) ?>" class="<?= !$only ? 'is-on' : '' ?>">Tümü</a><a href="<?= e(url('/satici-paneli/urun-yorumlari?durum=yanitsiz')) ?>" class="<?= $only ? 'is-on' : '' ?>">Yanıtlanmamış</a>
    <a href="<?= e(url('/satici-paneli/degerlendirmeler')) ?>">Mağaza değerlendirmeleri</a></div>
<p class="muted small">Yanıtınız ürün sayfasında yorumun altında "Satıcının yanıtı" olarak görünür. Kibar ve kısa yazın; müşteri bilgisi, telefon ya da başka site adresi yazmayın.</p>
<?php foreach ($rows as $rv): ?>
<section class="card">
    <div class="muted small"><a href="<?= e(url('/urun/' . $rv['slug'])) ?>" target="_blank" rel="noopener"><?= e($rv['product_name']) ?></a> · <?= e(str_repeat('★', (int) $rv['rating'])) ?> · <?= e(mb_substr((string) $rv['name'], 0, 1)) ?>*** · <?= e(date('d.m.Y', strtotime((string) $rv['created_at']))) ?></div>
    <?php if ($rv['title'] !== ''): ?><strong><?= e($rv['title']) ?></strong><?php endif; ?>
    <p><?= nl2br(e((string) $rv['body'])) ?></p>
    <form method="post" action="<?= e(url('/satici-paneli/urun-yorumlari/' . $rv['id'])) ?>"><?= csrf_field() ?>
        <textarea name="reply" rows="2" maxlength="1000" placeholder="Yanıtınız"><?= e((string) ($rv['seller_reply'] ?? '')) ?></textarea>
        <button class="btn btn-sm btn-primary"><?= trim((string) ($rv['seller_reply'] ?? '')) !== '' ? 'Yanıtı güncelle' : 'Yanıtla' ?></button>
    </form>
</section>
<?php endforeach; ?>
<?php if (!$rows): ?><section class="card muted">Bu listede yorum yok.</section><?php endif; ?>
