<?php /** @var array $s @var string $message */ ?>
<p>Merhaba <?= e($s['contact_name']) ?>,</p>
<p><strong><?= e($s['name']) ?></strong> aktarımı bu sefer çalışmadı, fiyat ve stoklarınız son başarılı aktarımdaki hâliyle kaldı.</p>
<p>Sebep: <?= e($message) ?></p>
<p>Sıradaki güncellemede yeniden deneyeceğiz. Sorun sürerse bağlantınızı kontrol edin.</p>
<p><a href="<?= e(url('/satici-paneli/aktarim/' . $s['id'])) ?>">Aktarımı aç</a></p>
