<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/** Satıcı: ürünlerine gelen müşteri soruları ve cevap. Soranın e-postası satıcıya gösterilmez. */
final class QuestionsController extends PanelController
{
    public function index(Request $r): Response
    {
        $filter = in_array($r->str('durum'), ['new', 'answered', 'all'], true) ? $r->str('durum') : 'new';
        $data = $this->app->container->get('vendor.questions')->forVendor($this->vendorId(), $filter);
        return $this->page('vendor::panel/questions', 'Müşteri soruları', $data + ['filter' => $filter]);
    }

    public function answer(Request $r): Response
    {
        $err = $this->app->container->get('vendor.questions')->answer($this->vendorId(), (int) $r->param('id'), $r->str('answer'));
        if ($err) {
            $this->app->session()->keepOld($r->post);
            return $this->redirect('/satici-paneli/sorular', $err, 'error');
        }
        return $this->redirect('/satici-paneli/sorular', 'Cevabınız yayınlandı ve müşteriye e-postayla gönderildi.');
    }
}
