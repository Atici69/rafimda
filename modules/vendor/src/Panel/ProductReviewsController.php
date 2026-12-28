<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/** Satıcı: kendi ürünlerine yazılan onaylı yorumlar ve yanıt (yanıt ürün sayfasında "Satıcının yanıtı" olarak görünür). */
final class ProductReviewsController extends PanelController
{
    public function index(Request $r): Response
    {
        $db = $this->app->db();
        $only = $r->str('durum') === 'yanitsiz';
        $rows = $db->tableExists('product_reviews') ? $db->all("SELECT rv.id, rv.rating, rv.title, rv.body, rv.name, rv.created_at, rv.seller_reply, p.name AS product_name, p.slug
            FROM product_reviews rv JOIN products p ON p.id = rv.product_id WHERE p.vendor_id = ? AND rv.status = 'approved'"
            . ($only ? " AND (rv.seller_reply IS NULL OR rv.seller_reply = '')" : '') . ' ORDER BY rv.id DESC LIMIT 200', [$this->vendorId()]) : [];
        return $this->page('vendor::panel/product-reviews', 'Ürün yorumları', ['rows' => $rows, 'only' => $only]);
    }

    public function reply(Request $r): Response
    {
        $db = $this->app->db();
        $id = (int) $r->param('id');
        $own = (int) $db->value('SELECT p.vendor_id FROM product_reviews rv JOIN products p ON p.id = rv.product_id WHERE rv.id = ?', [$id]) === $this->vendorId();
        $text = mb_substr(trim(strip_tags($r->str('reply'))), 0, 1000);
        if (!$own) {
            return $this->redirect('/satici-paneli/urun-yorumlari', 'Yorum bulunamadı.', 'error');
        }
        if ($text !== '' && ($w = \Sp\Modules\Vendor\Compliance::bannedHit($text))) {
            return $this->redirect('/satici-paneli/urun-yorumlari', '"' . $w . '" ifadesi yanıtta kullanılamaz.', 'error');
        }
        $db->update('product_reviews', ['seller_reply' => $text, 'seller_replied_at' => $text !== '' ? $db->now() : null], ['id' => $id]);
        return $this->redirect('/satici-paneli/urun-yorumlari', $text !== '' ? 'Yanıtınız ürün sayfasında yayınlandı.' : 'Yanıt kaldırıldı.');
    }
}
