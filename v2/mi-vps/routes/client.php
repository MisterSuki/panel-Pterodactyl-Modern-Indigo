<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Vps\Http\Controllers\VpsController;

// /api/client/extensions/mi-vps/...
Route::get('/summary', [VpsController::class, 'summary'])->name('summary');
Route::get('/vps', [VpsController::class, 'index'])->name('vps');
Route::get('/vps/{uuid}', [VpsController::class, 'show'])->whereUuid('uuid')->name('vps.show');
Route::get('/vps/{uuid}/history', [VpsController::class, 'history'])->whereUuid('uuid')->name('vps.history');
Route::post('/vps/{uuid}/power', [VpsController::class, 'power'])->whereUuid('uuid')->middleware('throttle:20,1,mi-vps.vps.power')->name('vps.power');
Route::post('/vps/{uuid}/console', [VpsController::class, 'console'])->whereUuid('uuid')->middleware('throttle:15,1,mi-vps.vps.console')->name('vps.console');
Route::get('/vps/{uuid}/users', [VpsController::class, 'users'])->whereUuid('uuid')->name('vps.users');
Route::post('/vps/{uuid}/users', [VpsController::class, 'addUser'])->whereUuid('uuid')->middleware('throttle:10,1,mi-vps.vps.users.store')->name('vps.users.store');
Route::post('/vps/{uuid}/users/{id}', [VpsController::class, 'updateUser'])->whereUuid('uuid')->whereNumber('id')->name('vps.users.update');
Route::delete('/vps/{uuid}/users/{id}', [VpsController::class, 'removeUser'])->whereUuid('uuid')->whereNumber('id')->name('vps.users.delete');
