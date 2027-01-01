<?php
declare(strict_types=1);

namespace Sp\Modules\Catalog;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController;

/** Katalog › Ürün açıklaması şablonu: bölümlerin sırası, başlıkları, açık/kapalı durumu, öne çıkan özellik adları ve ortak not. */
final class DescriptionTemplateController extends AdminController
{
    public function index(Request $r): Response
    {
        $tpl = $this->app->container->get('catalog.description');
        $db = $this->app->db();
        $pid = $r->int('urun', 0) ?: (int) $db->value("SELECT id FROM products WHERE active = 1 AND description <> '' ORDER BY id DESC LIMIT 1");
        $p = $pid ? $this->app->container->get('catalog')->find($pid) : null;
        return $this->page('catalog::admin/description-template', 'Ürün açıklaması şablonu', ['cfg' => $tpl->config(), 'preview' => $p ? $tpl->render($p) : null, 'p' => $p, 'glued' => $tpl->gluedReport()]);
    }

    public function save(Request $r): Response
    {
        $this->app->container->get('catalog.description')->save($r->post);
        Activity::log('catalog.desc_template', 'settings', 0);
        return $this->redirect('/yonetim/urun-aciklama-sablonu', 'Şablon kaydedildi; bütün ürün sayfalarında hemen geçerli.');
    }
}
