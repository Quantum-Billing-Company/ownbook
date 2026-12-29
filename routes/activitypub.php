<?php

// ActivityPub (Mastodon, Threads and other fediverse apps). These routes have no
// session, cookies or CSRF check: other servers call them, and inbox requests are
// checked by their HTTP signature instead.

use App\Http\Controllers\ActivityPubController;
use Illuminate\Support\Facades\Route;

Route::get('/.well-known/webfinger', [ActivityPubController::class, 'webfinger'])->name('ap.webfinger');
Route::get('/.well-known/host-meta', [ActivityPubController::class, 'hostMeta']);
Route::get('/.well-known/nodeinfo', [ActivityPubController::class, 'nodeinfoLinks']);
// The same answers at addresses outside /.well-known/, for hosts that keep /.well-known/
// for themselves: a redirect there (from the host or a CDN) can point here.
Route::get('/ap/webfinger', [ActivityPubController::class, 'webfinger']);
Route::get('/ap/host-meta', [ActivityPubController::class, 'hostMeta']);
Route::get('/ap/nodeinfo', [ActivityPubController::class, 'nodeinfoLinks']);
Route::get('/nodeinfo/2.1', [ActivityPubController::class, 'nodeinfo'])->name('ap.nodeinfo');

Route::get('/ap/actor', [ActivityPubController::class, 'actor'])->name('ap.actor');
Route::get('/ap/actor/outbox', [ActivityPubController::class, 'outbox'])->name('ap.outbox');
Route::get('/ap/actor/followers', [ActivityPubController::class, 'followers'])->name('ap.followers');
Route::get('/ap/actor/following', [ActivityPubController::class, 'following'])->name('ap.following');
Route::get('/ap/posts/{id}', [ActivityPubController::class, 'note'])->whereNumber('id')->name('ap.note');

Route::post('/ap/inbox', [ActivityPubController::class, 'inbox'])->middleware('throttle:ap-inbox')->name('ap.inbox');
Route::post('/ap/actor/inbox', [ActivityPubController::class, 'inbox'])->middleware('throttle:ap-inbox');

Route::get('/follow', [ActivityPubController::class, 'remoteFollow'])->middleware('web')->name('ap.remote-follow');

// The owner's settings in the dashboard.
Route::middleware(['web', 'auth', \App\Http\Middleware\EnsureOwner::class])->group(function () {
    Route::post('/dashboard/fediverse', [\App\Http\Controllers\FediverseController::class, 'save'])->name('dashboard.fediverse');
    Route::post('/dashboard/fediverse/check', [\App\Http\Controllers\FediverseController::class, 'check'])->name('dashboard.fediverse.check')->middleware('throttle:10,1');
    Route::post('/dashboard/fediverse/followers/{follower}/remove', [\App\Http\Controllers\FediverseController::class, 'remove'])->name('dashboard.fediverse.remove');
});
