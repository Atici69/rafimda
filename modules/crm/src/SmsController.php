<?php
declare(strict_types=1);

namespace Sp\Modules\Crm;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\Crm\Sms\Sms;
use Sp\Modules\System\AdminController as BaseAdmin;

/** Yönetim: SMS firmaları (bilgiler, açık/kapalı, deneme sırası, deneme SMS'i, son gönderimler). */
final class SmsController extends BaseAdmin
{
    private function sms(): Sms
    {
        return $this->app->container->get('sms');
    }

    public function index(Request $r): Response
    {
        $sms = $this->sms();
        $rows = [];
        foreach ($sms->order() as $p) {
            $rows[$p] = $sms->credentials($p) + ['configured' => $sms->configured($p)];
        }
        return $this->page('crm::admin/sms', 'SMS firmaları', ['rows' => $rows, 'log' => $this->app->db()->all('SELECT * FROM sms_log ORDER BY id DESC LIMIT 30'),
            'optout' => setting('sms.optout_text', 'Ret icin RET yazip gonderin')]);
    }

    public function save(Request $r): Response
    {
        $st = $this->app->settings();
        $order = [];
        foreach (Sms::PROVIDERS as $p => $label) {
            $in = (array) ($r->post[$p] ?? []);
            foreach (['username', 'sender'] as $k) {
                $st->set("sms.$p.$k", mb_substr(trim((string) ($in[$k] ?? '')), 0, 80));
            }
            if (trim((string) ($in['password'] ?? '')) !== '') {
                $st->setSecret("sms.$p.password", trim((string) $in['password']));
            }
            if (!empty($in['clear'])) {
                $st->setSecret("sms.$p.password", '');
            }
            $st->set("sms.$p.active", !empty($in['active']) ? '1' : '0');
            $order[$p] = (int) ($in['sort'] ?? 99);
        }
        asort($order);
        $st->set('sms.order', implode(',', array_keys($order)));
        $st->set('sms.optout_text', mb_substr(trim($r->str('optout_text')), 0, 60));
        Activity::log('sms.settings', 'settings');
        $missing = array_filter(array_keys(Sms::PROVIDERS), fn($p) => setting("sms.$p.active") === '1' && !$this->sms()->configured($p));
        return $this->redirect('/yonetim/sms-firmalari', $missing ? 'Kaydedildi. Açık işaretlenen ama bilgisi eksik firma gönderimde atlanır: ' . implode(', ', array_map(fn($p) => Sms::PROVIDERS[$p], $missing)) : 'SMS ayarları kaydedildi.');
    }

    public function test(Request $r): Response
    {
        $p = $r->str('provider');
        if (!isset(Sms::PROVIDERS[$p])) {
            return $this->redirect('/yonetim/sms-firmalari', 'Firma seçin.', 'error');
        }
        $res = $this->sms()->sendWith($p, $r->str('phone'), setting('site.name', 'Rafımda') . ' deneme SMS\'i. Bu mesaj geldiyse ' . Sms::PROVIDERS[$p] . ' bağlantısı çalışıyor.', false, 'test');
        return $this->redirect('/yonetim/sms-firmalari', $res['ok'] ? Sms::PROVIDERS[$p] . ' ile deneme SMS\'i gönderildi. Telefonunuza geldiğini kontrol edin.' : $res['error'], $res['ok'] ? 'success' : 'error');
    }
}
