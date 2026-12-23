<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Notify\Http\Controllers\StatusPageController;

// /status: the public status page.
Route::get('/', StatusPageController::class)->name('page');
