<?php

use App\Http\Controllers\Auth\RegisteredUserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Authentication Routes
|--------------------------------------------------------------------------
|
| Login, logout, password reset, email verification, password confirmation,
| two-factor authentication and passkeys are registered by Laravel Fortify
| (see config/fortify.php and App\Providers\FortifyServiceProvider).
|
| Self-registration is disabled: these throttled routes answer with a 404.
|
*/

Route::middleware('guest')->group(function () {
    Route::get('register', [RegisteredUserController::class, 'create'])
        ->name('register');

    Route::post('register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:register');
});
