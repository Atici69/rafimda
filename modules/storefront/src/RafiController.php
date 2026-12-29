<?php
declare(strict_types=1);

namespace Sp\Modules\Storefront;

use Sp\Core\Http\Controller;
use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/** Rafi alışveriş asistanının yanıtı (JSON). Ayarlardan kapatılabilir. */
final class RafiController extends Controller
{
    public function ask(Request $r): Response
    {
        if (setting('storefront.rafi', '1') !== '1') {
            throw new HttpException(404);
        }
        return Response::json((new Rafi($this->app))->answer($r->str('q')));
    }
}
