<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use ModernIndigo\Support\Http\Controllers\DiscordController;
use ModernIndigo\Support\Http\Controllers\DiscordInteractionController;

// /discord/login: to Discord, to sign in, or to link Discord when already signed in.
Route::get('/login', [DiscordController::class, 'redirect'])->name('login');
Route::get('/callback', [DiscordController::class, 'callback'])->name('callback');

// /discord/interactions: the slash commands and buttons of the bot. Discord cannot carry the panel's CSRF token; every
// call is checked with the signature of Discord instead.
Route::post('/interactions', DiscordInteractionController::class)->withoutMiddleware(PreventRequestForgery::class)->name('interactions');
