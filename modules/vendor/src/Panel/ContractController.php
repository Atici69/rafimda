<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor\Panel;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;

/** Yönetimin eklediği satıcı: satıcı sözleşmesini ilk girişte kendisi onaylar. */
final class ContractController extends PanelController
{
    public function show(Request $r): Response
    {
        if (($this->vendor()['contract_version'] ?? '') !== \Sp\Modules\Vendor\Vendors::CONTRACT_PENDING) {
            return $this->redirect('/satici-paneli');
        }
        return $this->page('vendor::panel/contract', 'Satıcı sözleşmesi', ['error' => '']);
    }

    public function accept(Request $r): Response
    {
        $v = $this->vendor();
        if (($v['contract_version'] ?? '') !== \Sp\Modules\Vendor\Vendors::CONTRACT_PENDING) {
            return $this->redirect('/satici-paneli');
        }
        if ($r->str('accept_contract') !== '1' || $r->str('accept_kvkk') !== '1') {
            return $this->page('vendor::panel/contract', 'Satıcı sözleşmesi', ['error' => 'Devam etmek için iki kutuyu da işaretleyin.']);
        }
        $db = $this->app->db();
        $db->update('vendors', ['contract_version' => setting('vendor.contract_version', '1') ?: '1', 'contract_accepted_at' => $db->now(),
            'contract_ip' => mb_substr($r->ip(), 0, 45), 'updated_at' => $db->now()], ['id' => $v['id']]);
        $this->app->container->get('vendor.auth')->forget();
        Activity::log('vendor.contract_accepted', 'vendor', (int) $v['id']);
        return $this->redirect('/satici-paneli', 'Sözleşme onaylandı. Mağazanıza hoş geldiniz.');
    }
}
