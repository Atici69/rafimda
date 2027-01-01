<?php
declare(strict_types=1);

namespace Sp\Modules\Storefront;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController;

/** Vitrin › Rafi hazır soruları: müşterinin tek dokunuşla sorduğu sorular. Sırası, adı, türü ve açık/kapalı durumu buradan. */
final class RafiChipsController extends AdminController
{
    public function index(Request $r): Response
    {
        $categories = [];
        foreach ($this->app->container->get('catalog')->categories() as $id => $c) {
            if (!(int) ($c['parent_id'] ?? 0)) {
                $categories[(int) $id] = (string) $c['name'];
            }
        }
        return $this->page('storefront::admin/rafi-chips', 'Rafi hazır soruları', [
            'chips' => $this->app->db()->all('SELECT * FROM rafi_chips ORDER BY sort, id'),
            'kinds' => Rafi::CHIP_KINDS, 'categories' => $categories,
        ]);
    }

    public function save(Request $r): Response
    {
        $db = $this->app->db();
        $errors = [];
        $clean = function (array $in) use (&$errors): ?array {
            $label = mb_substr(trim((string) ($in['label'] ?? '')), 0, 60);
            $kind = (string) ($in['kind'] ?? '');
            $value = mb_substr(trim((string) ($in['value'] ?? '')), 0, 120);
            if ($label === '' || !isset(Rafi::CHIP_KINDS[$kind])) {
                return null;
            }
            if ($kind === 'budget') {
                $value = str_replace(['.', ' ', 'TL', 'tl'], '', $value);
                if (!ctype_digit($value) || (int) $value <= 0) {
                    $errors[] = '"' . $label . '": bütçe için TL tutarını rakamla yazın (ör. 2000).';
                    return null;
                }
            } elseif ($kind === 'category' && (int) $value <= 0) {
                $errors[] = '"' . $label . '": bir kategori seçin.';
                return null;
            } elseif ($kind === 'search' && $value === '') {
                $errors[] = '"' . $label . '": aranacak kelimeyi yazın.';
                return null;
            } elseif (!in_array($kind, ['budget', 'category', 'search'], true)) {
                $value = '';
            }
            return ['label' => $label, 'kind' => $kind, 'value' => $value, 'sort' => (int) ($in['sort'] ?? 0), 'active' => !empty($in['active']) ? 1 : 0];
        };
        $now = $db->now();
        foreach ((array) ($r->input('chips') ?? []) as $id => $row) {
            $id = (int) $id;
            if (!is_array($row) || !$db->value('SELECT id FROM rafi_chips WHERE id = ?', [$id])) {
                continue;
            }
            if (!empty($row['delete'])) {
                $db->delete('rafi_chips', ['id' => $id]);
                continue;
            }
            if ($c = $clean($row)) {
                $db->update('rafi_chips', $c + ['updated_at' => $now], ['id' => $id]);
            }
        }
        $new = (array) ($r->input('new') ?? []);
        if (trim((string) ($new['label'] ?? '')) !== '' && ($c = $clean($new))) {
            $db->insert('rafi_chips', $c + ['created_at' => $now, 'updated_at' => $now]);
        }
        Activity::log('storefront.rafi_chips', 'rafi_chips', 0);
        return $errors ? $this->redirect('/yonetim/rafi', implode(' ', $errors), 'error') : $this->redirect('/yonetim/rafi', 'Hazır sorular kaydedildi.');
    }
}
