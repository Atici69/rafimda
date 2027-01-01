<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Vendor\StoreDesign;

/** Satıcı paneli › Mağaza tasarımı: bant rengi, kayan görseller, ürün sıraları, afiş ve yazı bölümleri. */
final class StoreDesignController extends PanelController
{
    public function form(Request $r): Response
    {
        $v = $this->vendor();
        $categories = [];
        foreach ($this->app->container->get('catalog')->categories() as $id => $c) {
            if (!(int) ($c['parent_id'] ?? 0)) {
                $categories[(int) $id] = (string) $c['name'];
            }
        }
        return $this->page('vendor::panel/store-design', 'Mağaza tasarımı', [
            'v' => $v, 'blocks' => $this->app->container->get('vendor.store_design')->blocks($this->vendorId()),
            'colors' => StoreDesign::colors($v), 'categories' => $categories,
        ]);
    }

    public function save(Request $r): Response
    {
        $errors = $this->app->container->get('vendor.store_design')->save($this->vendorId(), $r->str('color'), (array) ($r->input('blocks') ?? []),
            (array) ($r->input('new') ?? []), $r->files, (int) ($this->app->container->get('vendor.auth')->user()['id'] ?? 0));
        return $errors ? $this->redirect('/satici-paneli/magaza/tasarim', implode(' ', $errors), 'error')
            : $this->redirect('/satici-paneli/magaza/tasarim', 'Mağaza tasarımı kaydedildi. Mağaza sayfanızda hemen görünür.');
    }
}
