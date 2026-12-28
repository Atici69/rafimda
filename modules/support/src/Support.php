<?php
declare(strict_types=1);

namespace Sp\Modules\Support;

use Sp\Core\App;

/**
 * Destek talepleri. Müşteri (üye ya da değil) ve satıcı talep açar; ekip yanıtlar. Ekler gizli klasörde tutulur ve
 * yalnızca talebin sahibi ile ekip indirebilir. İlk yanıt hedefi ayardan (varsayılan 24 saat); süresi geçen talepler öne çıkar.
 */
final class Support
{
    public const CUSTOMER_CATEGORIES = ['order' => 'Siparişim', 'shipping' => 'Kargo ve teslimat', 'return' => 'İade ve değişim', 'payment' => 'Ödeme ve fatura',
        'product' => 'Ürün hakkında', 'complaint' => 'Şikâyet', 'account' => 'Üyelik ve hesap', 'other' => 'Diğer'];
    public const SELLER_CATEGORIES = ['finance' => 'Hakediş ve ödeme', 'product' => 'Ürün ve onay', 'order' => 'Sipariş ve kargo', 'return' => 'İade',
        'store' => 'Mağaza ve belgeler', 'technical' => 'Teknik sorun', 'other' => 'Diğer'];
    public const STATUSES = ['open' => 'Yanıt bekliyor', 'answered' => 'Yanıtlandı', 'waiting' => 'Sizden bilgi bekleniyor', 'closed' => 'Kapandı'];
    private const MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

    public function __construct(private App $app)
    {
    }

    public static function slaHours(): int
    {
        return max(1, (int) (setting('support.sla_hours', '24') ?: 24));
    }

    /**
     * @param array{kind: string, name: string, email: string, category: string, subject: string, body: string, customer_id?: int, vendor_id?: int, order_id?: int, priority?: string} $d
     * @param list<array<string, mixed>> $files
     * @return array{0: ?array, 1: ?string} [talep, hata]
     */
    public function open(array $d, array $files = []): array
    {
        $kind = $d['kind'] === 'seller' ? 'seller' : 'customer';
        $cats = $kind === 'seller' ? self::SELLER_CATEGORIES : self::CUSTOMER_CATEGORIES;
        $name = trim(strip_tags((string) $d['name']));
        $email = mb_strtolower(trim((string) $d['email']));
        $subject = trim(strip_tags((string) $d['subject']));
        $body = trim(strip_tags((string) $d['body']));
        if (!isset($cats[$d['category']])) {
            return [null, 'Konu seçin.'];
        }
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [null, 'Adınızı ve geçerli bir e-posta adresi yazın.'];
        }
        if (mb_strlen($subject) < 3 || mb_strlen($body) < 10) {
            return [null, 'Başlığı ve en az 10 karakterlik açıklamayı yazın.'];
        }
        [$attach, $err] = $this->storeFiles($files);
        if ($err) {
            return [null, $err];
        }
        $db = $this->app->db();
        $now = $db->now();
        $id = $db->transaction(function () use ($db, $d, $kind, $name, $email, $subject, $body, $attach, $now) {
            $id = $db->insert('support_tickets', ['number' => 'DST-' . bin2hex(random_bytes(5)), 'token' => bin2hex(random_bytes(20)), 'kind' => $kind,
                'customer_id' => (int) ($d['customer_id'] ?? 0), 'vendor_id' => (int) ($d['vendor_id'] ?? 0), 'order_id' => (int) ($d['order_id'] ?? 0),
                'name' => mb_substr($name, 0, 120), 'email' => mb_substr($email, 0, 190), 'category' => $d['category'], 'subject' => mb_substr($subject, 0, 190),
                'status' => 'open', 'priority' => ($d['priority'] ?? '') === 'high' ? 'high' : 'normal', 'assigned_to' => 0,
                'due_at' => date('Y-m-d H:i:s', time() + self::slaHours() * 3600), 'last_message_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
            $db->update('support_tickets', ['number' => sprintf('DST-%06d', $id)], ['id' => $id]);
            $db->insert('support_messages', ['ticket_id' => $id, 'author' => $kind, 'user_id' => 0, 'author_name' => mb_substr($name, 0, 120), 'body' => mb_substr($body, 0, 5000),
                'attachments' => json_encode($attach, JSON_UNESCAPED_UNICODE), 'internal' => 0, 'created_at' => $now]);
            return $id;
        });
        $t = $this->find((int) $id);
        $this->mail($t['email'], 'Destek talebiniz alındı: ' . $t['number'], 'opened', ['t' => $t]);
        if ($to = setting('support.email') ?: (setting('mail.admin_to') ?: setting('site.email'))) {
            $this->mail((string) $to, 'Yeni destek talebi: ' . $t['number'] . ' · ' . $t['subject'], 'admin-new', ['t' => $t, 'body' => $body]);
        }
        $this->app->events()->dispatch('support.opened', ['id' => (int) $id]);
        return [$t, null];
    }

    /** Müşteri ya da satıcı yazar (talep yeniden "yanıt bekliyor" olur). */
    public function replyAsOwner(array $t, string $body, array $files = []): ?string
    {
        $body = trim(strip_tags($body));
        if (mb_strlen($body) < 2) {
            return 'Mesajınızı yazın.';
        }
        if ($t['status'] === 'closed' && strtotime((string) $t['closed_at']) < time() - 14 * 86400) {
            return 'Bu talep kapandı. Yeni bir talep açın.';
        }
        [$attach, $err] = $this->storeFiles($files);
        if ($err) {
            return $err;
        }
        $db = $this->app->db();
        $db->insert('support_messages', ['ticket_id' => $t['id'], 'author' => $t['kind'], 'user_id' => 0, 'author_name' => (string) $t['name'], 'body' => mb_substr($body, 0, 5000),
            'attachments' => json_encode($attach, JSON_UNESCAPED_UNICODE), 'internal' => 0, 'created_at' => $db->now()]);
        $db->update('support_tickets', ['status' => 'open', 'closed_at' => null, 'last_message_at' => $db->now(), 'updated_at' => $db->now()], ['id' => $t['id']]);
        return null;
    }

    /** Ekip yanıtı ya da iç not; durum değiştirilebilir. */
    public function replyAsStaff(int $ticketId, int $userId, string $userName, string $body, string $status, bool $internal, array $files = []): ?string
    {
        $t = $this->find($ticketId);
        if (!$t) {
            return 'Talep bulunamadı.';
        }
        $body = trim(strip_tags($body));
        $db = $this->app->db();
        if ($body !== '') {
            [$attach, $err] = $this->storeFiles($files);
            if ($err) {
                return $err;
            }
            $db->insert('support_messages', ['ticket_id' => $ticketId, 'author' => 'staff', 'user_id' => $userId, 'author_name' => mb_substr($userName, 0, 120),
                'body' => mb_substr($body, 0, 5000), 'attachments' => json_encode($attach, JSON_UNESCAPED_UNICODE), 'internal' => $internal ? 1 : 0, 'created_at' => $db->now()]);
        }
        $status = isset(self::STATUSES[$status]) ? $status : ($body !== '' && !$internal ? 'answered' : (string) $t['status']);
        $upd = ['status' => $status, 'updated_at' => $db->now(), 'closed_at' => $status === 'closed' ? $db->now() : null];
        if ($body !== '' && !$internal) {
            $upd['last_message_at'] = $db->now();
            if (!$t['first_reply_at']) {
                $upd['first_reply_at'] = $db->now();
            }
        }
        if (!$t['assigned_to']) {
            $upd['assigned_to'] = $userId;
        }
        $db->update('support_tickets', $upd, ['id' => $ticketId]);
        if ($body !== '' && !$internal) {
            $this->mail((string) $t['email'], 'Destek talebinize yanıt: ' . $t['number'], 'reply', ['t' => $this->find($ticketId), 'body' => $body]);
        }
        return null;
    }

    public function find(int $id): ?array
    {
        return $this->app->db()->first('SELECT * FROM support_tickets WHERE id = ?', [$id]);
    }

    public function findByToken(string $number, string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{40}$/', $token)) {
            return null;
        }
        $t = $this->app->db()->first('SELECT * FROM support_tickets WHERE number = ? AND kind = ?', [$number, 'customer']);
        return $t && hash_equals((string) $t['token'], $token) ? $t : null;
    }

    /** @return list<array<string, mixed>> */
    public function messages(int $ticketId, bool $withInternal = false): array
    {
        return $this->app->db()->all('SELECT * FROM support_messages WHERE ticket_id = ?' . ($withInternal ? '' : ' AND internal = 0') . ' ORDER BY id', [$ticketId]);
    }

    /** Talebe ait ekin dosya yolu (indirme yetkisi çağıranda denetlenir). */
    public function attachmentPath(int $ticketId, int $messageId, int $n): ?array
    {
        $m = $this->app->db()->first('SELECT attachments, internal FROM support_messages WHERE id = ? AND ticket_id = ?', [$messageId, $ticketId]);
        $list = $m ? (json_decode((string) $m['attachments'], true) ?: []) : [];
        $a = $list[$n] ?? null;
        if (!$a || !preg_match('~^\d{4}/\d{2}/[a-f0-9]{32}\.(jpg|png|webp|pdf)$~', (string) $a['path'])) {
            return null;
        }
        $p = $this->dir() . '/' . $a['path'];
        return is_file($p) ? ['path' => $p, 'mime' => (string) $a['mime'], 'name' => (string) $a['name'], 'internal' => (bool) $m['internal']] : null;
    }

    /** @return array{0: list<array<string, string>>, 1: ?string} */
    private function storeFiles(array $files): array
    {
        $files = array_values(array_filter($files, fn($f) => is_array($f) && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE));
        if (count($files) > 3) {
            return [[], 'En çok 3 dosya ekleyebilirsiniz.'];
        }
        $out = [];
        foreach ($files as $f) {
            $tmp = (string) ($f['tmp_name'] ?? '');
            if (($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_file($tmp) || (int) filesize($tmp) > 5 * 1024 * 1024) {
                return [[], 'Her dosya en çok 5 MB olabilir.'];
            }
            $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
            if (!isset(self::MIMES[$mime])) {
                return [[], 'Yalnızca JPG, PNG, WebP ekran görüntüsü ya da PDF ekleyebilirsiniz.'];
            }
            $dir = $this->dir() . '/' . date('Y/m');
            if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
                return [[], 'Dosya kaydedilemedi.'];
            }
            $name = bin2hex(random_bytes(16)) . '.' . self::MIMES[$mime];
            if (!(is_uploaded_file($tmp) ? move_uploaded_file($tmp, "$dir/$name") : copy($tmp, "$dir/$name"))) {
                return [[], 'Dosya kaydedilemedi.'];
            }
            $out[] = ['path' => date('Y/m') . '/' . $name, 'name' => mb_substr(basename((string) ($f['name'] ?? 'dosya')), 0, 120), 'mime' => $mime];
        }
        return [$out, null];
    }

    public function dir(): string
    {
        $d = (string) ($this->app->config->get('paths.private') ?: $this->app->path('storage/private')) . '/support';
        if (!is_dir($d)) {
            mkdir($d, 0775, true);
        }
        return $d;
    }

    /** @return array<string, int> durum → adet */
    public function counts(string $kind = ''): array
    {
        $out = array_fill_keys(array_keys(self::STATUSES), 0);
        $sql = 'SELECT status, COUNT(*) AS n FROM support_tickets' . ($kind !== '' ? ' WHERE kind = ?' : '') . ' GROUP BY status';
        foreach ($this->app->db()->all($sql, $kind !== '' ? [$kind] : []) as $r) {
            $out[$r['status']] = (int) $r['n'];
        }
        return $out;
    }

    private function mail(string $to, string $subject, string $template, array $data): void
    {
        if ($to === '') {
            return;
        }
        try {
            $view = $this->app->view();
            $body = $view->render('support::mail/' . $template, $data);
            $html = $view->render('shop::mail/layout', ['subject' => $subject, 'body' => $body]);
            $this->app->mailer()->send($to, $subject . ' | ' . setting('site.name', 'Rafımda'), $html, setting('site.email'));
        } catch (\Throwable $e) {
            $this->app->logger()->log('error', 'Destek e-postası gönderilemedi: ' . $e->getMessage(), [], 'mail');
        }
    }

    /** Duyuru yayınlar; isterse onaylı satıcılara e-posta gönderir. */
    public function announce(string $title, string $body, bool $important, bool $email, int $userId): ?string
    {
        $title = trim(strip_tags($title));
        $body = trim(strip_tags($body));
        if (mb_strlen($title) < 3 || mb_strlen($body) < 10) {
            return 'Başlık ve en az 10 karakterlik metin yazın.';
        }
        $db = $this->app->db();
        $now = $db->now();
        $id = $db->insert('announcements', ['audience' => 'sellers', 'title' => mb_substr($title, 0, 190), 'body' => mb_substr($body, 0, 10000), 'important' => $important ? 1 : 0,
            'emailed' => 0, 'created_by' => $userId, 'published_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        if ($email && $db->tableExists('vendors')) {
            $n = 0;
            foreach ($db->all("SELECT email FROM vendors WHERE status = 'approved' AND is_platform = 0 AND email <> ''") as $v) {
                $this->mail((string) $v['email'], 'Rafımda duyurusu: ' . $title, 'announcement', ['title' => $title, 'body' => $body]);
                $n++;
            }
            $db->update('announcements', ['emailed' => $n], ['id' => $id]);
        }
        return null;
    }

    /** @return list<array<string, mixed>> satıcının gördüğü duyurular, okundu bilgisiyle */
    public function announcementsFor(int $vendorId, int $limit = 50): array
    {
        return $this->app->db()->all("SELECT a.*, r.read_at FROM announcements a LEFT JOIN announcement_reads r ON r.announcement_id = a.id AND r.vendor_id = ?
            WHERE a.audience = 'sellers' AND a.published_at IS NOT NULL ORDER BY a.published_at DESC LIMIT " . max(1, $limit), [$vendorId]);
    }

    public function unreadCount(int $vendorId): int
    {
        return (int) $this->app->db()->value("SELECT COUNT(*) FROM announcements a WHERE a.audience = 'sellers' AND a.published_at IS NOT NULL
            AND NOT EXISTS (SELECT 1 FROM announcement_reads r WHERE r.announcement_id = a.id AND r.vendor_id = ?)", [$vendorId]);
    }

    public function markRead(int $vendorId): void
    {
        $db = $this->app->db();
        foreach ($db->all("SELECT a.id FROM announcements a WHERE a.audience = 'sellers' AND NOT EXISTS (SELECT 1 FROM announcement_reads r WHERE r.announcement_id = a.id AND r.vendor_id = ?)", [$vendorId]) as $a) {
            try {
                $db->insert('announcement_reads', ['announcement_id' => (int) $a['id'], 'vendor_id' => $vendorId, 'read_at' => $db->now()]);
            } catch (\Throwable) {
            }
        }
    }
}
