<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Assistant\Http\Controllers\AdminController;

// /api/admin/extensions/mi-assistant/...
Route::get('/', [AdminController::class, 'index'])->name('admin');
Route::post('/test', [AdminController::class, 'test'])->middleware('throttle:6,1,mi-assistant.admin.test')->name('admin.test');
