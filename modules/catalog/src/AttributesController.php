<?php
declare(strict_types=1);

namespace Sp\Modules\Catalog;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController;

/** Yönetim: kategori özellikleri (renk, beden, ekran boyutu…). */
final class AttributesController extends AdminController
{
    private function attrs(): Attributes
    {
        return $this->app->container->get('catalog.attributes');
    }

    public function index(Request $r): Response
    {
        $catalog = $this->app->container->get('catalog');
        $catId = $r->int('kategori');
        $cat = $catalog->categories()[$catId] ?? null;
        $edit = $r->int('duzenle') ? $this->attrs()->find($r->int('duzenle')) : null;
        return $this->page('catalog::admin/attributes', 'Kategori özellikleri', [
            'categories' => $catalog->categoryOptions(), 'cat' => $cat, 'attrs' => $cat ? $this->attrs()->forCategory((int) $cat['id']) : [],
            'path' => $cat ? implode(' › ', array_column($catalog->categoryPath((int) $cat['id']), 'name')) : '', 'edit' => $edit,
            'counts' => array_column($this->app->db()->all('SELECT category_id, COUNT(*) AS n FROM category_attributes GROUP BY category_id'), 'n', 'category_id'),
        ]);
    }

    public function save(Request $r): Response
    {
        $id = $r->int('id');
        $res = $this->attrs()->save($r->post, $id);
        $cat = $r->int('category_id');
        if (is_string($res)) {
            return $this->redirect('/yonetim/kategori-ozellikleri?kategori=' . $cat . ($id ? '&duzenle=' . $id : ''), $res, 'error');
        }
        Activity::log('catalog.attribute_saved', 'category', $cat, ['attribute' => $res]);
        return $this->redirect('/yonetim/kategori-ozellikleri?kategori=' . $cat, 'Özellik kaydedildi.');
    }

    public function delete(Request $r): Response
    {
        $a = $this->attrs()->find((int) $r->param('id'));
        if ($a) {
            $this->attrs()->delete((int) $a['id']);
            Activity::log('catalog.attribute_deleted', 'category', (int) $a['category_id'], ['name' => $a['name']]);
        }
        return $this->redirect('/yonetim/kategori-ozellikleri?kategori=' . (int) ($a['category_id'] ?? 0), 'Özellik ve ürünlerdeki değerleri silindi.');
    }

    /** Ürün formunda kategori değişince özellik alanları (HTML parçası). */
    public function fields(Request $r): Response
    {
        $pid = $r->int('urun');
        return Response::html($this->app->view()->render('catalog::attributes/fields', [
            'attrs' => $this->attrs()->forCategory((int) $r->param('id')), 'values' => $pid ? $this->attrs()->valuesFor($pid) : [],
        ]));
    }
}
