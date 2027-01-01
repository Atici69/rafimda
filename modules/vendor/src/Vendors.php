<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;
use Sp\Core\Support\Activity;

/**
 * Satıcılar: başvuru, belge, onay, ret, askı ve Rafımda'nın kendi mağazası.
 * Satıcı bir şirket ya da şahıs şirketidir; her başvuru yönetici tarafından elle onaylanır.
 */
final class Vendors
{
    public const STATUSES = ['pending' => 'Onay bekliyor', 'approved' => 'Onaylı', 'rejected' => 'Reddedildi', 'suspended' => 'Askıda', 'closed' => 'Kapatıldı (arşiv)'];
    /** Satıcı silinirken işlem kaydı sayılan tablolar: biri doluysa satıcı silinmez, kapatılıp arşivlenir (yasal saklama). */
    private const ACTIVITY_TABLES = ['vendor_orders' => 'sipariş paketi', 'order_items' => 'sipariş kalemi', 'vendor_ledger' => 'cüzdan hareketi', 'vendor_payouts' => 'hakediş ödemesi',
        'commission_invoices' => 'komisyon faturası', 'showcase_campaigns' => 'vitrin kampanyası', 'disputes' => 'uyuşmazlık'];
    /** Yönetimin eklediği satıcı: sözleşmeyi ilk girişte kendisi onaylayacak */
    public const CONTRACT_PENDING = 'bekliyor';
    public const TYPES = ['company' => 'Şirket (Ltd. Şti., A.Ş.)', 'sole' => 'Şahıs şirketi'];
    public const DOCUMENTS = [
        'tax_plate' => 'Vergi levhası',
        'signature' => 'İmza sirküleri / imza beyannamesi',
        'trade_registry' => 'Ticaret sicil gazetesi',
        'id_card' => 'Yetkili kimlik fotokopisi',
        'other' => 'Diğer belge',
    ];
    /** Başvuruda zorunlu belgeler */
    public const REQUIRED_DOCUMENTS = ['tax_plate', 'signature'];
    private const DOC_MIMES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
    private const DOC_MAX = 5 * 1024 * 1024;

    private ?array $platform = null;

    public function __construct(private App $app)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $id > 0 ? $this->app->db()->first('SELECT * FROM vendors WHERE id = ?', [$id]) : null;
    }

    /** @return array<string, mixed>|null */
    public function findBySlug(string $slug): ?array
    {
        return $this->app->db()->first('SELECT * FROM vendors WHERE slug = ?', [$slug]);
    }

    /** Rafımda'nın kendi mağazası (yönetimden eklenen ürünler). Yoksa oluşturulur. @return array<string, mixed> */
    public function platform(): array
    {
        if ($this->platform !== null) {
            return $this->platform;
        }
        $db = $this->app->db();
        $row = $db->first('SELECT * FROM vendors WHERE is_platform = 1 ORDER BY id LIMIT 1');
        if (!$row) {
            $name = setting('site.name', 'Rafımda') ?: 'Rafımda';
            $id = $db->insert('vendors', [
                'slug' => $this->uniqueSlug(slugify($name, 'rafimda')), 'name' => $name, 'type' => 'company', 'legal_name' => $name,
                'tax_office' => '', 'tax_number' => '', 'mersis' => '', 'kep' => '', 'iban' => '', 'iban_holder' => '', 'contact_name' => '',
                'email' => setting('site.email'), 'phone' => '', 'city' => '', 'district' => '', 'address' => '', 'main_category_id' => 0, 'logo_id' => 0,
                'about' => '', 'status' => 'approved', 'status_reason' => '', 'free_shipping_limit' => 0, 'is_platform' => 1,
                'contract_version' => '', 'contract_ip' => '', 'approved_at' => $db->now(), 'approved_by' => 0,
                'invite_code' => $this->app->container->get('vendor.invites')->newCode(), 'invited_by' => 0,
                'created_at' => $db->now(), 'updated_at' => $db->now(),
            ]);
            $row = $this->find($id);
        }
        return $this->platform = $row;
    }

    public function platformId(): int
    {
        return (int) $this->platform()['id'];
    }

    /** Yönetim bu mağazanın ürünlerinin onaysız yayınlanmasına izin verdi mi */
    public static function autoApproves(App $app, int $vendorId): bool
    {
        return $vendorId > 0 && (bool) $app->db()->value('SELECT auto_approve FROM vendors WHERE id = ?', [$vendorId]);
    }

    /** Satıcının vitrinde görünüp görünmediği. @param array<string, mixed>|null $v */
    public static function visible(?array $v): bool
    {
        return $v !== null && $v['status'] === 'approved';
    }

    public function uniqueSlug(string $slug, int $exceptId = 0): string
    {
        $base = $slug !== '' ? $slug : 'magaza';
        $try = $base;
        $n = 2;
        while ($this->app->db()->value('SELECT id FROM vendors WHERE slug = ? AND id != ?', [$try, $exceptId])) {
            $try = $base . '-' . $n++;
        }
        return $try;
    }

    /* ------------------------------------------------------------ doğrulama */

    /** TR IBAN: TR + 24 hane, mod-97 doğrulaması. Boşluksuz büyük harf döndürür ya da null. */
    public static function normalizeIban(string $iban): ?string
    {
        $iban = strtoupper(preg_replace('/\s+/', '', $iban) ?? '');
        if (!preg_match('/^TR\d{24}$/', $iban)) {
            return null;
        }
        $moved = substr($iban, 4) . substr($iban, 0, 4);
        $digits = '';
        foreach (str_split($moved) as $ch) {
            $digits .= ctype_alpha($ch) ? (string) (ord($ch) - 55) : $ch;
        }
        $mod = 0;
        foreach (str_split($digits, 7) as $part) {
            $mod = (int) ((string) $mod . $part) % 97;
        }
        return $mod === 1 ? $iban : null;
    }

    /** Vergi numarası (10 hane) ya da şahıs şirketlerinde TC kimlik numarası (11 hane). */
    public static function validTaxNumber(string $n): bool
    {
        return (bool) preg_match('/^\d{10,11}$/', $n);
    }

    /**
     * Başvuru verisini denetle. @param array<string, mixed> $in @param array<string, mixed> $files
     * @return array<string, string> alan => hata
     */
    public function validateApplication(array $in, array $files): array
    {
        $err = [];
        $req = ['name' => 'Mağaza adı', 'legal_name' => 'Ticari ünvan', 'tax_office' => 'Vergi dairesi', 'tax_number' => 'Vergi numarası',
            'contact_name' => 'Yetkili adı soyadı', 'email' => 'E-posta', 'phone' => 'Telefon', 'city' => 'İl', 'district' => 'İlçe', 'address' => 'Adres',
            'iban' => 'IBAN', 'iban_holder' => 'IBAN sahibi'];
        foreach ($req as $k => $label) {
            if (trim((string) ($in[$k] ?? '')) === '') {
                $err[$k] = "$label zorunlu.";
            }
        }
        if (!isset(self::TYPES[(string) ($in['type'] ?? '')])) {
            $err['type'] = 'Şirket türünü seçin.';
        }
        $email = mb_strtolower(trim((string) ($in['email'] ?? '')));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $err['email'] = 'Geçerli bir e-posta girin.';
        } elseif ($email !== '' && $this->app->db()->value('SELECT id FROM vendor_users WHERE email = ?', [$email])) {
            $err['email'] = 'Bu e-posta ile bir satıcı hesabı zaten var. Satıcı paneline giriş yapın.';
        }
        $tax = preg_replace('/\D/', '', (string) ($in['tax_number'] ?? '')) ?? '';
        if (!isset($err['tax_number']) && !self::validTaxNumber($tax)) {
            $err['tax_number'] = 'Vergi numarası 10 hane (şahıs şirketinde TC kimlik no 11 hane) olmalı.';
        } elseif (!isset($err['tax_number']) && $this->app->db()->value("SELECT id FROM vendors WHERE tax_number = ? AND status = 'banned'", [$tax])) {
            $err['tax_number'] = 'Bu vergi numarasıyla Rafımda\'da satış yapılamaz.';
        } elseif (!isset($err['tax_number']) && $this->app->db()->value("SELECT id FROM vendors WHERE tax_number = ? AND status IN ('pending','approved','suspended')", [$tax])) {
            $err['tax_number'] = 'Bu vergi numarasıyla açılmış ya da incelenen bir başvuru var.';
        }
        if (!isset($err['iban']) && self::normalizeIban((string) $in['iban']) === null) {
            $err['iban'] = 'IBAN geçersiz. TR ile başlayan 26 karakterli IBAN girin.';
        }
        $pass = (string) ($in['password'] ?? '');
        if (mb_strlen($pass) < 10) {
            $err['password'] = 'Şifre en az 10 karakter olmalı.';
        } elseif ($pass !== (string) ($in['password_confirm'] ?? '')) {
            $err['password_confirm'] = 'Şifreler aynı değil.';
        }
        if (trim((string) ($in['invite'] ?? '')) !== '' && !$this->app->container->get('vendor.invites')->inviterByCode((string) $in['invite'])) {
            $err['invite'] = 'Davet kodu geçersiz. Kodu kontrol edin ya da boş bırakın.';
        }
        if (empty($in['accept_contract'])) {
            $err['accept_contract'] = 'Satıcı sözleşmesini onaylamanız gerekiyor.';
        }
        if (empty($in['accept_kvkk'])) {
            $err['accept_kvkk'] = 'Aydınlatma metnini okuduğunuzu onaylayın.';
        }
        foreach (self::DOCUMENTS as $kind => $label) {
            $f = $files[$kind] ?? null;
            $has = is_array($f) && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            if (!$has) {
                if (in_array($kind, self::REQUIRED_DOCUMENTS, true)) {
                    $err['doc_' . $kind] = "$label zorunlu.";
                }
                continue;
            }
            if ($msg = $this->checkDocument($f)) {
                $err['doc_' . $kind] = "$label: $msg";
            }
        }
        return $err;
    }

    /** @param array<string, mixed> $f */
    private function checkDocument(array $f): ?string
    {
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_file((string) ($f['tmp_name'] ?? ''))) {
            return 'Dosya yüklenemedi.';
        }
        if ((int) ($f['size'] ?? 0) > self::DOC_MAX || filesize((string) $f['tmp_name']) > self::DOC_MAX) {
            return 'Dosya en fazla 5 MB olabilir.';
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file((string) $f['tmp_name']);
        return isset(self::DOC_MIMES[$mime]) ? null : 'Yalnızca PDF, JPG ya da PNG yükleyin.';
    }

    /**
     * Başvuruyu kaydet: satıcı (onay bekliyor), mağaza sahibi kullanıcı, belgeler, sözleşme onayı.
     * @param array<string, mixed> $in @param array<string, mixed> $files
     * @return int satıcı id
     */
    public function apply(array $in, array $files, string $ip): int
    {
        $db = $this->app->db();
        $email = mb_strtolower(trim((string) $in['email']));
        $invites = $this->app->container->get('vendor.invites');
        $inviter = $invites->inviterByCode((string) ($in['invite'] ?? ''));
        $id = $db->transaction(function () use ($db, $in, $files, $ip, $email, $invites, $inviter) {
            $name = mb_substr(trim((string) $in['name']), 0, 190);
            $vid = $db->insert('vendors', [
                'slug' => $this->uniqueSlug(slugify($name, 'magaza')), 'name' => $name, 'type' => (string) $in['type'],
                'legal_name' => mb_substr(trim((string) $in['legal_name']), 0, 255), 'tax_office' => mb_substr(trim((string) $in['tax_office']), 0, 120),
                'tax_number' => preg_replace('/\D/', '', (string) $in['tax_number']), 'mersis' => mb_substr(preg_replace('/\D/', '', (string) ($in['mersis'] ?? '')) ?? '', 0, 20),
                'kep' => mb_substr(trim((string) ($in['kep'] ?? '')), 0, 190), 'iban' => (string) self::normalizeIban((string) $in['iban']),
                'iban_holder' => mb_substr(trim((string) $in['iban_holder']), 0, 255), 'contact_name' => mb_substr(trim((string) $in['contact_name']), 0, 160),
                'email' => $email, 'phone' => mb_substr(trim((string) $in['phone']), 0, 30), 'city' => mb_substr(trim((string) $in['city']), 0, 60),
                'district' => mb_substr(trim((string) $in['district']), 0, 80), 'address' => mb_substr(trim((string) $in['address']), 0, 1000),
                'main_category_id' => (int) ($in['main_category_id'] ?? 0), 'logo_id' => 0, 'about' => '', 'status' => 'pending', 'status_reason' => '',
                'free_shipping_limit' => 0, 'is_platform' => 0, 'contract_version' => setting('vendor.contract_version', '1') ?: '1',
                'contract_accepted_at' => $db->now(), 'contract_ip' => mb_substr($ip, 0, 45), 'approved_by' => 0,
                'invite_code' => $invites->newCode(), 'invited_by' => (int) ($inviter['id'] ?? 0),
                'created_at' => $db->now(), 'updated_at' => $db->now(),
            ]);
            $db->insert('vendor_users', ['vendor_id' => $vid, 'email' => $email, 'password' => password_hash((string) $in['password'], PASSWORD_DEFAULT),
                'name' => mb_substr(trim((string) $in['contact_name']), 0, 120), 'role' => 'owner', 'active' => 1, 'reset_token_hash' => '',
                'created_at' => $db->now(), 'updated_at' => $db->now()]);
            foreach (array_keys(self::DOCUMENTS) as $kind) {
                $f = $files[$kind] ?? null;
                if (is_array($f) && ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                    $this->storeDocument($vid, $kind, $f);
                }
            }
            return $vid;
        });
        Activity::log('vendor.applied', 'vendor', $id);
        $this->app->events()->dispatch('vendor.applied', ['id' => $id]);
        $v = $this->find($id);
        $mail = $this->app->container->get('vendor.mail');
        $mail->send($email, 'Satıcı başvurunuz alındı', 'applied', ['v' => $v]);
        if ($admin = setting('mail.admin_to') ?: setting('site.email')) {
            $mail->send($admin, 'Yeni satıcı başvurusu: ' . $v['name'], 'admin-applied', ['v' => $v]);
        }
        return $id;
    }

    /**
     * Yönetimden satıcı ekle: mağaza onaylı açılır, belge istenmez. Şifre boşsa rastgele üretilir.
     * Satıcı sözleşmesini ilk girişte satıcının kendisi onaylar.
     * @param array<string, mixed> $in
     * @return array{id: int, password: string, errors: array<string, string>}
     */
    public function createByAdmin(array $in, int $userId): array
    {
        $generated = '';
        $pass = (string) ($in['password'] ?? '');
        if ($pass === '') {
            $generated = $pass = self::randomPassword();
        }
        $check = ['password' => $pass, 'password_confirm' => $pass, 'accept_contract' => '1', 'accept_kvkk' => '1', 'invite' => ''] + $in;
        $err = array_filter($this->validateApplication($check, []), fn($k) => !str_starts_with((string) $k, 'doc_'), ARRAY_FILTER_USE_KEY);
        if ($err) {
            return ['id' => 0, 'password' => '', 'errors' => $err];
        }
        $db = $this->app->db();
        $email = mb_strtolower(trim((string) $in['email']));
        $invites = $this->app->container->get('vendor.invites');
        $id = $db->transaction(function () use ($db, $in, $email, $pass, $invites, $userId) {
            $name = mb_substr(trim((string) $in['name']), 0, 190);
            $vid = $db->insert('vendors', [
                'slug' => $this->uniqueSlug(slugify($name, 'magaza')), 'name' => $name, 'type' => (string) $in['type'],
                'legal_name' => mb_substr(trim((string) $in['legal_name']), 0, 255), 'tax_office' => mb_substr(trim((string) $in['tax_office']), 0, 120),
                'tax_number' => preg_replace('/\D/', '', (string) $in['tax_number']), 'mersis' => mb_substr(preg_replace('/\D/', '', (string) ($in['mersis'] ?? '')) ?? '', 0, 20),
                'kep' => mb_substr(trim((string) ($in['kep'] ?? '')), 0, 190), 'iban' => (string) self::normalizeIban((string) $in['iban']),
                'iban_holder' => mb_substr(trim((string) $in['iban_holder']), 0, 255), 'contact_name' => mb_substr(trim((string) $in['contact_name']), 0, 160),
                'email' => $email, 'phone' => mb_substr(trim((string) $in['phone']), 0, 30), 'city' => mb_substr(trim((string) $in['city']), 0, 60),
                'district' => mb_substr(trim((string) $in['district']), 0, 80), 'address' => mb_substr(trim((string) $in['address']), 0, 1000),
                'main_category_id' => (int) ($in['main_category_id'] ?? 0), 'logo_id' => 0, 'about' => '', 'status' => 'approved', 'status_reason' => '',
                'free_shipping_limit' => 0, 'is_platform' => 0, 'contract_version' => self::CONTRACT_PENDING, 'contract_ip' => '',
                'approved_at' => $db->now(), 'approved_by' => $userId, 'invite_code' => $invites->newCode(), 'invited_by' => 0,
                'created_at' => $db->now(), 'updated_at' => $db->now(),
            ]);
            $db->insert('vendor_users', ['vendor_id' => $vid, 'email' => $email, 'password' => password_hash($pass, PASSWORD_DEFAULT),
                'name' => mb_substr(trim((string) $in['contact_name']), 0, 120), 'role' => 'owner', 'active' => 1, 'reset_token_hash' => '',
                'created_at' => $db->now(), 'updated_at' => $db->now()]);
            return $vid;
        });
        Activity::log('vendor.created_by_admin', 'vendor', $id, ['name' => (string) $in['name']]);
        $this->app->container->get('vendor.compliance')->record($id, 'vendor', 'approved', 'Yönetim tarafından eklendi', 0, '', $userId);
        $this->app->events()->dispatch('vendor.approved', ['id' => $id]);
        if (!empty($in['send_mail'])) {
            $token = (string) $this->app->container->get('vendor.auth')->createResetToken($email, 3 * 86400);
            $this->app->container->get('vendor.mail')->send($email, 'Rafımda satıcı hesabınız açıldı', 'welcome',
                ['v' => $this->find($id), 'link' => url('/satici-paneli/sifre-yenile/' . $token), 'login' => url('/satici-paneli/giris')]);
        }
        return ['id' => $id, 'password' => $generated, 'errors' => []];
    }

    public static function randomPassword(): string
    {
        $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $out = '';
        for ($i = 0; $i < 14; $i++) {
            $out .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $out;
    }

    /**
     * Satıcı silinebilir mi: işlem kaydı yoksa tamamen silinir; varsa kapatılıp arşivlenir;
     * açık sipariş ya da ödenmemiş bakiye varsa önce bunlar kapanmalı.
     * @return array{mode: string, blockers: list<string>, records: array<string, int>}
     */
    public function deletionPlan(int $id): array
    {
        $db = $this->app->db();
        $v = $this->find($id);
        if (!$v || $v['is_platform']) {
            return ['mode' => 'none', 'blockers' => ['Rafımda\'nın kendi mağazası silinemez.'], 'records' => []];
        }
        $records = [];
        foreach (self::ACTIVITY_TABLES as $table => $label) {
            if ($db->tableExists($table) && ($n = (int) $db->value('SELECT COUNT(*) FROM ' . $db->ident($table) . ' WHERE vendor_id = ?', [$id]))) {
                $records[$label] = $n;
            }
        }
        if (!$records) {
            return ['mode' => 'delete', 'blockers' => [], 'records' => []];
        }
        $blockers = [];
        $open = (int) $db->value("SELECT COUNT(*) FROM vendor_orders WHERE vendor_id = ? AND status IN ('pending','processing','shipped')", [$id]);
        if ($open) {
            $blockers[] = "$open açık sipariş paketi var (hazırlanıyor ya da kargoda). Önce teslim edilmeli ya da iptal edilmeli.";
        }
        if ($db->value("SELECT COUNT(*) FROM return_requests r JOIN order_items oi ON oi.id = r.order_item_id WHERE oi.vendor_id = ? AND r.status IN ('requested','approved','received')", [$id])) {
            $blockers[] = 'Sonuçlanmamış iade talebi var. Önce iade sonuçlanmalı.';
        }
        $bal = $this->app->container->get('vendor.ledger')->balance($id);
        if (abs((float) $bal['total']) >= 0.01) {
            $blockers[] = 'Cüzdanda ' . money((float) $bal['total']) . ' bakiye var (ödenebilir ' . money((float) $bal['available']) . ', bekleyen ' . money((float) $bal['pending']) . '). Önce hakediş ödenmeli ya da mahsup edilmeli.';
        }
        return ['mode' => $v['status'] === 'closed' ? 'closed' : 'archive', 'blockers' => $blockers, 'records' => $records];
    }

    /**
     * Satıcıyı sil ya da kapatıp arşivle (deletionPlan'a göre). Hata varsa mesaj döner.
     * @return array{error: ?string, mode: string}
     */
    public function remove(int $id, string $reason, int $userId): array
    {
        $plan = $this->deletionPlan($id);
        $v = $this->find($id);
        if (!$v || $plan['mode'] === 'none') {
            return ['error' => $plan['blockers'][0] ?? 'Satıcı bulunamadı.', 'mode' => 'none'];
        }
        if ($plan['mode'] === 'closed') {
            return ['error' => 'Bu mağaza zaten kapatılıp arşivlendi.', 'mode' => 'closed'];
        }
        if ($plan['blockers']) {
            return ['error' => implode(' ', $plan['blockers']), 'mode' => $plan['mode']];
        }
        $db = $this->app->db();
        $reason = mb_substr(trim($reason), 0, 2000);
        if ($plan['mode'] === 'archive') {
            $db->transaction(function () use ($db, $id, $reason) {
                $db->update('vendors', ['status' => 'closed', 'status_reason' => $reason ?: 'Mağaza kapatıldı', 'updated_at' => $db->now()], ['id' => $id]);
                $db->query('UPDATE products SET active = 0, vendor_paused = 0, updated_at = ? WHERE vendor_id = ?', [$db->now(), $id]);
                $db->query('UPDATE vendor_users SET active = 0, reset_token_hash = ?, updated_at = ? WHERE vendor_id = ?', ['', $db->now(), $id]);
            });
            $this->app->container->get('catalog')->flush();
            Activity::log('vendor.closed', 'vendor', $id, ['reason' => $reason, 'name' => $v['name'], 'records' => $plan['records']]);
            $this->app->container->get('vendor.compliance')->record($id, 'vendor', 'closed', $reason ?: 'Mağaza kapatıldı, kayıtları arşivde', 0, '', $userId);
            return ['error' => null, 'mode' => 'archive'];
        }
        // İşlem kaydı yok: ürünleri, belgeleri ve satıcıya bağlı bütün satırlar silinir
        $catalog = $this->app->container->get('catalog');
        foreach ($db->all('SELECT id FROM products WHERE vendor_id = ?', [$id]) as $p) {
            $catalog->delete((int) $p['id']);
        }
        foreach ($db->all('SELECT * FROM vendor_documents WHERE vendor_id = ?', [$id]) as $doc) {
            if (($path = $this->documentPath($doc)) && is_file($path)) {
                @unlink($path);
            }
        }
        $db->transaction(function () use ($db, $id) {
            foreach ($this->tablesWithColumn('vendor_id') as $table) {
                $db->query('DELETE FROM ' . $db->ident($table) . ' WHERE vendor_id = ?', [$id]);
            }
            $db->query('UPDATE vendors SET invited_by = 0 WHERE invited_by = ?', [$id]);
            $db->delete('vendors', ['id' => $id]);
        });
        $catalog->flush();
        Activity::log('vendor.deleted', 'vendor', $id, ['reason' => $reason, 'name' => $v['name'], 'legal_name' => $v['legal_name'], 'tax_number' => $v['tax_number'], 'by' => $userId]);
        return ['error' => null, 'mode' => 'delete'];
    }

    /** @return list<string> bu sütunu taşıyan tablolar (satıcı tamamen silinirken) */
    private function tablesWithColumn(string $column): array
    {
        $db = $this->app->db();
        if ($db->driver() === 'sqlite') {
            $out = [];
            foreach ($db->all("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'") as $t) {
                foreach ($db->all('PRAGMA table_info(' . $db->ident((string) $t['name']) . ')') as $c) {
                    if ($c['name'] === $column) {
                        $out[] = (string) $t['name'];
                    }
                }
            }
            return $out;
        }
        return array_map(fn($r) => (string) $r['t'], $db->all('SELECT TABLE_NAME AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = ?', [$column]));
    }

    /** @param array<string, mixed> $f */
    public function storeDocument(int $vendorId, string $kind, array $f): ?int
    {
        if (!isset(self::DOCUMENTS[$kind]) || !($stored = $this->storePrivate($f, 'vendor-docs'))) {
            return null;
        }
        $db = $this->app->db();
        return $db->insert('vendor_documents', ['vendor_id' => $vendorId, 'kind' => $kind, 'original_name' => mb_substr(basename((string) ($f['name'] ?? 'belge')), 0, 190),
            'path' => $stored['path'], 'mime' => $stored['mime'], 'size' => $stored['size'], 'created_at' => $db->now()]);
    }

    /**
     * PDF/JPG/PNG dosyasını web'den erişilemeyen klasöre rastgele adla kaydet.
     * @param array<string, mixed> $f @return array{path: string, mime: string, size: int}|null
     */
    public function storePrivate(array $f, string $folder): ?array
    {
        if ($this->checkDocument($f) !== null) {
            return null;
        }
        $tmp = (string) $f['tmp_name'];
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $dir = $this->privateRoot() . '/' . $folder . '/' . date('Y/m');
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return null;
        }
        $name = bin2hex(random_bytes(16)) . '.' . self::DOC_MIMES[$mime];
        $ok = is_uploaded_file($tmp) ? move_uploaded_file($tmp, $dir . '/' . $name) : copy($tmp, $dir . '/' . $name);
        return $ok ? ['path' => date('Y/m') . '/' . $name, 'mime' => $mime, 'size' => (int) filesize($dir . '/' . $name)] : null;
    }

    /** Gizli klasördeki dosyanın tam yolu (yalnızca panelden indirme için). */
    public function privatePath(string $folder, string $rel): ?string
    {
        if (!preg_match('~^\d{4}/\d{2}/[a-f0-9]{32}\.(pdf|jpg|png)$~', $rel) || !preg_match('/^[a-z-]+$/', $folder)) {
            return null;
        }
        $p = $this->privateRoot() . '/' . $folder . '/' . $rel;
        return is_file($p) ? $p : null;
    }

    private function privateRoot(): string
    {
        return (string) ($this->app->config->get('paths.private') ?: $this->app->path('storage/private'));
    }

    /** @param array<string, mixed> $f yüklenen dosya geçerli mi (PDF/JPG/PNG, en fazla 5 MB); hata metni ya da null */
    public function fileError(array $f): ?string
    {
        return $this->checkDocument($f);
    }

    public function docDir(): string
    {
        return $this->privateRoot() . '/vendor-docs';
    }

    /** Belgenin tam yolu (yalnızca yönetim panelinden indirme için). */
    public function documentPath(array $doc): ?string
    {
        return $this->privatePath('vendor-docs', (string) $doc['path']);
    }

    /* ------------------------------------------------------------ durum */

    public function approve(int $id, int $userId): ?string
    {
        $v = $this->find($id);
        if (!$v || $v['is_platform']) {
            return 'Satıcı bulunamadı.';
        }
        if ($v['status'] === 'approved') {
            return null;
        }
        if ($v['status'] === 'banned') {
            return 'Kalıcı kapatılan mağaza yeniden açılamaz.';
        }
        $db = $this->app->db();
        $db->update('vendors', ['status' => 'approved', 'status_reason' => '', 'approved_at' => $v['approved_at'] ?: $db->now(), 'approved_by' => $userId, 'updated_at' => $db->now()], ['id' => $id]);
        if ($v['status'] === 'suspended') {
            $this->resumeProducts($id);
        }
        Activity::log('vendor.approved', 'vendor', $id);
        $this->app->container->get('vendor.compliance')->record($id, 'vendor', 'approved', $v['status'] === 'suspended' ? 'Askı kaldırıldı' : '', 0, '', $userId);
        $this->app->events()->dispatch('vendor.approved', ['id' => $id]);
        $this->app->container->get('vendor.mail')->send((string) $v['email'], $v['status'] === 'suspended' ? 'Mağazanız yeniden açıldı' : 'Satıcı başvurunuz onaylandı', 'approved',
            ['v' => $this->find($id), 'reopened' => $v['status'] === 'suspended']);
        return null;
    }

    public function reject(int $id, string $reason, int $userId): ?string
    {
        $v = $this->find($id);
        if (!$v || $v['is_platform']) {
            return 'Satıcı bulunamadı.';
        }
        if (trim($reason) === '') {
            return 'Ret sebebini yazın; satıcıya gönderilir.';
        }
        if ($v['status'] !== 'pending') {
            return 'Yalnızca onay bekleyen başvurular reddedilebilir. Açık mağazayı askıya alın.';
        }
        $db = $this->app->db();
        $db->update('vendors', ['status' => 'rejected', 'status_reason' => mb_substr(trim($reason), 0, 2000), 'updated_at' => $db->now()], ['id' => $id]);
        Activity::log('vendor.rejected', 'vendor', $id, ['reason' => $reason]);
        $this->app->container->get('vendor.compliance')->record($id, 'vendor', 'rejected', $reason, 0, '', $userId);
        $this->app->container->get('vendor.mail')->send((string) $v['email'], 'Satıcı başvurunuz hakkında', 'rejected', ['v' => $this->find($id)]);
        return null;
    }

    /** Mağazayı askıya al: ürünleri vitrinden kalkar (geri açılınca yalnızca bu yüzden kapananlar döner). */
    public function suspend(int $id, string $reason, int $userId): ?string
    {
        $v = $this->find($id);
        if (!$v || $v['is_platform']) {
            return 'Satıcı bulunamadı.';
        }
        if ($v['status'] !== 'approved') {
            return 'Yalnızca açık mağazalar askıya alınabilir.';
        }
        if (trim($reason) === '') {
            return 'Askı sebebini yazın; satıcıya gönderilir.';
        }
        $db = $this->app->db();
        $db->update('vendors', ['status' => 'suspended', 'status_reason' => mb_substr(trim($reason), 0, 2000), 'updated_at' => $db->now()], ['id' => $id]);
        $db->query('UPDATE products SET vendor_paused = 1, active = 0, updated_at = ? WHERE vendor_id = ? AND active = 1', [$db->now(), $id]);
        $this->app->container->get('catalog')->flush();
        Activity::log('vendor.suspended', 'vendor', $id, ['reason' => $reason]);
        $this->app->container->get('vendor.compliance')->record($id, 'vendor', 'suspended', $reason, 0, '', $userId);
        $this->app->container->get('vendor.mail')->send((string) $v['email'], 'Mağazanız askıya alındı', 'suspended', ['v' => $this->find($id)]);
        return null;
    }

    private function resumeProducts(int $id): void
    {
        $db = $this->app->db();
        $db->query("UPDATE products SET active = 1, vendor_paused = 0, updated_at = ? WHERE vendor_id = ? AND vendor_paused = 1 AND approval_status = 'approved'", [$db->now(), $id]);
        $db->query('UPDATE products SET vendor_paused = 0 WHERE vendor_id = ?', [$id]);
        $this->app->container->get('catalog')->flush();
    }

    /** Mağaza bilgileri (satıcı panelinden). IBAN ve vergi bilgisi buradan değişmez. @param array<string, mixed> $in */
    /** Başarılı satıcı: puanı ve teslim edilen paket sayısı ayardaki sınırı geçen mağaza. */
    public static function isTopSeller(array $v): bool
    {
        if (!empty($v['is_platform']) || $v['score'] === null) {
            return false;
        }
        $min = (float) (parse_number(setting('vendor.top_score', '9')) ?? 9);
        $orders = max(0, (int) (setting('vendor.top_min_orders', '20') ?: 20));
        return (float) $v['score'] >= $min && (int) app()->db()->value("SELECT COUNT(*) FROM vendor_orders WHERE vendor_id = ? AND status = 'delivered'", [$v['id']]) >= $orders;
    }

    /** @return list<int> başarılı satıcıların numaraları (filtre için) */
    public function topSellerIds(): array
    {
        $min = (float) (parse_number(setting('vendor.top_score', '9')) ?? 9);
        $orders = max(0, (int) (setting('vendor.top_min_orders', '20') ?: 20));
        return array_map('intval', array_column($this->app->db()->all("SELECT v.id FROM vendors v WHERE v.is_platform = 0 AND v.status = 'approved' AND v.score >= ?
            AND (SELECT COUNT(*) FROM vendor_orders vo WHERE vo.vendor_id = v.id AND vo.status = 'delivered') >= ?", [$min, $orders]), 'id'));
    }

    /**
     * Satıcı rozetleri: Resmi mağaza (ürünün markasının sahibi), Yetkili satıcı (marka yetki belgesi onaylı), Başarılı satıcı.
     * @return list<array{label: string, hint: string}>
     */
    public function badges(array $v, int $brandId = 0): array
    {
        $out = [];
        if ($brandId > 0 && empty($v['is_platform'])) {
            $role = (string) $this->app->db()->value("SELECT role FROM brand_authorizations WHERE vendor_id = ? AND brand_id = ? AND status = 'approved'
                AND (expires_at IS NULL OR expires_at >= ?) ORDER BY role = 'owner' DESC LIMIT 1", [$v['id'], $brandId, date('Y-m-d')]);
            if ($role === 'owner') {
                $out[] = ['label' => 'Resmi mağaza', 'hint' => 'Bu markanın sahibi; Rafımda belgeyle doğruladı'];
            } elseif ($role === 'authorized') {
                $out[] = ['label' => 'Yetkili satıcı', 'hint' => 'Marka yetki belgesi Rafımda tarafından onaylandı'];
            }
        }
        if (self::isTopSeller($v)) {
            $out[] = ['label' => 'Başarılı satıcı', 'hint' => 'Yüksek satıcı puanı ve çok sayıda teslim edilmiş sipariş'];
        }
        return $out;
    }

    /** İade (teslim alma) adresi: satıcı ayrı adres girdiyse o, yoksa şirket adresi. @return array{name: string, phone: string, address: string, district: string, city: string} */
    public static function returnAddress(array $v): array
    {
        if (trim((string) ($v['return_address'] ?? '')) !== '') {
            return ['name' => (string) (($v['return_name'] ?? '') ?: $v['legal_name']), 'phone' => (string) (($v['return_phone'] ?? '') ?: $v['phone']),
                'address' => (string) $v['return_address'], 'district' => (string) ($v['return_district'] ?? ''), 'city' => (string) ($v['return_city'] ?? '')];
        }
        return ['name' => (string) $v['legal_name'], 'phone' => (string) $v['phone'], 'address' => (string) $v['address'], 'district' => (string) $v['district'], 'city' => (string) $v['city']];
    }

    public function updateStore(int $id, array $in): void
    {
        $db = $this->app->db();
        $row = ['updated_at' => $db->now()];
        if (isset($in['about'])) {
            $row['about'] = mb_substr(trim(strip_tags((string) $in['about'])), 0, 2000);
        }
        foreach (['phone' => 30, 'city' => 60, 'district' => 80, 'address' => 1000, 'ship_note' => 255, 'return_name' => 160, 'return_phone' => 30,
            'return_city' => 60, 'return_district' => 80, 'return_address' => 1000] as $k => $max) {
            if (isset($in[$k])) {
                $row[$k] = mb_substr(trim((string) $in[$k]), 0, $max);
            }
        }
        if (isset($in['free_shipping_limit'])) {
            $row['free_shipping_limit'] = max(0.0, (float) $in['free_shipping_limit']);
        }
        if (isset($in['ship_days'])) {
            $row['ship_days'] = max(1, min(30, (int) $in['ship_days']));
        }
        if (isset($in['logo_id'])) {
            $row['logo_id'] = (int) $in['logo_id'];
        }
        $db->update('vendors', $row, ['id' => $id]);
    }

    /**
     * Tatil modu: $until (Y-m-d) bugün ya da sonrasıysa mağazanın satıştaki ürünleri o güne kadar satıştan kaldırılır; boşsa ya da geçmişse
     * tatil biter ve tatil yüzünden kapanan ürünler satışa döner. @return string|null hata
     */
    public function setVacation(int $id, string $until, string $note = ''): ?string
    {
        $db = $this->app->db();
        $until = trim($until);
        if ($until !== '') {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $until);
            if (!$d || $d->format('Y-m-d') !== $until) {
                return 'Tatil bitiş tarihini seçin.';
            }
            if ($d < new \DateTimeImmutable('today')) {
                $until = '';
            } elseif ($d > new \DateTimeImmutable('+60 days')) {
                return 'Tatil en fazla 60 gün olabilir.';
            }
        }
        $db->transaction(function () use ($db, $id, $until, $note) {
            if ($until !== '') {
                $db->update('vendors', ['vacation_until' => $until, 'vacation_note' => mb_substr(trim($note), 0, 255), 'updated_at' => $db->now()], ['id' => $id]);
                $db->query('UPDATE products SET active = 0, vacation_hidden = 1, updated_at = ? WHERE vendor_id = ? AND active = 1', [$db->now(), $id]);
            } else {
                $db->update('vendors', ['vacation_until' => null, 'vacation_note' => '', 'updated_at' => $db->now()], ['id' => $id]);
                $v = $db->first('SELECT status FROM vendors WHERE id = ?', [$id]);
                if (($v['status'] ?? '') === 'approved') {
                    $db->query("UPDATE products SET active = 1, updated_at = ? WHERE vendor_id = ? AND vacation_hidden = 1 AND vendor_archived = 0 AND vendor_paused = 0
                        AND approved_at IS NOT NULL AND approval_status != 'rejected'", [$db->now(), $id]);
                }
                $db->query('UPDATE products SET vacation_hidden = 0 WHERE vendor_id = ? AND vacation_hidden = 1', [$id]);
            }
        });
        $this->app->container->get('catalog')->flush();
        return null;
    }

    /** Süresi geçen tatilleri bitirir (zamanlanmış görev). @return int biten tatil sayısı */
    public function endExpiredVacations(): int
    {
        $ids = array_map('intval', array_column($this->app->db()->all('SELECT id FROM vendors WHERE vacation_until IS NOT NULL AND vacation_until < ?', [date('Y-m-d')]), 'id'));
        foreach ($ids as $id) {
            $this->setVacation($id, '');
        }
        return count($ids);
    }

    /** @return array<string, int> durum => adet */
    public function counts(): array
    {
        $out = array_fill_keys(array_keys(self::STATUSES), 0);
        foreach ($this->app->db()->all('SELECT status, COUNT(*) AS n FROM vendors WHERE is_platform = 0 GROUP BY status') as $r) {
            $out[$r['status']] = (int) $r['n'];
        }
        return $out;
    }
}
