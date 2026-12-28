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

    /** Uygunsuz soruyu Rafımda'ya bildirir; soru listeden çıkar, yönetim inceler. */
    public function report(Request $r): Response
    {
        $id = (int) $r->param('id');
        $own = (int) $this->app->db()->value('SELECT vendor_id FROM product_questions WHERE id = ?', [$id]) === $this->vendorId();
        $err = $own && $this->app->container->has('growth')
            ? $this->app->container->get('growth')->reportQuestion($id, 'v' . $this->vendorId(), $r->str('reason'), true) : 'Soru bulunamadı.';
        return $this->redirect('/satici-paneli/sorular', $err ?? 'Soru Rafımda\'ya bildirildi ve listeden kaldırıldı.', $err ? 'error' : 'success');
    }
}
