<?php /** @var array $run @var array $groups @var int $images */
use Sp\Modules\Importer\View;
$live = in_array($run['status'], ['queued', 'running'], true);
$pct = $run['total'] > 0 ? min(100, (int) floor($run['processed'] / $run['total'] * 100)) : ($live ? 0 : 100);
$problem = (int) $run['skipped'] + (int) $run['errors']; ?>
<p><a href="<?= e(url('/yonetim/satici-aktarimlari')) ?>">‹ Satıcı aktarımları</a></p>
<section class="card" id="fd-run" <?= $live || $images ? 'data-url="' . e(url('/yonetim/satici-aktarimlari/sonuc/' . $run['id'] . '/ilerle')) . '"' : '' ?>>
    <h2 style="margin-top:0"><?= e($run['vendor_name']) ?> · <?= e($run['source_name']) ?></h2>
    <p><strong data-r="state"><?= $live ? 'Ürünler aktarılıyor…' : ($run['status'] === 'done' ? 'Aktarım tamamlandı' : e(View::status($run['status']))) ?></strong>
        <span class="muted small">(<span data-r="processed"><?= (int) $run['processed'] ?></span> / <span data-r="total"><?= (int) $run['total'] ?></span>)</span></p>
    <div class="progress"><span style="width:<?= $pct ?>%" data-r="bar"></span></div>
    <p class="small">Yeni: <strong data-r="created"><?= (int) $run['created'] ?></strong> · Güncellendi: <strong data-r="updated"><?= (int) $run['updated'] ?></strong>
        · Değişmedi: <strong data-r="unchanged"><?= (int) $run['unchanged'] ?></strong> · Aktarılamadı: <strong data-r="problem"><?= $problem ?></strong>
        · Bekleyen görsel: <strong data-r="images"><?= $images ?></strong></p>
    <p class="muted small" data-r="hint"><?= $live || $images ? 'Bu sayfa açık kaldıkça aktarım ve görseller ilerler. Zamanlanmış görev (cron) kuruluysa sayfayı kapatsanız da arka planda sürer.' : '' ?></p>
    <div class="alert alert-error" data-r="error" <?= $run['status'] === 'failed' ? '' : 'hidden' ?>><?= e((string) $run['message']) ?></div>
</section>
<?php if ($groups): ?>
<section class="card"><h2>Aktarılmayan ürünler</h2>
    <p class="muted small">Aktarım kuralına uymayan kategorilerdeki ürünler (ör. yalnızca belirli kategoriler alınıyorsa diğerleri) "kuralın dışında" diye atlanır.</p>
    <table class="table"><thead><tr><th>Sebep</th><th>Ürün</th><th>Örnek</th></tr></thead><tbody>
    <?php foreach ($groups as $g): ?><tr><td><?= e($g['message']) ?></td><td><?= (int) $g['n'] ?></td><td class="small muted"><?= e($g['sample']) ?></td></tr><?php endforeach; ?>
    </tbody></table></section>
<?php endif; ?>
<p><a class="btn" href="<?= e(url('/magaza/' . (string) app()->db()->value('SELECT slug FROM vendors WHERE id = ?', [(int) $run['vendor_id']]))) ?>">Mağaza sayfasını aç</a></p>
<script>
(function () {
  var box = document.getElementById('fd-run'); if (!box || !box.dataset.url) return;
  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || (document.querySelector('input[name="_csrf"]') || {}).value || '';
  var set = function (k, v) { var el = box.querySelector('[data-r="' + k + '"]'); if (el) el.textContent = v; };
  var tick = function () {
    var body = new FormData(); body.append('_csrf', csrf);
    fetch(box.dataset.url, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-CSRF-Token': csrf } }).then(function (r) { return r.json(); }).then(function (j) {
      var d = j.data || {}; ['processed', 'total', 'created', 'updated', 'unchanged', 'images'].forEach(function (k) { set(k, d[k]); });
      set('problem', (parseInt(d.skipped, 10) || 0) + (parseInt(d.errors, 10) || 0));
      var bar = box.querySelector('[data-r="bar"]'); if (bar && d.total > 0) bar.style.width = Math.min(100, Math.floor(d.processed / d.total * 100)) + '%';
      var live = d.status === 'queued' || d.status === 'running';
      set('state', live ? 'Ürünler aktarılıyor…' : (d.status === 'done' ? (d.images > 0 ? 'Ürünler aktarıldı, görseller iniyor…' : 'Aktarım tamamlandı') : 'Aktarım çalışmadı'));
      if (d.status === 'failed') { var er = box.querySelector('[data-r="error"]'); er.hidden = false; er.textContent = d.message || ''; set('hint', ''); return; }
      if (live || d.images > 0) { setTimeout(tick, 1500); } else { set('hint', ''); setTimeout(function () { location.reload(); }, 800); }
    }).catch(function () { setTimeout(tick, 5000); });
  };
  setTimeout(tick, 500);
})();
</script>
