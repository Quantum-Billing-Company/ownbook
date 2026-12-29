<?php

namespace App\Http\Controllers;

use App\Models\Follower;
use App\Models\Setting;
use App\Support\ActivityPub\Federation;
use App\Support\ActivityPub\Outbox;
use App\Support\SafeFetcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The owner's fediverse settings in the dashboard. */
class FediverseController extends Controller
{
    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'activitypub_username' => ['nullable', 'string', 'max:30', 'regex:/^[a-z0-9_]{1,30}$/'],
        ], ['activitypub_username.regex' => __('Use small letters a to z, numbers and _ only.')]);

        Setting::put('activitypub_enabled', $request->boolean('activitypub_enabled'));
        Setting::put('activitypub_username', (string) ($data['activitypub_username'] ?? ''));
        Outbox::kick();

        return redirect(route('dashboard').'#fediverse')->with('status', __('Settings saved.'));
    }

    /** Remove a follower: they stop getting posts, and their server is told. */
    public function remove(Follower $follower): RedirectResponse
    {
        if (Federation::enabled()) {
            Outbox::enqueue([
                '@context' => 'https://www.w3.org/ns/activitystreams',
                'id' => Federation::actorId().'#rejects/'.bin2hex(random_bytes(8)),
                'type' => 'Reject',
                'actor' => Federation::actorId(),
                'object' => array_filter([
                    'id' => $follower->follow_id,
                    'type' => 'Follow',
                    'actor' => $follower->actor,
                    'object' => Federation::actorId(),
                ]),
            ], [$follower->inbox]);
            Outbox::kick();
        }
        $follower->delete();

        return redirect(route('dashboard').'#fediverse')->with('status', __('Follower removed.'));
    }

    /** Ask the site's own WebFinger address from outside, as Mastodon does. */
    public function check(): RedirectResponse
    {
        $url = url('/.well-known/webfinger').'?resource='.rawurlencode('acct:'.Federation::username().'@'.Federation::host());
        try {
            $res = SafeFetcher::get($url, 200_000, 'application/jrd+json, application/json');
            $json = json_decode($res['body'], true);
            $ok = $res['status'] === 200 && is_array($json) && collect($json['links'] ?? [])->contains(fn ($l) => ($l['href'] ?? null) === Federation::actorId());
            $message = $ok
                ? __('Mastodon can find :handle. Try searching for it there.', ['handle' => Federation::handle()])
                : __('Mastodon cannot find this site yet: :url answered HTTP :status instead of the site\'s profile. Some hosts answer addresses that start with /.well-known/ themselves. Ask your host to let /.well-known/webfinger reach the site.', ['url' => '/.well-known/webfinger', 'status' => $res['status']]);
        } catch (\Throwable $e) {
            $ok = false;
            $message = __('The check could not reach the site from the server (:reason). Try searching for :handle in Mastodon instead.', ['reason' => $e->getMessage(), 'handle' => Federation::handle()]);
        }

        return redirect(route('dashboard').'#fediverse')->with('fedi_check', ['ok' => $ok, 'message' => $message]);
    }
}
