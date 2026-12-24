<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Pma\Http\Controllers\DatabaseController;

// /api/client/servers/{server}/extensions/mi-pma/...
Route::get('/databases', [DatabaseController::class, 'index'])->name('databases');
Route::post('/databases/{database}', [DatabaseController::class, 'open'])->whereNumber('database')->middleware('throttle:30,1,mi-pma.databases.open')->name('databases.open');
