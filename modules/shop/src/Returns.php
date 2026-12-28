<?php
declare(strict_types=1);

namespace Sp\Modules\Shop;

use Sp\Core\App;

/** İade talebi yardımcıları: fotoğraflar (gizli klasörde), iade edilemeyen kategoriler, kusur sebepleri. */
final class Returns
{
    /** Bu sebeplerde iade edilemeyen kategoride de iade alınır (ayıplı mal). */
    public const DEFECT_REASONS = ['Yanlış ürün geldi', 'Hasarlı / kusurlu geldi', 'Açıklamaya uymuyor'];

    private const MAX_PHOTOS = 3;
    private const MAX_BYTES = 5 * 1024 * 1024;
    private const MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public static function dir(App $app): string
    {
        return (string) ($app->config->get('paths.private') ?: $app->path('storage/private')) . '/returns';
    }

    /** Ürünün kategorisi ya da üst kategorilerinden biri "iade edilemez" mi (hijyen, kişiye özel). */
    public static function noReturn(App $app, int $productId): bool
    {
        $db = $app->db();
        $cat = (int) $db->value('SELECT category_id FROM products WHERE id = ?', [$productId]);
        for ($i = 0; $cat && $i < 8; $i++) {
            $c = $db->first('SELECT parent_id, no_return FROM categories WHERE id = ?', [$cat]);
            if (!$c) {
                break;
            }
            if ((int) $c['no_return'] === 1) {
                return true;
            }
            $cat = (int) $c['parent_id'];
        }
        return false;
    }

    /**
     * Yüklenen fotoğrafları gizli klasöre kaydet. @param array<string, mixed> $files $_FILES biçimi (çoklu)
     * @return list<string>|string kaydedilen göreli yollar ya da hata
     */
    public static function storePhotos(App $app, array $files): array|string
    {
        $list = [];
        if (isset($files['name']) && is_array($files['name'])) {
            foreach ($files['name'] as $i => $n) {
                $list[] = ['name' => $n, 'tmp_name' => $files['tmp_name'][$i] ?? '', 'error' => $files['error'][$i] ?? UPLOAD_ERR_NO_FILE, 'size' => $files['size'][$i] ?? 0];
            }
        } elseif (isset($files['tmp_name'])) {
            $list[] = $files;
        }
        $list = array_values(array_filter($list, fn($f) => (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE));
        if (count($list) > self::MAX_PHOTOS) {
            return 'En fazla ' . self::MAX_PHOTOS . ' fotoğraf ekleyebilirsiniz.';
        }
        $saved = [];
        foreach ($list as $f) {
            $tmp = (string) $f['tmp_name'];
            if ((int) $f['error'] !== UPLOAD_ERR_OK || !is_file($tmp) || (PHP_SAPI !== 'cli' && !is_uploaded_file($tmp))) {
                return 'Fotoğraf yüklenemedi, yeniden deneyin.';
            }
            if (filesize($tmp) > self::MAX_BYTES) {
                return 'Her fotoğraf en fazla 5 MB olabilir.';
            }
            $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
            if (!isset(self::MIMES[$mime]) || @getimagesize($tmp) === false) {
                return 'Fotoğraf JPG, PNG ya da WEBP olmalı.';
            }
            $rel = date('Y/m') . '/' . bin2hex(random_bytes(16)) . '.' . self::MIMES[$mime];
            $dir = dirname(self::dir($app) . '/' . $rel);
            if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
                return 'Fotoğraf kaydedilemedi.';
            }
            if (!@copy($tmp, self::dir($app) . '/' . $rel)) {
                return 'Fotoğraf kaydedilemedi.';
            }
            $saved[] = $rel;
        }
        return $saved;
    }

    /** @return string|null fotoğrafın tam yolu (yol göreli ve klasör içinde olmalı) */
    public static function photoPath(App $app, string $rel): ?string
    {
        if (!preg_match('~^\d{4}/\d{2}/[a-f0-9]{32}\.(jpg|png|webp)$~', $rel)) {
            return null;
        }
        $p = self::dir($app) . '/' . $rel;
        return is_file($p) ? $p : null;
    }

    /**
     * İade/değişim talebinin durumunu değiştir (yönetim, satıcı ya da süresi dolunca kendiliğinden). "return.updated" olayı tetiklenir:
     * "Ücret iade edildi" olunca müşteriye para iadesi ve satıcının hakedişinden düşüm buna bağlıdır.
     * @return string|null hata
     */
    public static function setStatus(App $app, int $id, string $status, string $note = '', bool $notify = true, string $by = 'admin', string $rejectReason = '', int $userId = 0, array $input = []): ?string
    {
        $db = $app->db();
        $rr = $db->first('SELECT rr.*, o.email, o.number, o.track_token, o.id AS oid, oi.name AS item_name FROM return_requests rr JOIN orders o ON o.id = rr.order_id
            LEFT JOIN order_items oi ON oi.id = rr.order_item_id WHERE rr.id = ?', [$id]);
        $statuses = Admin\ReturnsController::STATUSES;
        if (!$rr || !isset($statuses[$status])) {
            return 'Talep bulunamadı.';
        }
        if ($status === 'rejected' && trim($rejectReason) === '' && $by !== 'admin') {
            return 'Ret sebebini yazın.';
        }
        if ($rr['type'] === 'exchange' && $status === 'refunded' || $rr['type'] === 'return' && $status === 'exchanged') {
            return 'Bu talep türünde bu durum seçilemez.';
        }
        if (in_array($rr['status'], ['refunded', 'exchanged'], true) && $status !== $rr['status']) {
            return 'Sonuçlanmış talep değiştirilemez.';
        }
        $upd = ['status' => $status, 'updated_at' => $db->now()];
        if ($note !== '' || $by === 'admin') {
            $upd['admin_note'] = mb_substr($note, 0, 2000);
        }
        if ($status === 'rejected') {
            $upd['reject_reason'] = mb_substr(trim($rejectReason !== '' ? $rejectReason : $note), 0, 255);
        }
        if (in_array($status, ['approved', 'rejected'], true) && in_array($rr['status'], ['requested'], true)) {
            $upd['decided_at'] = $db->now();
            $upd['decided_by'] = $by;
        }
        $db->update('return_requests', $upd, ['id' => $id]);
        $label = $statuses[$status];
        $text = ($rr['type'] === 'exchange' ? 'Değişim' : 'İade') . ' talebi: ' . $label . ($status === 'rejected' && $upd['reject_reason'] !== '' ? ' · ' . $upd['reject_reason'] : '')
            . ($note !== '' && $status !== 'rejected' ? ' · ' . $note : '');
        $app->container->get('orders')->history((int) $rr['oid'], (string) $db->value('SELECT status FROM orders WHERE id = ?', [$rr['oid']]), $text, $notify, $userId);
        if ($notify && $status !== $rr['status']) {
            $app->container->get('shop.mail')->send($rr['email'], ($rr['type'] === 'exchange' ? 'Değişim' : 'İade') . ' talebiniz: ' . $label, 'return-status',
                ['rr' => $rr, 'label' => $label, 'note' => $status === 'rejected' ? (string) $upd['reject_reason'] : $note]);
        }
        \Sp\Core\Support\Activity::log('return.update', 'return', $id, ['status' => [$rr['status'], $status], 'by' => $by]);
        $app->events()->dispatch('return.updated', ['id' => $id, 'from' => $rr['status'], 'to' => $status, 'request' => $rr, 'by' => $by, 'input' => $input]);
        return null;
    }
}
