<?php
declare(strict_types=1);

namespace Sp\Modules\Crm\Sms;

use Sp\Core\Http\Client;

/**
 * Firmaların gönderim istekleri. Biçimler firmaların yayımladığı belgelere göre:
 * - İleti Merkezi: POST https://api.iletimerkezi.com/v1/send-sms/json (key, hash, sender, iys, receipents) — resmî belge
 * - Verimor: POST https://sms.verimor.com.tr/v2/send.json (username, password, source_addr, messages[msg, dest]) — resmî belge
 * - Mutlucell: POST https://smsgw.mutlucell.com/smsgw-ws/sndblkex, XML <smspack ka pwd org> — firmanın örnek kodu; başarıda "$" ile başlar
 * - Netgsm: POST https://api.netgsm.com.tr/sms/rest/v2/send, Basic yetki, JSON (msgheader, messages[msg, no]) — başarıda code "00"
 * - JetSMS: POST https://service.jetsms.com.tr/SMS-Web/HttpSmsSend (Username, Password, TransmissionID, Msisdns, Messages) — başarıda Status=0
 * Canlıya almadan önce SMS firmaları ekranındaki "Deneme SMS'i gönder" ile her firma kendi bilgileriyle denenmelidir.
 */
final class Gateway
{
    /** Hata kodlarının anlamları (firma belgelerinden). */
    private const NETGSM = ['20' => 'mesaj metni hatalı ya da çok uzun', '30' => 'kullanıcı adı, şifre ya da API izni hatalı', '40' => 'gönderici başlığı tanımlı değil',
        '50' => 'hesap İYS kontrollü gönderime kapalı', '51' => 'İYS marka bilgisi yok', '70' => 'eksik ya da hatalı parametre', '80' => 'gönderim sınırı aşıldı', '85' => 'aynı numaraya çok sık gönderim'];
    private const MUTLUCELL = ['20' => 'istek biçimi hatalı', '21' => 'gönderici başlığı hesaba tanımlı değil', '22' => 'kredi yetersiz', '23' => 'kullanıcı adı ya da şifre hatalı',
        '24' => 'hesapta başka işlem sürüyor', '25' => '1-2 dakika sonra yeniden deneyin', '30' => 'hesap etkin değil'];

    public function __construct(private Client $http)
    {
    }

    /**
     * @param array{username: string, password: string, sender: string} $c
     * @return array{0: bool, 1: string} [başarılı mı, gönderim no ya da hata]
     */
    public function send(string $provider, array $c, string $to905, string $text, bool $commercial): array
    {
        return match ($provider) {
            'netgsm' => $this->netgsm($c, $to905, $text, $commercial),
            'iletimerkezi' => $this->iletimerkezi($c, $to905, $text, $commercial),
            'mutlucell' => $this->mutlucell($c, $to905, $text),
            'jetsms' => $this->jetsms($c, $to905, $text),
            'verimor' => $this->verimor($c, $to905, $text, $commercial),
            default => [false, 'Bilinmeyen firma'],
        };
    }

    private static function fail(array $r): string
    {
        return $r['error'] !== '' ? $r['error'] : 'HTTP ' . $r['status'] . ' ' . mb_substr(trim(strip_tags($r['body'])), 0, 120);
    }

    private function netgsm(array $c, string $to, string $text, bool $commercial): array
    {
        $r = $this->http->postJson('https://api.netgsm.com.tr/sms/rest/v2/send', [
            'msgheader' => $c['sender'], 'encoding' => 'TR', 'iysfilter' => $commercial ? '11' : '0',
            'messages' => [['msg' => $text, 'no' => substr($to, 2)]],
        ], ['Authorization' => 'Basic ' . base64_encode($c['username'] . ':' . $c['password'])]);
        $code = (string) ($r['json']['code'] ?? '');
        if ($code === '00') {
            return [true, (string) ($r['json']['jobid'] ?? '')];
        }
        return [false, $code !== '' ? 'kod ' . $code . (isset(self::NETGSM[$code]) ? ' (' . self::NETGSM[$code] . ')' : '') : self::fail($r)];
    }

    private function iletimerkezi(array $c, string $to, string $text, bool $commercial): array
    {
        $order = ['sender' => $c['sender'], 'iys' => $commercial ? '1' : '0', 'message' => ['text' => $text, 'receipents' => ['number' => [$to]]]];
        if ($commercial) {
            $order['iysList'] = 'BIREYSEL';
        }
        $r = $this->http->postJson('https://api.iletimerkezi.com/v1/send-sms/json',
            ['request' => ['authentication' => ['key' => $c['username'], 'hash' => $c['password']], 'order' => $order]]);
        $st = $r['json']['response']['status'] ?? [];
        if ((int) ($st['code'] ?? 0) === 200) {
            return [true, (string) ($r['json']['response']['order']['id'] ?? '')];
        }
        return [false, isset($st['code']) ? 'kod ' . $st['code'] . ' (' . mb_substr((string) ($st['message'] ?? ''), 0, 120) . ')' : self::fail($r)];
    }

    private function verimor(array $c, string $to, string $text, bool $commercial): array
    {
        $body = ['username' => $c['username'], 'password' => $c['password'], 'source_addr' => $c['sender'], 'valid_for' => '24:00',
            'messages' => [['msg' => $text, 'dest' => $to]]];
        if ($commercial) {
            $body += ['is_commercial' => true, 'iys_recipient_type' => 'BIREYSEL'];
        }
        $r = $this->http->postJson('https://sms.verimor.com.tr/v2/send.json', $body);
        $id = trim($r['body']);
        if ($r['status'] === 200 && preg_match('/^\d+$/', $id)) {
            return [true, $id];
        }
        return [false, self::fail($r)];
    }

    private function mutlucell(array $c, string $to, string $text): array
    {
        $x = fn(string $v) => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $xml = '<?xml version="1.0" encoding="UTF-8"?><smspack ka="' . $x($c['username']) . '" pwd="' . $x($c['password']) . '" org="' . $x($c['sender']) . '" charset="' . (preg_match('/[çğıöşüÇĞİÖŞÜ]/u', $text) ? 'turkish' : 'default') . '">'
            . '<mesaj><metin>' . $x($text) . '</metin><nums>' . $x(substr($to, 2)) . '</nums></mesaj></smspack>';
        $r = $this->http->request('POST', 'https://smsgw.mutlucell.com/smsgw-ws/sndblkex', ['Content-Type' => 'application/xml'], $xml);
        $b = trim($r['body']);
        if ($r['status'] === 200 && str_starts_with($b, '$')) {
            return [true, substr(strtok($b, '#') ?: $b, 1)];
        }
        $code = strtok($b, ' ') ?: '';
        return [false, isset(self::MUTLUCELL[$code]) ? 'kod ' . $code . ' (' . self::MUTLUCELL[$code] . ')' : self::fail($r)];
    }

    private function jetsms(array $c, string $to, string $text): array
    {
        $r = $this->http->postForm('https://service.jetsms.com.tr/SMS-Web/HttpSmsSend', ['Username' => $c['username'], 'Password' => $c['password'],
            'TransmissionID' => $c['sender'], 'Msisdns' => substr($to, 2), 'Messages' => $text]);
        if ($r['status'] === 200 && preg_match('/Status=(-?\d+)/', $r['body'], $m)) {
            if ($m[1] === '0') {
                return [true, preg_match('/MessageIDs=([0-9|]+)/', $r['body'], $id) ? $id[1] : ''];
            }
            return [false, 'Status=' . $m[1]];
        }
        return [false, self::fail($r)];
    }
}
