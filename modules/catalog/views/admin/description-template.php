<?php /** @var array $cfg @var string|null $preview @var array|null $p @var array $glued */ ?>
<section class="card">
    <h2>Ürün açıklaması şablonu</h2>
    <p class="small muted">Bütün ürünlerin açıklaması ürün sayfasında bu düzende gösterilir. Bölümler yalnızca ürünün gerçekten sahip olduğu bilgiyle dolar
        (açıklamadaki yazı ve özellik tabloları, ürünün özellik listesi, marka, model, barkod, garanti); bilgi yoksa bölüm görünmez. Satıcıların yazdığı açıklama
        değiştirilmez, şablonu kapatınca olduğu gibi görünür. Aktarılan ürünlerde garanti süresi kaynakta yazmıyorsa gösterilmez.</p>
    <form method="post" action="<?= e(url('/yonetim/urun-aciklama-sablonu')) ?>" class="form"><?= csrf_field() ?>
        <label class="check"><input type="checkbox" name="enabled" value="1"<?= $cfg['enabled'] ? ' checked' : '' ?>> Şablon açık</label>
        <table class="table"><thead><tr><th>Sıra</th><th>Bölüm</th><th>Başlık</th><th>Göster</th></tr></thead><tbody>
        <?php foreach ($cfg['sections'] as $key => $s): ?>
            <tr><td><input type="number" name="sections[<?= e($key) ?>][sort]" value="<?= (int) $s['sort'] ?>" style="width:5rem" aria-label="Sıra"></td>
                <td><?= e(\Sp\Modules\Catalog\DescriptionTemplate::SECTIONS[$key]) ?></td>
                <td><input name="sections[<?= e($key) ?>][title]" value="<?= e($s['title']) ?>" maxlength="60" aria-label="Başlık"></td>
                <td><input type="checkbox" name="sections[<?= e($key) ?>][on]" value="1"<?= $s['on'] ? ' checked' : '' ?> aria-label="Göster"></td></tr>
        <?php endforeach; ?>
        </tbody></table>
        <label>Öne çıkanlarda gösterilecek özellik adları (her satıra bir tane; adın içinde geçmesi yeter, en fazla 6 gösterilir)
            <textarea name="highlights" rows="5"><?= e(implode("\n", $cfg['highlights'])) ?></textarea></label>
        <label>Bütün ürünlerin altında görünecek not (isteğe bağlı; ör. "Bütün ürünler faturalı gönderilir.")<input name="note" value="<?= e($cfg['note']) ?>" maxlength="500"></label>
        <button class="btn btn-primary">Kaydet</button>
    </form>
</section>
<section class="card">
    <h2>Bitişik yazılmış özellik metinleri</h2>
    <p class="small">Bazı aktarılan ürünlerde açıklama, etiketleri silinmiş düz metin olarak geliyor ("Ürün TipiKablosuzMaksimum güç500…") ya da satır sonları
        düz "br" yazısı olarak kalmış ("Marka br Mioji br br Ağırlık br 450 gr…"). "br" yazıları satır sonuna döner.
        Şablon bu metni sayfada özellik adı ve değeri olarak ayırıp Teknik özellikler tablosunda gösterir; saklı açıklama değişmez, değer ve birim eklenmez.
        Kaynakta "0" ya da "-" yazan değerler (bilgi yok) gösterilmez.</p>
    <p><strong><?= (int) $glued['count'] ?></strong> üründe ayrıldı (açıklaması olan <?= (int) $glued['total'] ?> üründen).</p>
    <?php if ($glued['samples']): ?><div class="table-wrap"><table class="table"><thead><tr><th>Ürün</th><th>Önceki metin</th><th class="right">Özellik</th></tr></thead><tbody>
        <?php foreach ($glued['samples'] as $g): ?><tr><td><a href="<?= e(url('/yonetim/urun-aciklama-sablonu?urun=' . $g['id'])) ?>"><?= e($g['name']) ?></a></td><td class="small muted"><?= e($g['before']) ?></td><td class="right"><?= (int) $g['pairs'] ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</section>
<?php if ($p): ?>
<section class="card">
    <div class="card-head"><h2>Önizleme: <?= e($p['name']) ?></h2>
        <form method="get" class="inline-form"><input name="urun" type="number" placeholder="Ürün no" aria-label="Ürün no" style="width:8rem"><button class="btn btn-light btn-sm">Göster</button></form></div>
    <?php if ($preview !== null): ?>
        <style>.pd-tpl-preview .pd-tpl{display:grid;gap:18px}.pd-tpl-preview h3{font-size:1rem;margin:0 0 8px;padding-bottom:4px;border-bottom:2px solid #ff7a00;display:inline-block}
        .pd-tpl-preview .pd-tpl-hl{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:8px}
        .pd-tpl-preview .pd-tpl-hl li{background:#f3f7fc;border:1px solid #e3e9f1;border-radius:10px;padding:8px 10px;display:flex;flex-direction:column}
        .pd-tpl-preview .pd-tpl-hl span{font-size:.8rem;color:#5b6b82}.pd-tpl-preview table.specs{width:100%;border-collapse:collapse}
        .pd-tpl-preview table.specs th,.pd-tpl-preview table.specs td{text-align:left;padding:6px 10px;border-bottom:1px solid #e3e9f1}.pd-tpl-preview table.specs th{width:40%;color:#5b6b82;font-weight:500}
        .pd-tpl-preview .pd-tpl-box{background:#fff7ec;border-radius:10px;padding:8px 12px;margin:0}</style>
        <p class="small"><a href="<?= e(\Sp\Modules\Catalog\Catalog::productUrl($p)) ?>" target="_blank" rel="noopener">Ürün sayfasında gör ↗</a></p>
        <div class="pd-tpl-preview"><?= $preview ?></div><?php else: ?><p class="muted">Şablon kapalı.</p><?php endif; ?>
</section>
<?php endif; ?>
