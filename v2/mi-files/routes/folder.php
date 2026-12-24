<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Files\Http\Controllers\PublicFolderController;

// /d/<token>: a shared folder.
Route::get('/{token}', PublicFolderController::class)->where('token', '[A-Za-z0-9]{24}')->middleware('throttle:120,1,mi-files.show')->name('show');
