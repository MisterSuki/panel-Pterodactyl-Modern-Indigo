<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Web\Http\Controllers\SummaryController;

// /api/client/extensions/mi-web/...
Route::get('/summary', SummaryController::class)->name('summary');
