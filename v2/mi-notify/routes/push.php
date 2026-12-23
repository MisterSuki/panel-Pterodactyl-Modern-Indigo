<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Notify\Http\Controllers\ServiceWorkerController;

// /push/sw.js: the service worker of the phone notifications.
Route::get('/sw.js', ServiceWorkerController::class)->name('worker');
