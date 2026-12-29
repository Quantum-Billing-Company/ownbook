<?php

namespace App\Http\Controllers;

use App\Models\Follower;
use App\Models\Post;
use App\Support\ActivityPub\Federation;
use App\Support\ActivityPub\Inbox;
use App\Support\ActivityPub\Outbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The addresses Mastodon, Threads and other fediverse servers use to find the site,
 * read its profile and posts, and send follows. All of them answer 404 while the
 * owner has the fediverse turned off.
 */
class ActivityPubController extends Controller
{
    protected function guard(): void
    {
        abort_unless(Federation::enabled(), 404);
    }

    public function webfinger(Request $request): JsonResponse
    {
        $this->guard();
        $resource = (string) $request->query('resource', '');
        if ($resource === '') {
            return response()->json(['error' => 'resource is required'], 400);
        }
        if (! Federation::isOwnActor($resource)) {
            return response()->json(['error' => 'not found'], 404);
        }

        return response()->json(Federation::webfinger(), 200, [
            'Content-Type' => 'application/jrd+json; charset=utf-8',
            'Access-Control-Allow-Origin' => '*',
        ], JSON_UNESCAPED_SLASHES);
    }

    public function hostMeta(): Response
    {
        $this->guard();
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<XRD xmlns="http://docs.oasis-open.org/ns/xri/xrd-1.0">'
            .'<Link rel="lrdd" template="'.e(url('/.well-known/webfinger')).'?resource={uri}"/></XRD>';

        return response($xml, 200, ['Content-Type' => 'application/xrd+xml; charset=utf-8', 'Access-Control-Allow-Origin' => '*']);
    }

    public function nodeinfoLinks(): JsonResponse
    {
        $this->guard();

        return response()->json(['links' => [
            ['rel' => 'http://nodeinfo.diaspora.software/ns/schema/2.1', 'href' => url('/nodeinfo/2.1')],
        ]], 200, ['Access-Control-Allow-Origin' => '*'], JSON_UNESCAPED_SLASHES);
    }

    public function nodeinfo(): JsonResponse
    {
        $this->guard();

        return response()->json([
            'version' => '2.1',
            'software' => [
                'name' => 'ownbook',
                'version' => (string) config('app.version'),
                'repository' => 'https://github.com/Quantum-Billing-Company/ownbook',
                'homepage' => 'https://quantum-billing-company.github.io/ownbook/',
            ],
            'protocols' => ['activitypub'],
            'services' => ['inbound' => [], 'outbound' => ['rss2.0']],
            'openRegistrations' => false,
            'usage' => [
                'users' => ['total' => 1, 'activeMonth' => 1, 'activeHalfyear' => 1],
                'localPosts' => Post::published()->count(),
            ],
            'metadata' => ['nodeName' => (string) \App\Models\Setting::get('site_title')],
        ], 200, [
            'Content-Type' => 'application/json; profile="http://nodeinfo.diaspora.software/ns/schema/2.1#"',
            'Access-Control-Allow-Origin' => '*',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function actor(Request $request): JsonResponse|RedirectResponse
    {
        $this->guard();
        if (! Federation::wantsActivityJson($request)) {
            return redirect('/');
        }

        return Federation::response(Federation::actor());
    }

    public function inbox(Request $request): Response
    {
        $this->guard();
        [$status, $reason] = Inbox::handle($request);

        return response($reason, $status, ['Content-Type' => 'text/plain']);
    }

    public function outbox(Request $request): JsonResponse
    {
        $this->guard();
        $base = url('/ap/actor/outbox');
        $query = Post::published()->latest('published_at');
        $total = (clone $query)->count();

        if (! $request->has('page')) {
            return Federation::response([
                '@context' => 'https://www.w3.org/ns/activitystreams',
                'id' => $base,
                'type' => 'OrderedCollection',
                'totalItems' => $total,
                'first' => $base.'?page=1',
            ]);
        }

        $page = max(1, min(1000, (int) $request->query('page')));
        $posts = $query->with(['attachments', 'hashtags'])->forPage($page, 20)->get();
        $data = [
            '@context' => Federation::context(),
            'id' => $base.'?page='.$page,
            'type' => 'OrderedCollectionPage',
            'partOf' => $base,
            'orderedItems' => $posts->map(function (Post $post) {
                $create = Federation::create($post);
                unset($create['@context']);

                return $create;
            })->all(),
        ];
        if ($page * 20 < $total) {
            $data['next'] = $base.'?page='.($page + 1);
        }

        return Federation::response($data);
    }

    public function followers(): JsonResponse
    {
        $this->guard();

        // The count only: who follows the site is not published.
        return Federation::response([
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => url('/ap/actor/followers'),
            'type' => 'OrderedCollection',
            'totalItems' => Follower::count(),
        ]);
    }

    public function following(): JsonResponse
    {
        $this->guard();

        return Federation::response([
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => url('/ap/actor/following'),
            'type' => 'OrderedCollection',
            'totalItems' => 0,
            'orderedItems' => [],
        ]);
    }

    public function note(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $this->guard();
        $post = Post::find($id);
        abort_unless($post && Federation::isFederatable($post), $post ? 404 : 410);
        if (! Federation::wantsActivityJson($request)) {
            return redirect($post->url());
        }
        $note = Federation::note($post);

        return Federation::response(['@context' => Federation::context()] + $note);
    }

    /**
     * "Follow from your server": a visitor types their Mastodon server and is sent to
     * its follow page for this site.
     */
    public function remoteFollow(Request $request): RedirectResponse
    {
        $this->guard();
        $server = strtolower(trim((string) $request->query('server', '')));
        $server = preg_replace('~^https?://~', '', $server);
        $server = preg_replace('~^@?[^@/]+@~', '', $server); // "@me@mastodon.social" -> server part
        $server = explode('/', $server)[0];

        if (! preg_match('/^(?=.{3,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $server)) {
            return back()->withErrors(['follow' => __('Type the address of your server, for example mastodon.social.')]);
        }

        return redirect()->away('https://'.$server.'/authorize_interaction?uri='.rawurlencode(ltrim(Federation::handle(), '@')));
    }
}
