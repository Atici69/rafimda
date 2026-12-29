<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Vendor\Showcase;

/** Satıcı paneli: ücretli vitrin (ana sayfa ve kategori sponsorluğu), faydaları, satın alma ve kampanya istatistikleri. */
final class ShowcaseController extends PanelController
{
    public function index(Request $r): Response
    {
        /** @var Showcase $s */
        $s = $this->app->container->get('vendor.showcase');
        $vid = $this->vendorId();
        $catalog = $this->app->container->get('catalog');
        // kategori seçici: satıcının ürünü olan kategoriler ve üst kategorileri
        $own = array_map('intval', array_column($this->app->db()->all('SELECT DISTINCT category_id FROM products WHERE vendor_id = ? AND active = 1 AND category_id > 0', [$vid]), 'category_id'));
        $cats = [];
        foreach ($own as $cid) {
            foreach ($catalog->categoryPath($cid) as $c) {
                $cats[(int) $c['id']] = implode(' › ', array_column($catalog->categoryPath((int) $c['id']), 'name'));
            }
        }
        asort($cats);
        $catId = $r->int('kategori');
        $catId = isset($cats[$catId]) ? $catId : 0;
        return $this->page('vendor::panel/showcase', 'Vitrin ve sponsorluk', [
            'enabled' => Showcase::enabled(), 's' => $s,
            'home' => $s->packages('home'), 'catPackages' => $s->packages('category'), 'cats' => $cats, 'catId' => $catId,
            'campaigns' => $s->forVendor($vid), 'balance' => $this->app->container->get('vendor.ledger')->balance($vid),
            'canBuy' => $this->auth()->can('finance'), 'bank' => (string) setting('vendor.showcase_bank_info', ''),
        ]);
    }

    public function buy(Request $r): Response
    {
        if (!$this->auth()->can('finance')) {
            return $this->redirect('/satici-paneli/vitrin', 'Vitrin satın almak için muhasebe yetkisi gerekir.', 'error');
        }
        if (!$r->str('accept') === '1') {
            return $this->redirect('/satici-paneli/vitrin', 'Kampanya koşullarını onaylayın.', 'error');
        }
        $err = $this->app->container->get('vendor.showcase')->purchase($this->vendorId(), $r->int('package_id'), $r->str('pay'),
            (int) ($this->auth()->user()['id'] ?? 0), $r->int('category_id'));
        $ok = $r->str('pay') === 'bank'
            ? 'Talebiniz alındı. Havaleyi yaptıktan sonra Rafımda ödemeyi onaylayınca kampanyanız başlar.'
            : 'Talebiniz alındı, ücret bakiyenizden düştü. Rafımda onaylayınca kampanyanız başlar.';
        return $this->redirect('/satici-paneli/vitrin', $err ?? $ok, $err ? 'error' : 'success');
    }
}
