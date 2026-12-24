<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Lang\Http\Controllers\LanguageController;

// /api/client/extensions/mi-lang/...
Route::put('/language', [LanguageController::class, 'update'])->middleware('throttle:10,1,mi-lang.language')->name('language');
