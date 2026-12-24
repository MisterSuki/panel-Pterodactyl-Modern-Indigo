<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Assistant\Http\Controllers\AssistantController;

// /api/client/servers/{server}/extensions/mi-assistant/...
Route::get('/', [AssistantController::class, 'show'])->name('show');
Route::post('/ask', [AssistantController::class, 'ask'])->middleware('throttle:8,1,mi-assistant.ask')->name('ask');
Route::get('/changes', [AssistantController::class, 'changes'])->name('changes');
Route::post('/changes/{change}/apply', [AssistantController::class, 'apply'])->whereNumber('change')->middleware('throttle:30,1,mi-assistant.changes.apply')->name('changes.apply');
Route::post('/changes/{change}/revert', [AssistantController::class, 'revert'])->whereNumber('change')->middleware('throttle:30,1,mi-assistant.changes.revert')->name('changes.revert');
Route::post('/changes/{change}/dismiss', [AssistantController::class, 'dismiss'])->whereNumber('change')->middleware('throttle:30,1,mi-assistant.changes.dismiss')->name('changes.dismiss');
