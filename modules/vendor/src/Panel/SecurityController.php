<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/** Satıcı paneli: IBAN değişikliği talebi (yönetici onayıyla uygulanır). */
final class SecurityController extends PanelController
{
    public function iban(Request $r): Response
    {
        $err = $this->app->container->get('vendor.security')->requestIban($this->vendorId(), (int) $this->auth()->user()['id'], $r->str('iban'),
            $r->str('iban_holder'), $r->files['document'] ?? null);
        return $this->redirect('/satici-paneli/finans', $err ?? 'Talebiniz alındı. Onaylanana kadar ödemeler kayıtlı hesabınıza yapılır.', $err ? 'error' : 'success');
    }
}
