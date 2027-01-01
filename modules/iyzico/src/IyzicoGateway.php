<?php
declare(strict_types=1);

namespace Sp\Modules\Iyzico;

use Sp\Core\App;
use Sp\Core\Http\Request;
use Sp\Modules\Shop\Payment\Basket;
use Sp\Modules\Shop\Payment\Gateway;
use Sp\Modules\Shop\Payment\PaymentResult;
use Sp\Modules\Shop\Payment\PaymentStart;

/**
 * iyzico Checkout Form.
 * 1) initialize → paymentPageUrl'e yönlendir, 2) iyzico callbackUrl'e token POST eder,
 * 3) token ile "checkoutform/auth/ecom/detail" sorgulanır; yalnızca bu sunucu yanıtına güvenilir.
 */
final class IyzicoGateway implements Gateway
{
    private const INIT = '/payment/iyzipos/checkoutform/initialize/auth/ecom';
    private const DETAIL = '/payment/iyzipos/checkoutform/auth/ecom/detail';

    public function code(): string { return 'iyzico'; }
    public function label(): string { return setting('pay.iyzico.label') ?: 'Kredi / banka kartı (iyzico)'; }
    public function description(): string { return 'Kartınızla 3D Secure güvenceli ödeme. Taksit seçenekleri iyzico sayfasında gösterilir.'; }
    public function online(): bool { return true; }
    public function fee(App $app, float $total): float { return 0.0; }

    /**
     * Uygulama tarafındaki tek işlem üst sınırı. Test için varsayılan 1.000.000 TL olarak ayarlanmıştır.
     * Bu değer iyzico hesabının kendi limitini yükseltmez; gerçek hesap limiti daha düşükse iyzico 5008 hatası döndürebilir.
     * Ayarlar › Ödeme: iyzico üzerinden farklı bir değer girilebilir. 0: uygulama tarafında sınır yok.
     */
    public function maxAmount(App $app): float
    {
        $v = trim((string) setting('pay.iyzico.max_amount', '1000000'));
        return $v === '' ? 1000000.0 : max(0.0, (float) str_replace(',', '.', $v));
    }

    public const LIMIT_MESSAGE = 'Bu siparişin tutarı kartla tek seferde ödenebilecek üst sınırı (%s) aşıyor. Lütfen başka bir ödeme yöntemi seçin ya da siparişi birkaç parçaya bölün. Yardım için bize yazabilirsiniz.';

    public function enabled(App $app): bool
    {
        return $app->settings()->bool('pay.iyzico.enabled') && setting('pay.iyzico.api_key') !== '' && $app->settings()->secret('pay.iyzico.secret_key') !== '';
    }

    private function base(App $app): string
    {
        return $app->settings()->bool('pay.iyzico.sandbox') ? 'https://sandbox-api.iyzipay.com' : 'https://api.iyzipay.com';
    }

    /** IYZWSv2 imzalı istek @param array<string, mixed> $body @return array<mixed> */
    private function call(App $app, string $path, array $body): array
    {
        $json = (string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $apiKey = setting('pay.iyzico.api_key');
        $secret = $app->settings()->secret('pay.iyzico.secret_key');
        $rnd = (string) (int) (microtime(true) * 1000) . random_int(100000, 999999);
        $signature = hash_hmac('sha256', $rnd . $path . $json, $secret);
        $auth = 'IYZWSv2 ' . base64_encode('apiKey:' . $apiKey . '&randomKey:' . $rnd . '&signature:' . $signature);
        $r = $app->http()->request('POST', $this->base($app) . $path, ['Authorization' => $auth, 'x-iyzi-rnd' => $rnd,
            'Content-Type' => 'application/json', 'Accept' => 'application/json'], $json);
        $data = (array) json_decode($r['body'], true);
        if ($r['status'] === 0 || !$data) {
            $app->logger()->log('error', 'iyzico yanıt vermedi', ['path' => $path, 'http' => $r['status'], 'error' => $r['error']], 'payment');
        }
        return $data;
    }

    public function start(App $app, array $order, Request $r): PaymentStart
    {
        $ship = $order['shipping'];
        $bill = $order['billing'] ?: $ship;
        [$name, $surname] = Basket::splitName((string) ($ship['full_name'] ?? $order['customer_name']));
        $lines = Basket::lines($order);
        if (!$lines) {
            return PaymentStart::failed('Ödenecek tutar bulunamadı.');
        }
        $max = $this->maxAmount($app);
        if ($max > 0 && (float) $order['grand_total'] >= $max) {
            $app->logger()->log('warning', 'iyzico üst sınırı aşan sipariş', ['order' => $order['number'], 'total' => $order['grand_total'], 'limit' => $max], 'payment');
            return PaymentStart::failed(sprintf(self::LIMIT_MESSAGE, money($max)));
        }
        $addr = fn(array $a) => ['contactName' => ($a['invoice_type'] ?? '') === 'corporate' && ($a['company'] ?? '') !== '' ? $a['company'] : ($a['full_name'] ?? $order['customer_name']),
            'city' => (string) ($a['city'] ?? ''), 'country' => 'Turkey', 'address' => trim(($a['address'] ?? '') . ' ' . ($a['district'] ?? '')), 'zipCode' => (string) ($a['postcode'] ?? '')];
        $installments = array_values(array_filter(array_map('intval', explode(',', setting('pay.iyzico.installments'))), fn($n) => in_array($n, [1, 2, 3, 4, 6, 9, 12], true)));
        $customer = $order['customer_id'] ? $app->container->get('customers')->find((int) $order['customer_id']) : null;
        $body = [
            'locale' => 'tr', 'conversationId' => $order['number'], 'price' => Basket::amount((float) $order['grand_total']), 'paidPrice' => Basket::amount((float) $order['grand_total']),
            'currency' => 'TRY', 'basketId' => $order['number'], 'paymentGroup' => 'PRODUCT', 'callbackUrl' => url('/odeme/sonuc/iyzico'),
            'buyer' => [
                'id' => $order['customer_id'] ? 'C' . $order['customer_id'] : 'G' . $order['id'], 'name' => $name, 'surname' => $surname,
                'gsmNumber' => Basket::gsm((string) $order['phone']), 'email' => $order['email'],
                // T.C. kimlik numarası toplanmıyor; iyzico'nun e-ticaret için kabul ettiği varsayılan değer gönderilir
                'identityNumber' => '11111111111',
                'registrationDate' => date('Y-m-d H:i:s', strtotime((string) ($customer['created_at'] ?? $order['created_at']))),
                'lastLoginDate' => date('Y-m-d H:i:s', strtotime((string) ($customer['last_login_at'] ?? $order['created_at']))),
                'registrationAddress' => $addr($ship)['address'], 'ip' => $order['ip'] ?: $r->ip(), 'city' => (string) ($ship['city'] ?? ''), 'country' => 'Turkey',
                'zipCode' => (string) ($ship['postcode'] ?? ''),
            ],
            'shippingAddress' => $addr($ship), 'billingAddress' => $addr($bill),
            'basketItems' => array_map(fn($l, $i) => ['id' => $l['id'] . '-' . $i, 'name' => $l['name'] . ($l['qty'] > 1 ? ' x' . $l['qty'] : ''), 'category1' => $l['category'],
                'itemType' => $l['type'], 'price' => Basket::amount($l['price'])], $lines, array_keys($lines)),
        ];
        if ($installments) {
            $body['enabledInstallments'] = $installments;
        }
        $res = $this->call($app, self::INIT, $body);
        if (($res['status'] ?? '') === 'success' && !empty($res['paymentPageUrl']) && str_starts_with((string) $res['paymentPageUrl'], 'https://')) {
            return PaymentStart::redirect((string) $res['paymentPageUrl']);
        }
        $app->logger()->log('error', 'iyzico ödeme başlatılamadı', ['order' => $order['number'], 'code' => $res['errorCode'] ?? '', 'message' => $res['errorMessage'] ?? ''], 'payment');
        if ((string) ($res['errorCode'] ?? '') === '5008') {   // iyzico hesabının tek ödeme sınırı
            // sınırı iyzico hesabı koyar (hata metni 100.000 TL diyor); Ayarlar'daki uygulama sınırından düşük olabilir
            return PaymentStart::failed(sprintf(self::LIMIT_MESSAGE, money(100000.0)));
        }
        return PaymentStart::failed('Ödeme sayfası açılamadı' . (!empty($res['errorMessage']) ? ': ' . $res['errorMessage'] : '') . '. Lütfen tekrar deneyin.');
    }

    private function retrieve(App $app, string $token): PaymentResult
    {
        if (!preg_match('/^[A-Za-z0-9\-_]{10,200}$/', $token)) {
            return new PaymentResult('', false, message: 'Geçersiz ödeme anahtarı');
        }
        $res = $this->call($app, self::DETAIL, ['locale' => 'tr', 'token' => $token]);
        $number = (string) ($res['basketId'] ?? '');
        $ok = ($res['status'] ?? '') === 'success' && ($res['paymentStatus'] ?? '') === 'SUCCESS' && (int) ($res['fraudStatus'] ?? 1) === 1;
        $data = array_intersect_key($res, array_flip(['paymentId', 'price', 'paidPrice', 'installment', 'cardAssociation', 'cardFamily', 'binNumber', 'lastFourDigits', 'fraudStatus', 'authCode']));
        // kalem bazında iade için ödeme kalemleri (iyzico iadeyi paymentTransactionId üzerinden yapar)
        $data['tx'] = array_values(array_map(fn($t) => ['id' => (string) ($t['paymentTransactionId'] ?? ''), 'paid' => (float) ($t['paidPrice'] ?? $t['price'] ?? 0)],
            array_filter((array) ($res['itemTransactions'] ?? []), fn($t) => is_array($t) && !empty($t['paymentTransactionId']))));
        // "price" sepet tutarıdır; "paidPrice" taksit farkını içerebilir
        return new PaymentResult($number, $ok, (string) ($res['paymentId'] ?? ''), (float) ($res['price'] ?? 0),
            $ok ? '' : (string) ($res['errorMessage'] ?? 'Ödeme onaylanmadı'), $data, 'OK', max(1, (int) ($res['installment'] ?? 1)));
    }

    /**
     * Para iadesi. Ödeme kalemleri biliniyorsa iade kalemlere dağıtılarak V1 (/payment/refund, paymentTransactionId) ile yapılır;
     * bilinmiyorsa V2 (/v2/payment/refund, paymentId). Yarım kalan iade tekrar denenince kaldığı yerden devam eder.
     * @param array<string, mixed> $order @param array<string, mixed> $refund @return array{ok: bool, ref: string, message: string}
     */
    public function refund(App $app, array $order, float $amount, array $refund): array
    {
        $data = (array) json_decode((string) $order['payment_data'], true);
        $key = (string) $refund['ref'];
        $done = (float) ($data['refund_progress'][$key] ?? 0);
        $left = round($amount - $done, 2);
        $ip = (string) ($order['ip'] ?: '127.0.0.1');
        $save = function () use ($app, $order, &$data) {
            $app->db()->update('orders', ['payment_data' => json_encode($data, JSON_UNESCAPED_UNICODE)], ['id' => $order['id']]);
        };
        if ($left < 0.01) {
            return ['ok' => true, 'ref' => '', 'message' => ''];
        }
        $txs = (array) ($data['tx'] ?? []);
        if (!$txs) {
            $res = $this->call($app, '/v2/payment/refund', ['locale' => 'tr', 'conversationId' => $key, 'paymentId' => (string) $order['payment_ref'],
                'price' => Basket::amount($left), 'currency' => 'TRY', 'ip' => $ip]);
            if (($res['status'] ?? '') !== 'success') {
                return ['ok' => false, 'ref' => '', 'message' => (string) ($res['errorMessage'] ?? 'iyzico yanıt vermedi')];
            }
            $data['refund_progress'][$key] = $amount;
            $save();
            return ['ok' => true, 'ref' => (string) ($res['paymentId'] ?? ''), 'message' => ''];
        }
        $refs = [];
        foreach ($txs as $t) {
            if ($left < 0.01) {
                break;
            }
            $cap = round((float) $t['paid'] - (float) ($data['tx_refunded'][$t['id']] ?? 0), 2);
            $part = round(min($cap, $left), 2);
            if ($part < 0.01) {
                continue;
            }
            $res = $this->call($app, '/payment/refund', ['locale' => 'tr', 'conversationId' => $key, 'paymentTransactionId' => (string) $t['id'],
                'price' => Basket::amount($part), 'currency' => 'TRY', 'ip' => $ip]);
            if (($res['status'] ?? '') !== 'success') {
                $save();
                return ['ok' => false, 'ref' => implode(',', $refs), 'message' => (string) ($res['errorMessage'] ?? 'iyzico yanıt vermedi')];
            }
            $data['tx_refunded'][$t['id']] = round((float) ($data['tx_refunded'][$t['id']] ?? 0) + $part, 2);
            $data['refund_progress'][$key] = round((float) ($data['refund_progress'][$key] ?? 0) + $part, 2);
            $left = round($left - $part, 2);
            $refs[] = (string) ($res['refundHostReference'] ?? $res['hostReference'] ?? $t['id']);
            $save();
        }
        if ($left >= 0.01) {
            return ['ok' => false, 'ref' => implode(',', $refs), 'message' => 'İade tutarı ödenen tutarı aşıyor (' . Basket::amount($left) . ' TL iade edilemedi).'];
        }
        return ['ok' => true, 'ref' => implode(',', $refs), 'message' => ''];
    }

    public function handleReturn(App $app, Request $r): PaymentResult
    {
        return $this->retrieve($app, $r->str('token'));
    }

    /** iyzico bildirimi (webhook): gövdedeki token ile iyzico'dan yeniden sorgulanır, gövdeye tek başına güvenilmez. */
    public function handleNotify(App $app, Request $r): PaymentResult
    {
        $token = (string) ($r->json()['token'] ?? $r->str('token'));
        return $this->retrieve($app, $token);
    }
}
