<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Account\Http\Controllers\ImpersonationController;
use ModernIndigo\Account\Http\Controllers\PasskeyController;
use ModernIndigo\Account\Http\Controllers\PresenceController;

// /api/client/extensions/mi-account/...
Route::get('/passkeys', [PasskeyController::class, 'index'])->name('passkeys');
Route::post('/passkeys/options', [PasskeyController::class, 'options'])->middleware('throttle:20,1')->name('passkeys.options');
Route::post('/passkeys', [PasskeyController::class, 'store'])->middleware('throttle:20,1')->name('passkeys.store');
Route::delete('/passkeys/{passkey}', [PasskeyController::class, 'destroy'])->whereNumber('passkey')->name('passkeys.destroy');

Route::post('/presence', [PresenceController::class, 'store'])->middleware('throttle:120,1')->name('presence');

Route::get('/impersonation', [ImpersonationController::class, 'status'])->name('impersonation');
Route::post('/impersonation/stop', [ImpersonationController::class, 'stop'])->name('impersonation.stop');
