<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Account\Http\Controllers\PasskeyLoginController;

// /passkey/options and /passkey/login, from the login page.
Route::middleware('throttle:authentication')->group(function (): void {
    Route::post('/options', [PasskeyLoginController::class, 'options'])->name('options');
    Route::post('/login', [PasskeyLoginController::class, 'login'])->name('login');
});
