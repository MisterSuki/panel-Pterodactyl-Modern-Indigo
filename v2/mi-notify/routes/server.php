<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Notify\Http\Controllers\ServerAlertController;

// /api/client/servers/{server}/extensions/mi-notify/...
Route::get('/alerts', [ServerAlertController::class, 'show'])->name('alerts');
Route::put('/alerts', [ServerAlertController::class, 'update'])->middleware('throttle:20,1,mi-notify.alerts.update')->name('alerts.update');
Route::post('/alerts/test', [ServerAlertController::class, 'test'])->middleware('throttle:5,1,mi-notify.alerts.test')->name('alerts.test');
