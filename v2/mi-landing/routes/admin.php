<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Landing\Http\Controllers\AdminController;

// /api/admin/extensions/mi-landing/... (root administrators only)
Route::get('/content', [AdminController::class, 'show'])->name('content');
Route::put('/content', [AdminController::class, 'update'])->name('content.update');
Route::delete('/content', [AdminController::class, 'reset'])->name('content.reset');
