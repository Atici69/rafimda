<?php
declare(strict_types=1);

namespace Sp\Modules\Feeds;

use Sp\Core\Http\Controller;
use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/** Satıcının sitesinin çektiği gizli adres: /satici-feed/{anahtar}.xml */
final class FeedController extends Controller
{
    public function show(Request $r): Response
    {
        $res = $this->app->container->get('feeds.out')->open((string) preg_replace('/\.(xml|xlsx|csv)$/', '', (string) $r->param('token')));
        if (!$res) {
            throw new HttpException(404);
        }
        [$feed, $path] = $res;
        return Response::file($path, OutFeed::mime($feed['format']), $feed['format'] === 'xlsx' || $feed['format'] === 'csv' ? 'rafimda-urunler.' . $feed['format'] : '')
            ->withHeader('X-Robots-Tag', 'noindex')->withHeader('Cache-Control', 'private, max-age=300');
    }
}
