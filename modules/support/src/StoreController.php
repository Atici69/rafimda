<?php
declare(strict_types=1);

namespace Sp\Modules\Support;

use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Storefront\StoreController as Base;

/** Müşteri destek talebi: form, gizli bağlantıyla takip ve yanıt, üye için talep listesi. */
final class StoreController extends Base
{
    private function support(): Support
    {
        return $this->app->container->get('support');
    }

    /** @return list<array<string, mixed>> çoklu dosya alanını (files[]) dosya listesine çevirir */
    public static function files(Request $r, string $key = 'files'): array
    {
        $f = $r->files[$key] ?? [];
        if (isset($f['name']) && is_array($f['name'])) {
            $out = [];
            foreach (array_keys($f['name']) as $i) {
                $out[] = ['name' => $f['name'][$i], 'type' => $f['type'][$i] ?? '', 'tmp_name' => $f['tmp_name'][$i] ?? '', 'error' => $f['error'][$i] ?? UPLOAD_ERR_NO_FILE, 'size' => $f['size'][$i] ?? 0];
            }
            return $out;
        }
        return isset($f['tmp_name']) ? [$f] : [];
    }

    public function form(Request $r): Response
    {
        $c = $this->app->container->get('customers')->current();
        $order = null;
        if (($tok = $r->str('siparis')) !== '') {
            $order = $this->app->db()->first('SELECT id, number, track_token, email, customer_name FROM orders WHERE track_token = ?', [$tok]);
        }
        return $this->view('support::store/form', ['title' => 'Yardım ve destek', 'canonical' => url('/destek'), 'customer' => $c, 'order' => $order,
            'categories' => Support::CUSTOMER_CATEGORIES, 'old' => [], 'error' => '']);
    }

    public function submit(Request $r): Response
    {
        if (trim($r->str('website')) !== '') {   // bot tuzağı
            return $this->redirect('/destek', 'Talebiniz alındı.');
        }
        $c = $this->app->container->get('customers')->current();
        $orderId = 0;
        if (($tok = $r->str('order_token')) !== '') {
            $orderId = (int) $this->app->db()->value('SELECT id FROM orders WHERE track_token = ?', [$tok]);
        } elseif (($no = trim($r->str('order_number'))) !== '') {
            // sipariş numarası yalnızca e-posta adresi eşleşirse bağlanır
            $orderId = (int) $this->app->db()->value('SELECT id FROM orders WHERE number = ? AND LOWER(email) = ?', [$no, mb_strtolower(trim($c['email'] ?? $r->str('email')))]);
        }
        [$t, $err] = $this->support()->open(['kind' => 'customer', 'name' => $c ? trim($c['first_name'] . ' ' . $c['last_name']) : $r->str('name'),
            'email' => (string) ($c['email'] ?? $r->str('email')), 'category' => $r->str('category'), 'subject' => $r->str('subject'), 'body' => $r->str('body'),
            'customer_id' => (int) ($c['id'] ?? 0), 'order_id' => $orderId], self::files($r));
        if ($err) {
            return $this->view('support::store/form', ['title' => 'Yardım ve destek', 'canonical' => url('/destek'), 'customer' => $c, 'order' => null,
                'categories' => Support::CUSTOMER_CATEGORIES, 'old' => $r->post, 'error' => $err], 422);
        }
        return $this->redirect('/destek/' . $t['number'] . '/' . $t['token'], 'Talebiniz alındı. Takip bağlantısı e-posta adresinize gönderildi.');
    }

    private function ticket(Request $r): array
    {
        $t = $this->support()->findByToken($r->param('number'), $r->param('token'));
        if (!$t) {
            throw new HttpException(404);
        }
        return $t;
    }

    public function show(Request $r): Response
    {
        $t = $this->ticket($r);
        return $this->view('support::store/ticket', ['title' => 'Destek talebi ' . $t['number'], 'canonical' => url('/destek'), 't' => $t,
            'messages' => $this->support()->messages((int) $t['id']), 'base' => '/destek/' . $t['number'] . '/' . $t['token'], 'noindex' => true]);
    }

    public function reply(Request $r): Response
    {
        $t = $this->ticket($r);
        $base = '/destek/' . $t['number'] . '/' . $t['token'];
        $err = $this->support()->replyAsOwner($t, $r->str('body'), self::files($r));
        return $this->redirect($base, $err ?? 'Mesajınız eklendi.', $err ? 'error' : 'success');
    }

    public function attachment(Request $r): Response
    {
        $t = $this->ticket($r);
        return self::download($this->support()->attachmentPath((int) $t['id'], (int) $r->param('m'), (int) $r->param('n')), false);
    }

    public static function download(?array $a, bool $staff): Response
    {
        if (!$a || ($a['internal'] && !$staff)) {
            throw new HttpException(404);
        }
        return new Response((string) file_get_contents($a['path']), 200, ['Content-Type' => $a['mime'], 'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => ($a['mime'] === 'application/pdf' ? 'attachment' : 'inline') . '; filename="' . preg_replace('/[^\w.\-]+/u', '_', $a['name']) . '"',
            'Cache-Control' => 'private, no-store']);
    }

    /** Üye müşterinin talepleri. */
    public function mine(Request $r): Response
    {
        $c = $this->app->container->get('customers')->current();
        if (!$c) {
            return $this->redirect('/hesabim/giris?next=' . rawurlencode('/hesabim/destek'));
        }
        $rows = $this->app->db()->all("SELECT * FROM support_tickets WHERE kind = 'customer' AND (customer_id = ? OR LOWER(email) = ?) ORDER BY id DESC LIMIT 100",
            [(int) $c['id'], mb_strtolower((string) $c['email'])]);
        return $this->view('support::store/mine', ['title' => 'Destek taleplerim', 'canonical' => url('/hesabim/destek'), 'rows' => $rows, 'noindex' => true]);
    }
}
