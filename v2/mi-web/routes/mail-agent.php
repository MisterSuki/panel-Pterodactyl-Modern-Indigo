<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use ModernIndigo\Web\Http\Controllers\AgentController;

// /mail-agent/feed and /mail-agent/report: the mail agent, signed in with its own key (checked in the controller).
Route::withoutMiddleware(PreventRequestForgery::class)->group(function () {
    Route::get('/feed', [AgentController::class, 'mailFeed'])->name('feed');
    Route::post('/report', [AgentController::class, 'mailReport'])->name('report');
});
