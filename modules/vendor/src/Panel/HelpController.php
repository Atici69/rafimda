<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/** Satıcı yardım merkezi: satıcıya özel sorular (yönetimden Sayfalar › Sık sorulan sorular, kitle: satıcı). */
final class HelpController extends PanelController
{
    public function index(Request $r): Response
    {
        $groups = $this->app->container->has('storefront') ? $this->app->container->get('storefront')->faqs('seller') : [];
        return $this->page('vendor::panel/help', 'Yardım', ['groups' => $groups,
            'supportUrl' => $this->app->modules()->isEnabled('support') ? url('/satici-paneli/destek') : '']);
    }
}
