<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Files\Http\Controllers\AdminFilesController;

// /api/admin/extensions/mi-files/...
Route::get('/', [AdminFilesController::class, 'index'])->name('index');
Route::put('/', [AdminFilesController::class, 'save'])->name('save');
Route::put('/users/{user}', [AdminFilesController::class, 'limits'])->whereNumber('user')->name('limits');
Route::delete('/files/{file}', [AdminFilesController::class, 'destroy'])->whereNumber('file')->name('destroy');
