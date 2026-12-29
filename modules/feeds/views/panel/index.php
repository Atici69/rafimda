<?php /** @var array $list */
use Sp\Modules\Feeds\Feeds; ?>
<?= $this->insert('feeds::panel/tabs', ['on' => 'in']) ?>
<div class="fd-two">
    <form class="card" method="post" enctype="multipart/form-data" action="<?= e(url('/satici-paneli/aktarim/yeni')) ?>" data-busy="Dosya okunuyor…"><?= csrf_field() ?>
        <h2>Dosya yükle</h2>
        <p>Excel (.xlsx, .xls), CSV ya da XML. Sütun adları serbest, alanları biz tanırız.</p>
        <label class="fd-drop"><input type="file" name="file" accept=".xml,.xlsx,.xls,.csv,.txt" required><strong>Dosya seçin</strong><span class="muted small">ya da buraya sürükleyin</span></label>
        <div class="fd-foot"><button class="btn btn-primary">Dosyayı oku</button></div>
        <p class="small" style="margin:12px 0 0">Dosyanız yok mu? <a href="<?= e(url('/satici-paneli/aktarim/sablon.xlsx')) ?>">Boş şablonu indirin</a>.</p>
    </form>
    <form class="card" method="post" action="<?= e(url('/satici-paneli/aktarim/yeni')) ?>" data-busy="Bağlantı okunuyor…"><?= csrf_field() ?>
        <h2>Sitenizi bağlayın</h2>
        <p>Sitenizin XML bağlantısını yapıştırın. Ürünler gelir, stok ve fiyat kendiliğinden güncel kalır.</p>
        <label><span class="muted small">XML bağlantısı</span><input class="fd-url" type="url" name="url" placeholder="https://www.siteniz.com/urunler.xml" required></label>
        <p class="small muted" style="margin:0">Bağlantı, site yazılımınızın yönetim panelinde "XML çıktısı", "XML dışa aktarma" ya da "Google Merchant" bölümünde bulunur.</p>
        <div class="fd-foot"><button class="btn btn-primary">Bağlantıyı oku</button></div>
    </form>
</div>
<?php if ($list): ?>
<section class="card"><h2>Aktarımlarınız</h2>
    <?php foreach ($list as $s): $run = $s['run']; $live = $run && in_array($run['status'], ['queued', 'running'], true); $wait = array_sum($s['waiting']); ?>
        <div class="fd-item">
            <div>
                <p><a href="<?= e(url('/satici-paneli/aktarim/' . $s['id'])) ?>"><strong><?= e($s['name']) ?></strong></a>
                    <?php if ($live): ?><span class="badge badge-info">Aktarılıyor</span><?php elseif (!$run): ?><span class="badge badge-warn">Başlatılmadı</span><?php elseif ($run['status'] === 'failed'): ?><span class="badge badge-err">Çalışmadı</span><?php elseif ($wait): ?><span class="badge badge-warn">Kategori bekliyor</span><?php else: ?><span class="badge badge-ok">Güncel</span><?php endif; ?></p>
                <p class="muted small"><?= (int) $s['products'] ?> ürün<?= $run ? ' · son aktarım ' . e(ago($run['finished_at'] ?: $run['created_at'])) : '' ?><?= $s['url'] !== '' && (int) $s['schedule_minutes'] ? ' · ' . e(mb_strtolower(Feeds::SCHEDULES[(int) $s['schedule_minutes']] ?? '')) . ' güncellenir' : '' ?></p>
                <?php if ($run && $run['status'] === 'failed'): ?><p class="text-danger small"><?= e($run['message']) ?></p><?php elseif ($wait): ?><p class="small"><?= count($s['waiting']) ?> kategori seçilmeyi bekliyor (yaklaşık <?= $wait ?> ürün).</p><?php endif; ?>
            </div>
            <div class="fd-act"><?php if ($live): ?><a class="btn" href="<?= e(url('/satici-paneli/aktarim/sonuc/' . $run['id'])) ?>">İlerlemeyi gör</a><?php else: ?><a class="btn" href="<?= e(url('/satici-paneli/aktarim/' . $s['id'])) ?>">Aç</a>
                <?php if ($run || $s['url'] !== '' || $s['file_path'] !== ''): ?><form method="post" action="<?= e(url('/satici-paneli/aktarim/' . $s['id'] . '/baslat')) ?>"><?= csrf_field() ?><button class="btn<?= $run ? '' : ' btn-primary' ?>"><?= $run ? 'Şimdi güncelle' : 'Şimdi başlat' ?></button></form><?php endif; endif; ?></div>
        </div>
    <?php endforeach; ?>
</section>
<?php endif; ?>
<section class="card"><h2>Yalnızca fiyat ve stok değiştirmek için</h2>
    <p style="margin:0">Ürün listenizi <a href="<?= e(url('/satici-paneli/aktarim/urunlerim.xlsx')) ?>">Excel olarak indirin</a>, fiyat ve stok sütunlarını değiştirip yukarıdan geri yükleyin. Ürünler barkod ya da stok kodundan bulunur, yeni ürün açılmaz.</p>
    <p style="margin:10px 0 0">Renk, beden, materyal gibi bilgileri listeden seçilen kategoriler için <a href="<?= e(url('/satici-paneli/toplu-islemler')) ?>">kategoriye özel şablonu</a> kullanın.</p></section>
