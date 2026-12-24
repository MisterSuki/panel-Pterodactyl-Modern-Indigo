<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Admin\Http\Controllers\OverviewController;
use ModernIndigo\Admin\Http\Controllers\SearchController;
use ModernIndigo\Admin\Http\Controllers\UpdateController;

// /api/admin/extensions/mi-admin/... (root administrators only)
Route::get('/update', [UpdateController::class, 'status'])->name('update');
Route::post('/update', [UpdateController::class, 'start'])->middleware('throttle:6,1,mi-admin.update.start')->name('update.start');
Route::post('/update/check', [UpdateController::class, 'check'])->middleware('throttle:6,1,mi-admin.update.check')->name('update.check');
Route::get('/overview', [OverviewController::class, 'show'])->name('overview');
Route::get('/search', SearchController::class)->middleware('throttle:60,1,mi-admin.search')->name('search');
