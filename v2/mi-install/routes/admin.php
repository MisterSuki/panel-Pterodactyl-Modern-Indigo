<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Install\Http\Controllers\InstallController;

// /api/admin/extensions/mi-install/... (root administrators only)
Route::get('/key', [InstallController::class, 'key'])->name('key');
Route::get('/nodes/{node}/wings', [InstallController::class, 'wings'])->whereNumber('node')->name('wings');
Route::post('/nodes/{node}/wings', [InstallController::class, 'startWings'])->whereNumber('node')->middleware('throttle:10,1,mi-install.wings.start')->name('wings.start');
Route::get('/database-host', [InstallController::class, 'database'])->name('database');
Route::post('/database-host', [InstallController::class, 'startDatabase'])->middleware('throttle:10,1,mi-install.database.start')->name('database.start');
Route::post('/database-host/command', [InstallController::class, 'databaseCommand'])->middleware('throttle:20,1,mi-install.database.command')->name('database.command');
Route::get('/node-command', [InstallController::class, 'nodeOptions'])->name('node.options');
Route::post('/node-command', [InstallController::class, 'nodeCommand'])->middleware('throttle:20,1,mi-install.node.command')->name('node.command');
