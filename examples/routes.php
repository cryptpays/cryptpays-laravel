<?php

declare(strict_types=1);

use App\Http\Controllers\CryptPaysCallbackController;
use Illuminate\Support\Facades\Route;

// Place this in routes/api.php, or exclude only this exact path from browser CSRF middleware.
Route::post('/cryptpays/callback', CryptPaysCallbackController::class)
    ->middleware('cryptpays.callback:json_post');

// For a gateway payment configured for another transport, use exactly one of:
// ->middleware('cryptpays.callback:form_post') on a POST route, or
// ->middleware('cryptpays.callback:get') on a GET route.
