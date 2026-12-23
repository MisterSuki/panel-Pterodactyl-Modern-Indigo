<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use ModernIndigo\Web\Http\Controllers\AgentController;
use Pterodactyl\Http\Middleware\Api\Daemon\DaemonAuthenticate;

// /web-agent/sites: the web agent of a node, signed in with the token of Wings (the same check as the Wings API).
Route::middleware(DaemonAuthenticate::class)->withoutMiddleware(PreventRequestForgery::class)->group(function () {
    Route::get('/sites', [AgentController::class, 'sites'])->name('sites');
    Route::post('/sites/status', [AgentController::class, 'sitesStatus'])->name('sites.status');
});
