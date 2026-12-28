<?php /** @var array $d */ ?>
<p><?= e(\Sp\Modules\Vendor\Vendors::DOCUMENTS[$d['kind']] ?? $d['kind']) ?> belgenizin geçerlilik süresi <strong><?= e(date('d.m.Y', strtotime((string) $d['expires_at']))) ?></strong> tarihinde doluyor.</p>
<p>Süresi dolmadan güncel belgeyi satıcı panelinde Belgeler bölümünden yükleyin. Süresi geçen belge olduğunda yeni ürün açılamaz.</p>
