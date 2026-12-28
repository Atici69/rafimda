<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/MarketHelpers.php';
require_once __DIR__ . '/support/FakeIntegrator.php';

use Sp\Core\App;
use Sp\Modules\Vendor\Finance;
use Sp\Tests\Support\FakeIntegrator;
use Sp\Tests\Support\MarketHelpers;

/** Hesap ekstresi, ödeme takvimi, satıcının pakete eklediği müşteri faturası, Rafımda'nın komisyon faturası, Rafımda faturasının kapsamı. */
final class FinanceInvoicesTest extends TestCase
{
    use MarketHelpers;

    private function entry(App $app, int $vid, string $type, float $amount, string $created, ?string $available = null): void
    {
        $app->db()->insert('vendor_ledger', ['vendor_id' => $vid, 'vendor_order_id' => 0, 'order_id' => 0, 'type' => $type, 'amount' => $amount,
            'available_at' => $available ?? $created, 'payout_id' => 0, 'ref' => 't:' . bin2hex(random_bytes(6)), 'note' => $type, 'created_by' => 0, 'created_at' => $created]);
    }

    private function pdfFile(string $name = 'fatura.pdf'): array
    {
        $p = sys_get_temp_dir() . '/fi-' . bin2hex(random_bytes(4)) . '.pdf';
        file_put_contents($p, "%PDF-1.4\n% satici faturasi\n%%EOF\n");
        return ['name' => $name, 'type' => 'application/pdf', 'tmp_name' => $p, 'error' => UPLOAD_ERR_OK, 'size' => filesize($p)];
    }

    public function testStatementAndPayoutCalendar(): void
    {
        $app = $this->market();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $this->entry($app, $a, 'sale', 500, '2026-11-20 10:00:00');
        $this->entry($app, $a, 'sale', 300, '2026-12-03 10:00:00');
        $this->entry($app, $a, 'commission', -30, '2026-12-03 10:00:00');
        $this->entry($app, $a, 'payout', -400, '2026-12-10 10:00:00');
        $st = $app->container->get('vendor.finance')->statement($a, '2026-12-01', '2026-12-31');
        $this->assertSame([500.0, 370.0, 3], [$st['opening'], $st['closing'], count($st['rows'])]);
        $this->assertSame(770.0, (float) $st['rows'][1]['balance']);
        $this->assertSame(-30.0, $st['totals']['commission']);
        $this->assertSame(null, Finance::date('2026-02-30'));

        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        $page = $this->request('GET', '/satici-paneli/finans/ekstre?bas=2026-12-01&bit=2026-12-31');
        $this->assertContains('Açılış bakiyesi', $page->body);
        $this->assertContains(money(370), $page->body);
        $x = $this->request('GET', '/satici-paneli/finans/ekstre?bas=2026-12-01&bit=2026-12-31&indir=1');
        $this->assertContains('attachment; filename="ekstre-2026-12-01-2026-12-31', $x->headers['Content-Disposition'] ?? '');

        // ödeme takvimi: yalnızca perşembe; 2026-12-28 pazartesi
        $app->settings()->set('vendor.payout_weekdays', '4');
        $this->assertSame('2026-12-31', Finance::nextPayoutDate(strtotime('2026-12-28 09:00')));
        $this->assertSame('2026-12-31', Finance::nextPayoutDate(strtotime('2026-12-31 18:00')), 'ödeme günü o gün de sayılır');
        $this->entry($app, $a, 'sale', 100, '2026-12-20 10:00:00', '2027-01-01 10:00:00');  // cuma ödenebilir olur → sonraki perşembe
        $cal = $app->container->get('vendor.finance')->calendar($a, strtotime('2026-12-28 09:00'));
        $this->assertSame([['date' => '2026-12-31', 'amount' => 370.0], ['date' => '2027-01-07', 'amount' => 100.0]], $cal);
        $app->settings()->set('vendor.payout_weekdays', 'x,9');
        $this->assertSame([1, 4], Finance::payoutWeekdays(), 'geçersiz ayarda varsayılan');
    }

    public function testSellerAttachesCustomerInvoice(): void
    {
        $app = $this->market();
        $db = $app->db();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $b = $this->vendor($app, 'Satıcı B', '3333333333');
        $o = $this->order($app, [$this->product($app, $a, 'A Ürünü', 100), $this->product($app, $b, 'B Ürünü', 80)]);
        $voA = (int) $db->value('SELECT id FROM vendor_orders WHERE order_id = ? AND vendor_id = ?', [$o['id'], $a]);
        $voB = (int) $db->value('SELECT id FROM vendor_orders WHERE order_id = ? AND vendor_id = ?', [$o['id'], $b]);
        $app->container->get('vendor.split')->setStatus($voA, 'shipped', ['tracking_number' => 'K1']);
        $fin = $app->container->get('vendor.finance');
        $this->assertSame(1, count($fin->missingInvoices($a)));
        $this->assertSame('Paket bulunamadı.', $fin->attachInvoice($b, $voA, $this->pdfFile(), '', 'X'), 'başka satıcının paketi');

        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        $this->assertContains('Faturası eksik (1)', $this->request('GET', '/satici-paneli/siparisler')->body);
        $this->request('POST', '/satici-paneli/siparisler/' . $voA . '/fatura', ['invoice_number' => 'A2026000000001']);
        $this->assertSame('', $db->value('SELECT invoice_path FROM vendor_orders WHERE id = ?', [$voA]));
        $bad = ['name' => 'f.pdf', 'type' => 'application/pdf', 'tmp_name' => $this->fakeImage(50, 50)['tmp_name'], 'error' => UPLOAD_ERR_OK, 'size' => 100];
        $this->request('POST', '/satici-paneli/siparisler/' . $voA . '/fatura', ['invoice_number' => 'A1'], [], '', ['invoice' => $bad]);
        $this->assertSame('', $db->value('SELECT invoice_path FROM vendor_orders WHERE id = ?', [$voA]), 'PDF olmayan dosya alınmaz');
        $this->request('POST', '/satici-paneli/siparisler/' . $voA . '/fatura', ['invoice_number' => 'A2026000000001'], [], '', ['invoice' => $this->pdfFile()]);
        $this->assertTrue($db->value('SELECT invoice_path FROM vendor_orders WHERE id = ?', [$voA]) !== '');
        $this->assertSame(0, count($fin->missingInvoices($a)));

        $page = $this->request('GET', '/siparis/' . $o['track_token'])->body;
        $this->assertContains('Satıcı faturaları', $page);
        $this->assertContains('A2026000000001', $page);
        $dl = $this->request('GET', '/siparis/' . $o['track_token'] . '/satici-fatura/' . $voA);
        $this->assertSame(200, $dl->status);
        $this->assertSame('application/pdf', $dl->headers['Content-Type'] ?? '');
        $this->assertSame(404, $this->request('GET', '/siparis/yanlis-token/satici-fatura/' . $voA)->status);
        $this->assertSame(404, $this->request('GET', '/siparis/' . $o['track_token'] . '/satici-fatura/' . $voB)->status, 'faturası olmayan paket');
        // e-arşiv bağlantısı: yalnızca https
        $this->assertSame('Fatura bağlantısı https:// ile başlamalı.', $fin->attachInvoice($b, $voB, null, 'http://ornek.test/f', ''));
        $this->assertSame(null, $fin->attachInvoice($b, $voB, null, 'https://earsiv.ornek.test/f/1', 'B1'));
        $this->assertSame('https://earsiv.ornek.test/f/1', $this->request('GET', '/siparis/' . $o['track_token'] . '/satici-fatura/' . $voB)->headers['Location'] ?? '');
    }

    public function testMonthlyCommissionInvoice(): void
    {
        $app = $this->market(['invoice']);
        $db = $app->db();
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $b = $this->vendor($app, 'Satıcı B', '3333333333');
        $period = date('Y-m', strtotime(date('Y-m-01') . ' -1 day'));
        $mid = $period . '-15 12:00:00';
        $this->entry($app, $a, 'sale', 1000, $mid);
        $this->entry($app, $a, 'commission', -100, $mid);
        $this->entry($app, $a, 'commission_reversal', 10, $mid);
        $this->entry($app, $a, 'cargo', -30, $mid);
        $this->entry($app, $a, 'commission', -50, date('Y-m-d H:i:s'));   // bu ay: bu döneme girmez
        $this->entry($app, $b, 'commission', -20, $mid);
        $this->entry($app, $b, 'commission_reversal', 20, $mid);           // tamamı iade: fatura yok
        $ci = $app->container->get('vendor.commission_invoices');
        $this->assertSame(0, $ci->generate(date('Y-m')), 'biten ay değil');
        $this->assertSame(1, $ci->generate($period));
        $this->assertSame(0, $ci->generate($period), 'ikinci kez oluşmaz');
        $inv = $db->first('SELECT * FROM vendor_invoices');
        $this->assertSame([90.0, 30.0, 100.0, 20.0, 120.0, 'draft'], [(float) $inv['commission_total'], (float) $inv['cargo_total'], (float) $inv['net_total'],
            (float) $inv['vat_total'], (float) $inv['grand_total'], $inv['status']]);
        $this->assertSame(sprintf('RFK-%s-%05d', str_replace('-', '', $period), $inv['id']), $inv['number']);

        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-a@satici.test', 'password' => 'satici-sifre-123']);
        $this->assertContains($inv['number'], $this->request('GET', '/satici-paneli/finans/faturalar')->body);
        $draft = $this->request('GET', '/satici-paneli/finans/faturalar/' . $inv['id'])->body;
        $this->assertContains('Bu belge fatura değildir', $draft);
        $this->assertContains('Pazaryeri hizmet bedeli', $draft);
        $this->request('POST', '/satici-paneli/cikis');
        $this->request('POST', '/satici-paneli/giris', ['email' => 'satici-b@satici.test', 'password' => 'satici-sifre-123']);
        $this->assertSame(404, $this->request('GET', '/satici-paneli/finans/faturalar/' . $inv['id'])->status, 'başka satıcının faturası açılmaz');

        // entegratörden kesim: alıcı satıcının firması, KDV ayrışmış
        $app->events()->on('invoice.providers', fn(array $l) => array_merge($l, [new FakeIntegrator()]));
        $app->settings()->set('invoice.provider', 'fakeinv');
        $app->settings()->set('invoice.active', '1');
        $this->loginAsAdmin();
        $this->assertContains('Satıcı A', $this->request('GET', '/yonetim/komisyon-faturalari?donem=' . $period)->body);
        $this->request('POST', '/yonetim/komisyon-faturalari/' . $inv['id'] . '/kes');
        $row = $db->first('SELECT status, invoice_number, pdf_path FROM vendor_invoices WHERE id = ?', [$inv['id']]);
        $this->assertSame(['issued', 'SPG2026000000001'], [$row['status'], $row['invoice_number']]);
        $this->assertTrue($row['pdf_path'] !== '');
        $this->assertSame(['corporate', '2222222222', 120.0, 100.0], [FakeIntegrator::$last['buyer']['type'], FakeIntegrator::$last['buyer']['tax_number'],
            FakeIntegrator::$last['grand_total'], FakeIntegrator::$last['net_total']]);
        $this->assertContains('Komisyon faturanız', end($app->mailer()->sent)['subject']);
        $this->assertSame('application/pdf', $this->request('GET', '/yonetim/komisyon-faturalari/' . $inv['id'])->headers['Content-Type'] ?? '');
        $this->assertSame('Fatura bulunamadı ya da zaten kesildi.', $ci->issue((int) $inv['id']));
        $adm = $this->request('GET', '/yonetim/hakedisler/satici/' . $a . '/ekstre?bas=' . $period . '-01&bit=' . $period . '-28');
        $this->assertSame(200, $adm->status);
        $this->assertContains('Açılış bakiyesi', $adm->body);
        $this->assertContains(money(880), $adm->body, 'yönetim de satıcının ekstresini görür');
    }

    public function testRafimdaCustomerInvoiceCoversOnlyItsOwnItems(): void
    {
        $app = $this->market(['invoice']);
        $app->events()->on('invoice.providers', fn(array $l) => array_merge($l, [new FakeIntegrator()]));
        $app->settings()->set('invoice.provider', 'fakeinv');
        $app->settings()->set('invoice.active', '1');
        $a = $this->vendor($app, 'Satıcı A', '2222222222');
        $platform = $app->container->get('vendors')->platformId();
        $o = $this->order($app, [$this->product($app, $platform, 'Rafımda ürünü', 200), $this->product($app, $a, 'Satıcı ürünü', 300)]);
        $data = $app->container->get('invoices')->data((int) $o['id']);
        $this->assertSame(['Rafımda ürünü'], array_column($data['lines'], 'name'), 'satıcının ürünü Rafımda faturasına girmez');
        $this->assertSame(200.0, $data['grand_total']);
        $only = $this->order($app, [$this->product($app, $a, 'Satıcı ürünü 2', 90)]);
        $this->assertSame(null, $app->container->get('invoices')->data((int) $only['id']));
        $this->assertContains('satıcılar keser', (string) $app->container->get('invoices')->issue((int) $only['id']));
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM invoices WHERE order_id = ?', [$only['id']]));
    }
}
