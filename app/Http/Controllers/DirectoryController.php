<?php

namespace App\Http\Controllers;

use App\Models\DirectoryRequest;
use App\Support\Directory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The Ownbook Reader list: asking to join or leave, and the hub that receives the requests. */
class DirectoryController extends Controller
{
    /** The asking site proves the request is its own (the hub fetches this). */
    public function proof(string $token): Response
    {
        abort_unless(Directory::proofMatches($token), 404);

        return response(Directory::PROOF_TEXT, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    /** Hub: receive a request from another Ownbook site. */
    public function join(Request $request): JsonResponse
    {
        abort_unless(Directory::isHub(), 404);

        $code = Directory::receive(
            (string) $request->input('site', ''),
            (string) $request->input('token', ''),
            (string) $request->input('action', 'join'),
            (string) $request->input('version', ''),
        );

        return $code === 'ok'
            ? response()->json(['ok' => true])
            : response()->json(['ok' => false, 'error' => $code, 'message' => Directory::text($code)], $code === 'busy' ? 429 : 422);
    }

    /** Hub: the checked requests, read by the GitHub Action in ownbook-feed. */
    public function requests(): JsonResponse
    {
        abort_unless(Directory::isHub(), 404);

        $requests = DirectoryRequest::where('updated_at', '>', now()->subDays(60))
            ->orderBy('updated_at')->limit(200)->get()
            ->map(fn (DirectoryRequest $r) => [
                'action' => $r->action,
                'site' => $r->site_url,
                'feed' => $r->feed_url,
                'title' => $r->title,
                'description' => $r->description,
                'version' => $r->version,
                'requested_at' => $r->updated_at?->toIso8601String(),
            ]);

        return response()->json(['version' => 1, 'requests' => $requests])->header('Cache-Control', 'no-store');
    }

    /** Owner: ask the hub to add this site to the list, or take it off. */
    public function ask(Request $request): RedirectResponse
    {
        $result = Directory::ask($request->input('action') === 'leave' ? 'leave' : 'join');

        return redirect()->to(route('dashboard').'#reader-list')
            ->with($result['ok'] ? 'status' : 'directory_error', $result['message']);
    }

    /** Owner of the hub: remove a request (spam, or already handled). */
    public function forget(DirectoryRequest $directoryRequest): RedirectResponse
    {
        abort_unless(Directory::isHub(), 404);
        $directoryRequest->delete();

        return redirect()->to(route('dashboard').'#reader-list')->with('status', __('Request removed.'));
    }
}
