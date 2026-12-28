<?php
declare(strict_types=1);

namespace Sp\Modules\Feeds\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Env;
use Sp\Modules\Feeds\OutFeed;
use Sp\Modules\Vendor\Panel\PanelController;

/** Satıcı paneli › Ürün aktarma › Kendi siteme çek */
final class ExportController extends PanelController
{
    private function out(): OutFeed
    {
        return $this->app->container->get('feeds.out');
    }

    public function index(Request $r): Response
    {
        $imports = $this->app->container->get('importer')->sources($this->vendorId());
        return $this->page('feeds::panel/export', 'Ürün aktarma', ['feeds' => $this->out()->feeds($this->vendorId()), 'count' => $this->out()->count($this->vendorId()),
            'markup' => (bool) array_filter($imports, fn($s) => $s['url'] !== '' && ((float) $s['options']['default_percent'] !== 0.0 || (float) $s['options']['default_fixed'] !== 0.0))]);
    }

    public function save(Request $r): Response
    {
        try {
            $id = (int) $r->param('id');
            $this->out()->save($this->vendorId(), $r->post, $id);
            return $this->redirect('/satici-paneli/aktarim/siteme-cek', $id ? 'Bağlantı kaydedildi.' : 'Bağlantınız hazır. Kopyalayıp sitenizin XML bölümüne yapıştırın.');
        } catch (\RuntimeException $e) {
            return $this->redirect('/satici-paneli/aktarim/siteme-cek', $e->getMessage(), 'error');
        }
    }

    public function renew(Request $r): Response
    {
        $this->out()->renew($this->vendorId(), (int) $r->param('id'));
        return $this->redirect('/satici-paneli/aktarim/siteme-cek', 'Yeni bağlantı oluşturuldu, eskisi artık çalışmıyor. Sitenizdeki bağlantıyı da değiştirin.');
    }

    public function delete(Request $r): Response
    {
        $this->out()->delete($this->vendorId(), (int) $r->param('id'));
        return $this->redirect('/satici-paneli/aktarim/siteme-cek', 'Bağlantı silindi.');
    }

    public function template(Request $r): Response
    {
        return $this->excel(fn(string $f) => $this->out()->template($f), 'rafimda-urun-sablonu.xlsx');
    }

    public function mine(Request $r): Response
    {
        return $this->excel(fn(string $f) => $this->out()->build($this->vendorId(), 'xlsx', $f, all: true), 'urunlerim-' . date('Ymd') . '.xlsx');
    }

    private function excel(callable $write, string $name): Response
    {
        $f = Env::tmpFile('xls');
        $write($f);
        register_shutdown_function(fn() => @unlink($f));
        return Response::file($f, OutFeed::mime('xlsx'), $name);
    }
}
