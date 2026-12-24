<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Assistant\Http\Controllers\ClaudeController;

// /api/client/extensions/mi-assistant/...: the links of the Claude app.
Route::get('/claude', [ClaudeController::class, 'index'])->name('claude');
Route::post('/claude', [ClaudeController::class, 'store'])->middleware('throttle:10,1,mi-assistant.claude.store')->name('claude.store');
Route::delete('/claude/{id}', [ClaudeController::class, 'delete'])->whereNumber('id')->name('claude.delete');
