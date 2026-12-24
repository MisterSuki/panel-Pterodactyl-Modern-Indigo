<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Game\Http\Controllers\BackupPlanController;
use ModernIndigo\Game\Http\Controllers\GameController;

// /api/client/servers/{server}/extensions/mi-game/...
Route::get('/players', [GameController::class, 'live'])->name('players');
Route::get('/fivem', [GameController::class, 'fivem'])->name('fivem');
Route::get('/players-history', [GameController::class, 'players'])->name('players.history');
Route::get('/resources-history', [GameController::class, 'resources'])->name('resources.history');

Route::get('/backup-plan', [BackupPlanController::class, 'show'])->name('backup-plan');
Route::put('/backup-plan', [BackupPlanController::class, 'update'])->middleware('throttle:20,1,mi-game.backup-plan.update')->name('backup-plan.update');
Route::delete('/backup-plan', [BackupPlanController::class, 'destroy'])->name('backup-plan.delete');
