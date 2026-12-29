<?php

use App\Http\Controllers\Api\ImportController;
use App\Http\Controllers\DirectoryController;
use Illuminate\Support\Facades\Route;

// Used by the browser extension to send the owner's Facebook posts. Needs the import token.
Route::get('/import/ping', [ImportController::class, 'ping'])->middleware('throttle:30,1');
Route::post('/import', [ImportController::class, 'store'])->middleware('throttle:60,1');

// The Ownbook Reader list (App\Support\Directory). Every site answers its own one-time proof;
// only the directory hub accepts requests and lists them for the GitHub Action in ownbook-feed.
Route::get('/directory/proof/{token}', [DirectoryController::class, 'proof'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:30,1');
Route::post('/directory/join', [DirectoryController::class, 'join'])->middleware('throttle:6,60');
Route::get('/directory/requests', [DirectoryController::class, 'requests'])->middleware('throttle:30,1');
