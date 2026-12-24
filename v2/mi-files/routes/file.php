<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Files\Http\Controllers\PublicFileController;

// /f/<token>: a file by its link.
Route::get('/{token}', PublicFileController::class)->where('token', '[A-Za-z0-9]{24}')->middleware('throttle:600,1,mi-files.show')->name('show');
