<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Vendor\BulkImport;
use Sp\Modules\Vendor\Sheet;

/** Satıcı paneli: Excel ile toplu ürün yükleme ve fiyat-stok güncelleme. */
final class BulkController extends PanelController
{
    private function bulk(): BulkImport
    {
        return $this->app->container->get('vendor.bulk');
    }

    public function index(Request $r): Response
    {
        $catalog = $this->app->container->get('catalog');
        $report = null;
        if ($id = $r->int('rapor')) {
            $report = $this->app->db()->first('SELECT * FROM vendor_imports WHERE id = ? AND vendor_id = ?', [$id, $this->vendorId()]);
            if ($report) {
                $report['errors'] = json_decode((string) $report['errors'], true) ?: [];
            }
        }
        return $this->page('vendor::panel/bulk', 'Toplu işlemler', [
            'categories' => $catalog->categoryOptions(), 'leaf' => array_map(fn($c) => !$c['children'], $catalog->categories()),
            'history' => $this->app->db()->all('SELECT * FROM vendor_imports WHERE vendor_id = ? ORDER BY id DESC LIMIT 20', [$this->vendorId()]), 'report' => $report,
        ]);
    }

    public function template(Request $r): Response
    {
        $catId = $r->int('kategori');
        if (!$this->app->container->get('catalog.attributes')->isLeaf($catId)) {
            return $this->redirect('/satici-paneli/toplu-islemler', 'Şablon için en alt kategorilerden birini seçin.', 'error');
        }
        $t = $this->bulk()->template($catId);
        $cat = (string) ($this->app->container->get('catalog')->categories()[$catId]['name'] ?? 'kategori');
        $file = Sheet::build($t['header'], [$t['sample']], $cat);
        return $this->download($file, 'urun-sablonu-' . slugify($cat, 'kategori'));
    }

    public function upload(Request $r): Response
    {
        $f = $r->files['file'] ?? null;
        if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || (PHP_SAPI !== 'cli' && !is_uploaded_file((string) $f['tmp_name']))) {
            return $this->redirect('/satici-paneli/toplu-islemler', 'Excel dosyasını seçin.', 'error');
        }
        if ((int) ($f['size'] ?? 0) > 10 * 1024 * 1024) {
            return $this->redirect('/satici-paneli/toplu-islemler', 'Dosya en fazla 10 MB olabilir.', 'error');
        }
        $uid = (int) $this->auth()->user()['id'];
        $res = $r->str('tur') === 'fiyat'
            ? $this->bulk()->importPrices($this->vendorId(), $uid, (string) $f['tmp_name'], (string) $f['name'])
            : $this->bulk()->importProducts($this->vendorId(), $uid, $r->int('kategori'), (string) $f['tmp_name'], (string) $f['name']);
        $msg = $res['total'] . ' satır işlendi: ' . $res['created'] . ' yeni, ' . $res['updated'] . ' güncellendi' . ($res['failed'] ? ', ' . $res['failed'] . ' hatalı' : '') . '.';
        return $this->redirect('/satici-paneli/toplu-islemler?rapor=' . $res['id'], $msg, $res['failed'] ? 'error' : 'success');
    }

    public function prices(Request $r): Response
    {
        return $this->download(Sheet::build(BulkImport::PRICE_HEADER, $this->bulk()->priceRows($this->vendorId()), 'Fiyat ve stok'), 'fiyat-stok-' . date('Ymd'));
    }

    /** @param array{body: string, type: string, ext: string} $file */
    private function download(array $file, string $name): Response
    {
        return new Response($file['body'], 200, ['Content-Type' => $file['type'], 'Content-Disposition' => 'attachment; filename="' . $name . '.' . $file['ext'] . '"',
            'Cache-Control' => 'private, no-store']);
    }
}
