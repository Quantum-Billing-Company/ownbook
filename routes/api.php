<?php

use App\Http\Controllers\Api\ImportController;
use Illuminate\Support\Facades\Route;

// Used by the browser extension to send the owner's Facebook posts. Needs the import token.
Route::get('/import/ping', [ImportController::class, 'ping'])->middleware('throttle:30,1');
Route::post('/import', [ImportController::class, 'store'])->middleware('throttle:60,1');
