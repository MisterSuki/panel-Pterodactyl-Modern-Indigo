<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Account\Http\Controllers\AppearanceController;
use ModernIndigo\Account\Http\Controllers\ImpersonationController;
use ModernIndigo\Account\Http\Controllers\PasskeyController;
use ModernIndigo\Account\Http\Controllers\PresenceController;
use ModernIndigo\Account\Http\Controllers\StaffController;

// /api/client/extensions/mi-account/...
Route::get('/passkeys', [PasskeyController::class, 'index'])->name('passkeys');
Route::post('/passkeys/options', [PasskeyController::class, 'options'])->middleware('throttle:20,1,mi-account.passkeys.options')->name('passkeys.options');
Route::post('/passkeys', [PasskeyController::class, 'store'])->middleware('throttle:20,1,mi-account.passkeys.store')->name('passkeys.store');
Route::delete('/passkeys/{passkey}', [PasskeyController::class, 'destroy'])->whereNumber('passkey')->name('passkeys.destroy');

Route::post('/presence', [PresenceController::class, 'store'])->middleware('throttle:120,1,mi-account.presence')->name('presence');

Route::get('/impersonation', [ImpersonationController::class, 'status'])->name('impersonation');
Route::post('/impersonation/stop', [ImpersonationController::class, 'stop'])->name('impersonation.stop');

Route::get('/appearance', [AppearanceController::class, 'show'])->name('appearance');
Route::put('/appearance', [AppearanceController::class, 'update'])->middleware('throttle:30,1,mi-account.appearance')->name('appearance.update');

Route::get('/staff', [StaffController::class, 'me'])->name('staff');
