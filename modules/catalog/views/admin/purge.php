<?php /** @var array $tree @var list<int> $cats @var bool $all @var int $total @var int $count @var array $vendors @var array $sample @var array $names */
$chosen = $all || $cats;
$q = http_build_query(array_filter(['hepsi' => $all ? '1' : '', 'k' => $cats])); ?>
<section class="card">
    <h2>Ürünleri toplu sil</h2>
    <p class="small muted">Seçtiğiniz kategorilerdeki ürünler (alt kategoriler dahil) ya da bütün ürünler fotoğrafları, seçenekleri, yorumları, soruları,
        favori ve sepet kayıtlarıyla birlikte <strong>kalıcı olarak</strong> silinir; çöp kutusuna düşmez, geri getirilemez. Geçmiş siparişler ve satıcı
        hakedişleri kayıt olarak kalır. Aktarımla gelmiş ürünleri aktarım bir daha eklemez; kaynakta yeni çıkan ürünler yine gelir.
        Silmeden önce Sistem › Yedekler'den yedek almanızı öneririz.</p>
    <p>Sitede şu an <strong><?= number_format($total, 0, ',', '.') ?></strong> ürün var.</p>
    <form method="get" action="<?= e(url('/yonetim/urunleri-toplu-sil')) ?>" class="form">
        <label class="check"><input type="checkbox" name="hepsi" value="1"<?= $all ? ' checked' : '' ?>> <strong>Bütün ürünler</strong> (<?= number_format($total, 0, ',', '.') ?>)</label>
        <p class="small muted">ya da kategori seçin:</p>
        <div class="purge-tree" style="max-height:420px;overflow:auto;border:1px solid var(--line,#e3e9f1);border-radius:8px;padding:8px 12px">
        <?php foreach ($tree as $c): ?>
            <label class="check" style="padding-left:<?= (int) $c['depth'] * 18 ?>px"><input type="checkbox" name="k[]" value="<?= (int) $c['id'] ?>"<?= in_array($c['id'], $cats, true) ? ' checked' : '' ?>>
                <?= e($c['name']) ?> <span class="muted">(<?= number_format($c['n'], 0, ',', '.') ?>)</span></label>
        <?php endforeach; ?>
        <?php if (!$tree): ?><p class="muted">Ürünü olan kategori yok.</p><?php endif; ?>
        </div>
        <button class="btn">Silinecekleri göster</button>
    </form>
</section>
<?php if ($chosen): ?>
<section class="card" data-purge>
    <h2><?= number_format($count, 0, ',', '.') ?> ürün silinecek</h2>
    <p><?= $all ? 'Seçim: bütün ürünler.' : 'Seçim: ' . e(implode('; ', $names)) . ' (alt kategoriler dahil).' ?></p>
    <?php if ($vendors): ?><ul><?php foreach ($vendors as $v): ?><li><?= e($v['name']) ?>: <?= number_format($v['n'], 0, ',', '.') ?> ürün</li><?php endforeach; ?></ul><?php endif; ?>
    <?php if ($sample): ?><p class="small muted">Örnek: <?= e(implode(', ', $sample)) ?><?= $count > count($sample) ? ' …' : '' ?></p><?php endif; ?>
    <?php if ($count > 0): ?>
    <form method="post" action="<?= e(url('/yonetim/urunleri-toplu-sil')) ?>" class="form" data-purge-form><?= csrf_field() ?>
        <?php if ($all): ?><input type="hidden" name="hepsi" value="1"><?php endif; ?>
        <?php foreach ($cats as $c): ?><input type="hidden" name="k[]" value="<?= (int) $c ?>"><?php endforeach; ?>
        <label>Onaylamak için kutuya <strong>SİL</strong> yazın<input name="onay" autocomplete="off" required aria-describedby="purge-warn"></label>
        <p id="purge-warn" class="alert alert-warning">Bu işlem geri alınamaz. Ürünler parça parça silinir; çok ürün varsa birkaç dakika sürebilir, sayfayı kapatmayın.</p>
        <progress value="0" max="<?= (int) $count ?>" hidden data-purge-progress style="width:100%"></progress>
        <p data-purge-status aria-live="polite"></p>
        <button class="btn btn-danger">Ürünleri kalıcı olarak sil</button>
    </form>
    <?php else: ?><p class="muted">Seçilen kategorilerde ürün kalmadı.</p><?php endif; ?>
</section>
<script>
(function () {
  const form = document.querySelector('[data-purge-form]');
  if (!form || !window.fetch) return;
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = form.querySelector('button'), bar = form.querySelector('[data-purge-progress]'), st = form.querySelector('[data-purge-status]');
    const total = parseInt(bar.max, 10) || 0; let done = 0;
    btn.disabled = true; bar.hidden = false;
    for (let guard = 0; guard < 1000; guard++) {
      let data;
      try {
        const res = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } });
        data = await res.json();
      } catch (err) { st.textContent = 'Bağlantı kesildi. Kalanları silmek için düğmeye yeniden basın.'; btn.disabled = false; return; }
      if (!data.ok) { st.textContent = data.message; btn.disabled = false; return; }
      done += data.deleted; bar.value = Math.min(total, done);
      st.textContent = data.message;
      if (data.remaining <= 0 || data.deleted === 0) break;
    }
    btn.hidden = true;
  });
})();
</script>
<?php endif; ?>
