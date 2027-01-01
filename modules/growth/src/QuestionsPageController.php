<?php
declare(strict_types=1);

namespace Sp\Modules\Growth;

use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Catalog\Catalog;
use Sp\Modules\Storefront\StoreController as BaseStore;

/** Ürünün bütün cevaplanmış soruları, konuya göre süzülür; altta soru formu. */
final class QuestionsPageController extends BaseStore
{
    public function index(Request $r): Response
    {
        if ($m = $this->maintenance()) {
            return $m;
        }
        $p = $this->catalog()->find((int) $r->param('id'));
        if (!$p || !$p['active']) {
            throw new HttpException(404);
        }
        $g = $this->app->container->get('growth');
        $topic = $r->str('konu');
        $topic = isset(Growth::TOPICS[$topic]) || $topic === 'diger' ? $topic : '';
        $counts = $g->topicCounts((int) $p['id']);
        $content = $this->app->view()->render('growth::store/questions-page', ['p' => $p, 'questions' => $g->publicQuestions((int) $p['id'], 200, $topic),
            'counts' => $counts, 'total' => array_sum($counts), 'topic' => $topic, 'customer' => $this->app->container->get('customers')->current()]);
        return $this->view('module-page', ['content' => $content, 'heading' => $p['name'] . ' soru ve cevapları',
            'title' => $p['name'] . ' soru ve cevapları · ' . setting('site.name', 'Rafımda'), 'description' => $p['name'] . ' hakkında sorulan sorular ve satıcının cevapları.',
            'canonical' => url('/urun/' . $p['id'] . '/sorular'), 'noindex' => $topic !== '',
            'breadcrumbs' => [['label' => (string) $p['name'], 'url' => Catalog::productUrl($p)], ['label' => 'Soru ve cevap', 'url' => url('/urun/' . $p['id'] . '/sorular')]]]);
    }
}
