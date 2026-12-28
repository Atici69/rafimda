<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\App;
use Sp\Core\Http\Client;
use Sp\Modules\Crm\Sms\Sms;

/** Beş SMS firması: istek biçimi, başarı ve hata yanıtları, sırayla deneme, satıcı giriş kodu. */
final class SmsTest extends TestCase
{
    /** @var list<array{method: string, url: string, headers: array, body: string}> */
    private array $calls = [];

    private function app(callable $responder): App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'crm']);
        $this->calls = [];
        $app->container->instance('http', new Client(function ($m, $url, $h, $body) use ($responder) {
            $this->calls[] = ['method' => $m, 'url' => $url, 'headers' => $h, 'body' => $body];
            return $responder($url, $body);
        }));
        return $app;
    }

    private function configure(App $app, string $p, bool $active = true): void
    {
        $s = $app->settings();
        $s->set("sms.$p.username", 'kullanici');
        $s->setSecret("sms.$p.password", 'gizli');
        $s->set("sms.$p.sender", 'RAFIMDA');
        $s->set("sms.$p.active", $active ? '1' : '0');
    }

    public function testNormalize(): void
    {
        $this->assertSame('905321112233', Sms::normalize('0532 111 22 33'));
        $this->assertSame('905321112233', Sms::normalize('+90 532 111 22 33'));
        $this->assertSame('905321112233', Sms::normalize('5321112233'));
        $this->assertSame('', Sms::normalize('0212 111 22 33'));
        $this->assertSame('', Sms::normalize('12345'));
    }

    public function testEachProviderRequestAndSuccess(): void
    {
        $ok = [
            'netgsm' => '{"code":"00","jobid":"J1"}',
            'iletimerkezi' => '{"response":{"status":{"code":200,"message":"İşlem başarılı"},"order":{"id":"312"}}}',
            'mutlucell' => '$123456#1.0',
            'jetsms' => "Status=0\r\nMessageIDs=987",
            'verimor' => '55501',
        ];
        $app = $this->app(function (string $url) use ($ok) {
            foreach (['netgsm' => 'netgsm', 'iletimerkezi' => 'iletimerkezi', 'mutlucell' => 'mutlucell', 'jetsms' => 'jetsms', 'verimor' => 'verimor'] as $p => $host) {
                if (str_contains($url, $host)) {
                    return ['status' => 200, 'body' => $ok[$p]];
                }
            }
            return ['status' => 404, 'body' => ''];
        });
        $sms = $app->container->get('sms');
        foreach (array_keys(Sms::PROVIDERS) as $p) {
            $this->configure($app, $p);
            $r = $sms->sendWith($p, '0532 111 22 33', 'Kod: 123456');
            $this->assertTrue($r['ok'], $p . ' başarılı olmalı: ' . $r['error']);
        }
        [$n, $i, $m, $j, $v] = $this->calls;
        $this->assertSame('https://api.netgsm.com.tr/sms/rest/v2/send', $n['url']);
        $this->assertSame('Basic ' . base64_encode('kullanici:gizli'), $n['headers']['Authorization']);
        $nb = json_decode($n['body'], true);
        $this->assertSame(['msg' => 'Kod: 123456', 'no' => '5321112233'], $nb['messages'][0]);
        $this->assertSame('0', $nb['iysfilter'], 'bilgilendirme iletisi');
        $ib = json_decode($i['body'], true)['request'];
        $this->assertSame(['key' => 'kullanici', 'hash' => 'gizli'], $ib['authentication']);
        $this->assertSame(['905321112233'], $ib['order']['message']['receipents']['number']);
        $this->assertSame('0', $ib['order']['iys']);
        $this->assertContains('<smspack ka="kullanici" pwd="gizli" org="RAFIMDA" charset="default">', $m['body']);
        $this->assertContains('<nums>5321112233</nums>', $m['body']);
        parse_str($j['body'], $jb);
        $this->assertSame(['Username' => 'kullanici', 'Password' => 'gizli', 'TransmissionID' => 'RAFIMDA', 'Msisdns' => '5321112233', 'Messages' => 'Kod: 123456'], $jb);
        $vb = json_decode($v['body'], true);
        $this->assertSame('RAFIMDA', $vb['source_addr']);
        $this->assertSame('905321112233', $vb['messages'][0]['dest']);
        $this->assertSame(5, (int) $app->db()->value('SELECT COUNT(*) FROM sms_log WHERE ok = 1'));
        $this->assertSame('****2233', $app->db()->value('SELECT phone FROM sms_log LIMIT 1'), 'numaranın yalnız son dört hanesi kaydedilir');
    }

    public function testErrorsAndFallbackOrder(): void
    {
        $app = $this->app(function (string $url) {
            if (str_contains($url, 'netgsm')) {
                return ['status' => 406, 'body' => '{"code":"30"}'];
            }
            if (str_contains($url, 'mutlucell')) {
                return ['status' => 200, 'body' => '22'];
            }
            return ['status' => 200, 'body' => '777'];   // verimor
        });
        $sms = $app->container->get('sms');
        foreach (['netgsm', 'mutlucell', 'verimor'] as $p) {
            $this->configure($app, $p);
        }
        $this->configure($app, 'jetsms', false);
        $app->settings()->set('sms.order', 'netgsm,jetsms,mutlucell,verimor');
        $this->assertSame(['netgsm', 'mutlucell', 'verimor'], $sms->active(), 'kapalı firma atlanır');
        $e = $sms->sendWith('netgsm', '05321112233', 'x');
        $this->assertContains('kod 30', $e['error']);
        $this->assertContains('şifre', $e['error']);
        $this->assertContains('kredi yetersiz', $sms->sendWith('mutlucell', '05321112233', 'x')['error']);
        $this->calls = [];
        $r = $sms->send('05321112233', 'Merhaba');
        $this->assertTrue($r['ok']);
        $this->assertSame('verimor', $r['provider'], 'ilk ikisi gönderemeyince sıradaki');
        $this->assertSame(3, count($this->calls));
        $this->assertFalse($sms->send('0212 000 00 00', 'x')['ok']);
    }

    public function testCommercialFlagsAndCampaignReady(): void
    {
        $app = $this->app(fn() => ['status' => 200, 'body' => '{"response":{"status":{"code":200}}}']);
        $this->assertFalse($app->container->get('crm.campaigns')->smsReady());
        $this->configure($app, 'iletimerkezi');
        $this->assertTrue($app->container->get('crm.campaigns')->smsReady());
        $this->assertTrue($app->events()->filter('crm.sms_send', null, ['provider' => '', 'phone' => '05321112233', 'text' => 'Kampanya']));
        $order = json_decode($this->calls[0]['body'], true)['request']['order'];
        $this->assertSame('1', $order['iys']);
        $this->assertSame('BIREYSEL', $order['iysList']);
        $this->assertSame('campaign', $app->db()->value('SELECT kind FROM sms_log'));
    }

    public function testOldSettingsMoveAndAdminPage(): void
    {
        $app = $this->app(fn() => ['status' => 200, 'body' => '{"code":"00","jobid":"1"}']);
        $s = $app->settings();
        $s->set('sms.provider', 'netgsm');
        $s->set('sms.username', '8501112233');
        $s->setSecret('sms.password', 'eski');
        $s->set('sms.sender', 'ESKI');
        $s->set('sms.active', '1');
        \Sp\Modules\Crm\Module::moveOldSmsSettings($app);
        $this->assertSame('8501112233', setting('sms.netgsm.username'));
        $this->assertSame('eski', $s->secret('sms.netgsm.password'));
        $this->assertSame(['netgsm'], $app->container->get('sms')->active());

        $this->loginAsAdmin();
        $page = $this->request('GET', '/yonetim/sms-firmalari');
        $this->assertSame(200, $page->status);
        foreach (Sms::PROVIDERS as $label) {
            $this->assertContains($label, $page->body);
        }
        $this->assertFalse(str_contains($page->body, 'eski'), 'şifre sayfada görünmez');
        $this->request('POST', '/yonetim/sms-firmalari', ['verimor' => ['username' => '908501', 'password' => 'v-sifre', 'sender' => 'RAF', 'active' => '1', 'sort' => '1'],
            'netgsm' => ['username' => '8501112233', 'sender' => 'ESKI', 'active' => '1', 'sort' => '2'], 'optout_text' => 'Ret icin RET']);
        $this->assertSame('eski', $s->secret('sms.netgsm.password'), 'boş şifre alanı kayıtlı şifreyi silmez');
        $this->assertSame(['verimor', 'netgsm'], $app->container->get('sms')->active());
        $t = $this->request('POST', '/yonetim/sms-firmalari/deneme', ['provider' => 'netgsm', 'phone' => '05321112233']);
        $this->assertSame(302, $t->status);
        $this->assertSame('test', $app->db()->value('SELECT kind FROM sms_log ORDER BY id DESC LIMIT 1'));
    }

    public function testVendorLoginCodeGoesBySms(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'shipping', 'crm', 'vendor']);
        $calls = [];
        $app->container->instance('http', new Client(function ($m, $url, $h, $body) use (&$calls) {
            $calls[] = $body;
            return ['status' => 200, 'body' => '{"code":"00","jobid":"9"}'];
        }));
        $this->configure($app, 'netgsm');
        $pdf = function () {
            $p = sys_get_temp_dir() . '/sm-' . bin2hex(random_bytes(4)) . '.pdf';
            file_put_contents($p, "%PDF-1.4\n%%EOF\n");
            return ['name' => 'b.pdf', 'type' => 'application/pdf', 'tmp_name' => $p, 'error' => UPLOAD_ERR_OK, 'size' => filesize($p)];
        };
        $vendors = $app->container->get('vendors');
        $id = $vendors->apply(['name' => 'SMS Mağaza', 'type' => 'company', 'legal_name' => 'SMS Ticaret Ltd. Şti.', 'tax_office' => 'Kadıköy', 'tax_number' => '1234567890',
            'contact_name' => 'Ali Veli', 'email' => 'sms@satici.test', 'phone' => '0532 111 22 33', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Deneme Mah. 1',
            'iban' => 'TR330006100519786457841326', 'iban_holder' => 'SMS Ticaret Ltd. Şti.', 'password' => 'satici-sifre-123'], ['tax_plate' => $pdf(), 'signature' => $pdf()], '127.0.0.1');
        $vendors->approve($id, 1);
        $mails = count($app->mailer()->sent);
        $this->request('POST', '/satici-paneli/giris', ['email' => 'sms@satici.test', 'password' => 'satici-sifre-123']);
        $this->assertSame(1, count($calls));
        $msg = json_decode($calls[0], true)['messages'][0];
        $this->assertSame('5321112233', $msg['no']);
        $this->assertSame(1, preg_match('/kodunuz: (\d{6})/', $msg['msg'], $m));
        $this->assertSame($mails, count($app->mailer()->sent), 'SMS gidince e-posta gitmez');
        $this->request('POST', '/satici-paneli/dogrulama', ['code' => $m[1]]);
        $this->assertSame(200, $this->request('GET', '/satici-paneli')->status);
        $this->assertSame('otp', $app->db()->value('SELECT kind FROM sms_log'));
    }
}
