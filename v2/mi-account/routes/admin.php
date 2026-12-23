<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Account\Http\Controllers\ImpersonationController;
use ModernIndigo\Account\Http\Controllers\PresenceController;

// /api/admin/extensions/mi-account/...
Route::get('/presence', [PresenceController::class, 'online'])->name('presence');
Route::get('/users/{user}/presence', [PresenceController::class, 'user'])->whereNumber('user')->name('users.presence');
Route::post('/users/{user}/impersonate', [ImpersonationController::class, 'start'])->whereNumber('user')->name('users.impersonate');
