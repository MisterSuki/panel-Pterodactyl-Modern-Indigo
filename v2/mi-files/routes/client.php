<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Files\Http\Controllers\ClientFilesController;

// /api/client/extensions/mi-files/...
Route::get('/', [ClientFilesController::class, 'index'])->middleware('throttle:120,1,mi-files.index')->name('index');
Route::post('/uploads/direct', [ClientFilesController::class, 'direct'])->middleware('throttle:600,1,mi-files.uploads.direct')->name('uploads.direct');
Route::post('/uploads', [ClientFilesController::class, 'begin'])->middleware('throttle:300,1,mi-files.uploads.begin')->name('uploads.begin');
Route::post('/uploads/{upload}', [ClientFilesController::class, 'chunk'])->where('upload', '[A-Za-z0-9]{32}')->middleware('throttle:900,1,mi-files.uploads.chunk')->name('uploads.chunk');
Route::post('/uploads/{upload}/complete', [ClientFilesController::class, 'complete'])->where('upload', '[A-Za-z0-9]{32}')->middleware('throttle:300,1,mi-files.uploads.complete')->name('uploads.complete');
Route::delete('/uploads/{upload}', [ClientFilesController::class, 'cancel'])->where('upload', '[A-Za-z0-9]{32}')->name('uploads.cancel');
Route::post('/bulk', [ClientFilesController::class, 'bulk'])->middleware('throttle:60,1,mi-files.bulk')->name('bulk');
Route::post('/shares', [ClientFilesController::class, 'share'])->middleware('throttle:60,1,mi-files.shares')->name('shares');
Route::get('/conversions', [ClientFilesController::class, 'conversions'])->middleware('throttle:120,1,mi-files.conversions')->name('conversions');
Route::post('/{uuid}/convert', [ClientFilesController::class, 'convert'])->whereUuid('uuid')->middleware('throttle:30,1,mi-files.convert')->name('convert');
Route::patch('/{uuid}', [ClientFilesController::class, 'update'])->whereUuid('uuid')->middleware('throttle:60,1,mi-files.update')->name('update');
Route::delete('/{uuid}', [ClientFilesController::class, 'delete'])->whereUuid('uuid')->middleware('throttle:60,1,mi-files.delete')->name('delete');
