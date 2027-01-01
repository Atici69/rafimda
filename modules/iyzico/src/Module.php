<?php
declare(strict_types=1);

namespace Sp\Modules\Iyzico;

use Sp\Core\App;
use Sp\Core\Module\Module as BaseModule;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $app->events()->on('shop.payment_gateways', function (array $list) {
            $list[] = new IyzicoGateway();
            return $list;
        });
        $app->events()->on('shop.refund', function ($res, array $p) use ($app) {
            if ($res !== null || ($p['order']['payment_method'] ?? '') !== 'iyzico' || !(new IyzicoGateway())->enabled($app)) {
                return $res;
            }
            return (new IyzicoGateway())->refund($app, $p['order'], (float) $p['amount'], $p['refund']);
        });
        $app->events()->on('admin.settings.sections', function (array $sections) {
            $sections[] = ['title' => 'Ödeme: iyzico', 'fields' => [
                ['key' => 'pay.iyzico.enabled', 'label' => 'iyzico ile ödeme açık', 'type' => 'bool'],
                ['key' => 'pay.iyzico.sandbox', 'label' => 'Test (sandbox) ortamı', 'type' => 'bool', 'help' => 'Canlıya geçerken kapatın ve canlı anahtarları girin.'],
                ['key' => 'pay.iyzico.api_key', 'label' => 'API anahtarı', 'type' => 'text'],
                ['key' => 'pay.iyzico.secret_key', 'label' => 'Gizli anahtar', 'type' => 'secret'],
                ['key' => 'pay.iyzico.max_amount', 'label' => 'Bir ödemede en yüksek tutar (TL)', 'type' => 'text', 'help' => 'Bu tutarı aşan siparişte iyzico ödeme sayfasında gösterilmez. Boş: 1.000.000 TL. iyzico hesabınızın kendi sınırı ayrıdır (çoğu hesapta 100.000 TL); hesabınızın sınırı daha düşükse buraya onu yazın (0: sınır yok).'],
                ['key' => 'pay.iyzico.installments', 'label' => 'İzin verilen taksitler', 'type' => 'text', 'help' => 'Virgülle, ör. 1,2,3,6,9 (boş: hepsi)'],
                ['key' => 'pay.iyzico.label', 'label' => 'Ödeme sayfasındaki ad', 'type' => 'text', 'help' => 'Varsayılan: Kredi / banka kartı (iyzico)'],
            ]];
            return $sections;
        });
        $app->events()->on('admin.dashboard.warnings', function (array $w) use ($app) {
            if ($app->settings()->bool('pay.iyzico.enabled') && $app->settings()->bool('pay.iyzico.sandbox')) {
                $w[] = ['level' => 'warning', 'message' => 'iyzico test ortamında: gerçek ödeme alınmaz. Canlıya geçerken Ayarlar › Ödeme: iyzico bölümünden kapatın.', 'url' => '/yonetim/ayarlar'];
            }
            return $w;
        });
    }
}
