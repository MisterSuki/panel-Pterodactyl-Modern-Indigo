<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Pma\Http\Controllers\AdminController;

// /api/admin/extensions/mi-pma/...
Route::get('/status', AdminController::class)->name('status');
