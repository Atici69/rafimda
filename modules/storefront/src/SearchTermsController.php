<?php
declare(strict_types=1);

namespace Sp\Modules\Storefront;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController;

/** Vitrin › Arama terimleri: en çok arananlar ve sonuç vermeyen aramalar (hangi ürünlerin eksik olduğunu gösterir). */
final class SearchTermsController extends AdminController
{
    public function index(Request $r): Response
    {
        $db = $this->app->db();
        $since = date('Y-m-d H:i:s', time() - 30 * 86400);
        return $this->page('storefront::admin/search-terms', 'Arama terimleri', [
            'top' => $db->all('SELECT * FROM search_terms WHERE last_at >= ? AND results > 0 ORDER BY hits DESC, term LIMIT 100', [$since]),
            'zero' => $db->all('SELECT * FROM search_terms WHERE last_at >= ? AND results = 0 ORDER BY hits DESC, term LIMIT 100', [$since]),
        ]);
    }

    public function toggle(Request $r): Response
    {
        $id = (int) $r->param('id');
        $db = $this->app->db();
        $db->query('UPDATE search_terms SET hidden = CASE WHEN hidden = 1 THEN 0 ELSE 1 END WHERE id = ?', [$id]);
        Activity::log('storefront.search_term', 'search_terms', $id);
        return $this->redirect('/yonetim/aramalar', 'Popüler aramalarda gösterim ayarı değişti.');
    }
}
