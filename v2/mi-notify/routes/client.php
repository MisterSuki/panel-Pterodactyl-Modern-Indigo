<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Notify\Http\Controllers\NotificationController;
use ModernIndigo\Notify\Http\Controllers\PushController;

// /api/client/extensions/mi-notify/...
Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications');
Route::post('/notifications/read', [NotificationController::class, 'read'])->name('notifications.read');
Route::post('/notifications/hide', [NotificationController::class, 'hide'])->name('notifications.hide');

Route::get('/push', [PushController::class, 'show'])->name('push');
Route::post('/push', [PushController::class, 'subscribe'])->middleware('throttle:20,1,mi-notify.push.subscribe')->name('push.subscribe');
Route::post('/push/remove', [PushController::class, 'unsubscribe'])->name('push.unsubscribe');
Route::post('/push/test', [PushController::class, 'test'])->middleware('throttle:5,1,mi-notify.push.test')->name('push.test');
